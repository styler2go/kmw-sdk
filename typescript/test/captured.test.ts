/**
 * Runs the normalizers over real responses captured with
 * `npm run capture-fixtures` (see CONTRIBUTING.md). Captures live in
 * `conformance/fixtures/captured/`, which is git-ignored: they are never committed.
 * Without captures, every case is skipped.
 */
import { existsSync, readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";
import type { Kachelmann } from "../src/index.js";
import { createClient, LOCATION } from "./helpers.js";

const dir = new URL("../../conformance/fixtures/captured/", import.meta.url);

const cases: Record<string, (client: Kachelmann) => Promise<unknown>> = {
  current: (c) => c.current(LOCATION),
  "forecast-standard-1h": (c) => c.forecast.standard(LOCATION, "1h"),
  "forecast-standard-3h": (c) => c.forecast.standard(LOCATION, "3h"),
  "forecast-standard-6h": (c) => c.forecast.standard(LOCATION, "6h"),
  "forecast-advanced-1h": (c) => c.forecast.advanced(LOCATION, "1h"),
  "forecast-3day": (c) => c.forecast.threeDay(LOCATION),
  "forecast-trend14days": (c) => c.forecast.trend14Days(LOCATION),
  "station-search": (c) => c.stations.search(LOCATION),
  "station-latest": (c) => c.stations.latest("000000"),
  "station-observations-10min": (c) => c.stations.observations("000000", "10min"),
  "station-observations-1h": (c) => c.stations.observations("000000", "1h"),
  "station-observations-1d": (c) => c.stations.observations("000000", "1d"),
  astronomy: (c) => c.tools.astronomy(LOCATION),
};

describe("captured responses", () => {
  for (const [name, call] of Object.entries(cases)) {
    const file = new URL(`${name}.json`, dir);
    it.skipIf(!existsSync(file))(`normalizes ${name}`, async () => {
      const body: unknown = JSON.parse(readFileSync(file, "utf8"));
      const { client } = createClient([body]);
      const result = await call(client);
      expect(result).toBeTypeOf("object");
      // Every collection is an array or a record after normalization.
      const data = (result as { data?: unknown }).data;
      if (data !== undefined) expect(typeof data).toBe("object");
    });
  }
});
