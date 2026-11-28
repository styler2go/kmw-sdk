/**
 * Captures real API responses for local testing. **Run by a human only.**
 *
 *   KACHELMANN_API_KEY=… npm run capture-fixtures
 *
 * Optional: KACHELMANN_CAPTURE_LAT / KACHELMANN_CAPTURE_LON (default: a
 * public place in Berlin) and KACHELMANN_CAPTURE_STATION (default: the
 * nearest station).
 *
 * Responses are redacted before they are written: coordinates are replaced
 * with synthetic ones, station names with placeholders, and the script aborts
 * if the API key appears anywhere in a response. Files are written to
 * conformance/fixtures/captured/, which is git-ignored. Never commit them; check them
 * before sharing. The experimental climate and photo endpoints are not
 * captured (they contain personal data).
 *
 * Makes about 13 requests. Requires Node.js 22.18+.
 */
import { mkdir, writeFile } from "node:fs/promises";

const BASE_URL = "https://api.kachelmannwetter.com/v02";
const SYNTHETIC = { lat: 12.5, lon: -30.25 } as const;

const apiKey = process.env.KACHELMANN_API_KEY;
if (!apiKey) {
  console.error("Set KACHELMANN_API_KEY to capture fixtures.");
  process.exit(1);
}

const lat = Number(process.env.KACHELMANN_CAPTURE_LAT ?? 52.5219);
const lon = Number(process.env.KACHELMANN_CAPTURE_LON ?? 13.4132);
if (!Number.isFinite(lat) || !Number.isFinite(lon)) {
  console.error("KACHELMANN_CAPTURE_LAT/LON must be numbers.");
  process.exit(1);
}

const outDir = new URL("../../conformance/fixtures/captured/", import.meta.url);

async function get(path: string, accept = "application/json"): Promise<unknown> {
  const response = await fetch(`${BASE_URL}${path}`, {
    headers: { Accept: accept, "X-API-Key": apiKey as string },
  });
  if (!response.ok) throw new Error(`GET ${path}: HTTP ${response.status}`);
  return (await response.json()) as unknown;
}

const COORDINATE_KEYS: Record<string, number> = {
  lat: SYNTHETIC.lat,
  latitude: SYNTHETIC.lat,
  lon: SYNTHETIC.lon,
  lng: SYNTHETIC.lon,
  longitude: SYNTHETIC.lon,
};
const NAME_KEYS = new Set(["name", "title", "locationName", "stationName"]);

/** Replaces coordinates and the names of stations or places. */
function redact(value: unknown, names: Map<string, string>): unknown {
  if (Array.isArray(value)) return value.map((item) => redact(item, names));
  if (typeof value !== "object" || value === null) return value;
  const record = value as Record<string, unknown>;
  // Objects with a position or id describe a station or place; plain
  // `{ name: "temp", value: … }` entries name a parameter and stay as they are.
  const isPlace = ["lat", "lon", "id", "stationId"].some((k) => k in record);
  const result: Record<string, unknown> = {};
  for (const [key, item] of Object.entries(record)) {
    const coordinate = COORDINATE_KEYS[key];
    if (coordinate !== undefined && item !== null) {
      result[key] = typeof item === "string" ? String(coordinate) : coordinate;
    } else if (isPlace && NAME_KEYS.has(key) && typeof item === "string") {
      let placeholder = names.get(item);
      if (!placeholder) {
        placeholder = `Redacted Station ${names.size + 1}`;
        names.set(item, placeholder);
      }
      result[key] = placeholder;
    } else {
      result[key] = redact(item, names);
    }
  }
  return result;
}

const at = `/${lat}/${lon}`;
const stationSearch = await get(`/station/search${at}`);
const firstStation = (
  Array.isArray(stationSearch) ? stationSearch : Object.values(stationSearch as object)
)[0] as { id?: string } | undefined;
const stationId = process.env.KACHELMANN_CAPTURE_STATION ?? firstStation?.id;

const requests: [name: string, path: string, accept?: string][] = [
  ["current", `/current${at}?units=metric`],
  ["forecast-standard-1h", `/forecast${at}/standard/1h?units=metric`],
  ["forecast-standard-3h", `/forecast${at}/standard/3h?units=metric`],
  ["forecast-standard-6h", `/forecast${at}/standard/6h?units=metric`],
  ["forecast-advanced-1h", `/forecast${at}/advanced/1h?units=metric`],
  ["forecast-3day", `/forecast${at}/3day?units=metric`, "application/vnd.kmw.v2+json"],
  ["forecast-trend14days", `/forecast${at}/trend14days?units=metric`],
  ["astronomy", `/tools/astronomy${at}`],
];
if (stationId) {
  const id = encodeURIComponent(stationId);
  requests.push(
    ["station-latest", `/station/${id}/observations/latest`],
    ["station-observations-10min", `/station/${id}/observations/10min?threshold%5Btemp%5D=0`],
    ["station-observations-1h", `/station/${id}/observations/1h`],
    ["station-observations-1d", `/station/${id}/observations/1d`],
  );
}

await mkdir(outDir, { recursive: true });
const names = new Map<string, string>();

async function save(name: string, body: unknown): Promise<void> {
  const text = `${JSON.stringify(redact(body, names), null, 2)}\n`;
  if (text.includes(apiKey as string)) {
    throw new Error(`The API key appears in the ${name} response; nothing was written.`);
  }
  await writeFile(new URL(`${name}.json`, outDir), text);
  console.log(`captured ${name}`);
}

await save("station-search", stationSearch);
for (const [name, path, accept] of requests) {
  try {
    await save(name, await get(path, accept));
  } catch (error) {
    // e.g. HTTP 403 for endpoints your plan does not include
    console.warn(`skipped ${name}: ${error instanceof Error ? error.message : String(error)}`);
  }
}
console.log("Done. Files are in conformance/fixtures/captured/ (git-ignored). Run `npm test`.");
