/**
 * Live tests against the real API. Opt-in only:
 *
 *   KACHELMANN_API_KEY=… npm run test:live
 *
 * `npm run test:live` sets KACHELMANN_LIVE_TEST=1. Without both variables
 * every test is skipped. Each run makes about 15 requests; mind your plan's
 * daily limit. The key is only read from the environment and never logged.
 */
import { describe, expect, it } from "vitest";
import {
  AuthenticationError,
  Kachelmann,
  PermissionDeniedError,
  type StationInformation,
} from "../../src/index.js";

const enabled = process.env.KACHELMANN_LIVE_TEST === "1" && Boolean(process.env.KACHELMANN_API_KEY);

/** A public place (Berlin, Alexanderplatz), not anyone's home. */
const PLACE = { lat: 52.5219, lon: 13.4132 } as const;

describe.skipIf(!enabled)("live API", () => {
  const client = new Kachelmann({ retry: 1 });
  let station: StationInformation | undefined;

  it("current()", async () => {
    const current = await client.current(PLACE);
    expect(current.systemOfUnits).toBe("metric");
    expect(typeof current.data).toBe("object");
    expect(client.rateLimit?.limit).toBeGreaterThan(0);
  });

  it("forecast.standard() and advanced()", async () => {
    const standard = await client.forecast.standard(PLACE, "3h");
    expect(standard.data.length).toBeGreaterThan(0);
    expect(standard.data[0]).toHaveProperty("temp");
    const advanced = await client.forecast.advanced(PLACE, "1h", { units: "imperial" });
    expect(advanced.systemOfUnits).toBe("imperial");
    expect(advanced.data.length).toBeGreaterThan(0);
  });

  it("forecast.threeDay() and trend14Days()", async () => {
    const threeDay = await client.forecast.threeDay(PLACE);
    expect(threeDay.data.length).toBeGreaterThan(0);
    expect(Array.isArray(threeDay.data[0]?.timeOfDay)).toBe(true);
    const trend = await client.forecast.trend14Days(PLACE);
    expect(trend.data.length).toBeGreaterThan(0);
  });

  it("stations.search() and latest()", async () => {
    const stations = await client.stations.search(PLACE, { radius: 25 });
    expect(stations.length).toBeGreaterThan(0);
    station = stations[0];
    expect(typeof station?.lat).toBe("number");
    const latest = await client.stations.latest(station?.id ?? "");
    expect(typeof latest.data).toBe("object");
  });

  it("stations.observations()", async () => {
    try {
      const obs = await client.stations.observations(station?.id ?? "", "1h", {
        threshold: { temp: 0 },
      });
      expect(Array.isArray(obs.data)).toBe(true);
    } catch (error) {
      // Plans without station history answer 403.
      expect(error).toBeInstanceOf(PermissionDeniedError);
    }
  });

  it("tools.astronomy() and weatherSymbol()", async () => {
    const astronomy = await client.tools.astronomy(PLACE);
    expect(astronomy.dailyData.length).toBeGreaterThan(0);
    const svg = await client.tools.weatherSymbol("partlycloudy");
    expect(svg).toContain("<svg");
  });

  it("weatherSymbol() without an API key (documents whether auth is needed)", async () => {
    // An empty apiKey falls back to KACHELMANN_API_KEY, so hide it while the
    // client is created.
    const saved = process.env.KACHELMANN_API_KEY;
    delete process.env.KACHELMANN_API_KEY;
    let anonymous: Kachelmann;
    try {
      anonymous = new Kachelmann();
    } finally {
      if (saved !== undefined) process.env.KACHELMANN_API_KEY = saved;
    }
    const outcome = await anonymous.tools.weatherSymbol("sunshine").then(
      () => "works without a key",
      (error: unknown) => (error instanceof Error ? error.name : String(error)),
    );
    console.info(`weatherSymbol without key: ${outcome}`);
    expect(outcome).toBe("works without a key");
  });

  it("climate (experimental): reports whether customer keys are accepted", async () => {
    const outcome = await client.experimental.climate.search("Berlin").then(
      (results) => `accepted (${results.length} results)`,
      (error: unknown) => {
        if (error instanceof AuthenticationError || error instanceof PermissionDeniedError) {
          return `rejected (HTTP ${error.status})`;
        }
        throw error;
      },
    );
    console.info(`climate with customer key: ${outcome}`);
    expect(outcome).toMatch(/^(accepted|rejected)/);
  });

  it("photos (experimental): counts()", async () => {
    const counts = await client.photos.counts();
    expect(typeof counts).toBe("object");
  });
});
