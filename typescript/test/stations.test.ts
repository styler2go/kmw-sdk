import { describe, expect, it } from "vitest";
import { STATION_SEARCH_MAX_RADIUS_KM } from "../src/index.js";
import { createClient, fixture, LOCATION } from "./helpers.js";

describe("stations", () => {
  it("search() sends the radius and converts string coordinates", async () => {
    const { client, requests } = createClient([await fixture("station-search")]);
    const stations = await client.stations.search(LOCATION, { radius: 25 });
    expect(requests[0]?.url.pathname).toBe("/v02/station/search/12.5/-30.25");
    expect(requests[0]?.url.searchParams.get("radius")).toBe("25");
    expect(stations.map((s) => [s.id, s.lat, s.lon])).toEqual([
      ["900001", 12.51, -30.2],
      ["900002", 12.6, -30.4],
    ]);
    expect(stations[0]?.distance).toBe(1.2);
  });

  it("search() omits the radius by default", async () => {
    const { client, requests } = createClient([[]]);
    await expect(client.stations.search(LOCATION)).resolves.toEqual([]);
    expect(requests[0]?.url.search).toBe("");
  });

  it("latest() keys values by parameter name", async () => {
    const { client, requests } = createClient([await fixture("station-latest")]);
    const latest = await client.stations.latest("900001");
    expect(requests[0]?.url.pathname).toBe("/v02/station/900001/observations/latest");
    expect(latest.lat).toBe(12.51);
    expect(latest.lon).toBe(-30.2);
    expect(latest.data.temp?.value).toBe(23.1);
    expect(latest.data.windSpeed?.value).toBe(11);
    expect(Object.keys(latest.data)).toEqual(["temp", "windSpeed", "snowHeight"]);
  });

  it("encodes station ids as one path segment", async () => {
    const { client, requests } = createClient([await fixture("station-latest")]);
    await client.stations.latest("a/b");
    expect(requests[0]?.url.pathname).toBe("/v02/station/a%2Fb/observations/latest");
    await expect(client.stations.latest("")).rejects.toThrow(TypeError);
  });

  it("observations() encodes thresholds and normalizes entries", async () => {
    const { client, requests } = createClient([await fixture("station-observations-10min")]);
    const obs = await client.stations.observations("900001", "10min", {
      threshold: { temp: 0.1 },
    });
    expect(requests[0]?.url.pathname).toBe("/v02/station/900001/observations/10min");
    expect(requests[0]?.url.search).toBe("?threshold%5Btemp%5D=0.1");
    expect(obs.ele).toBeNull();
    expect(obs.data).toHaveLength(2);
    expect(obs.data[0]?.snowHeight).toBe(3);
    expect(obs.data[1]?.snowHeight).toBeNull();
    expect(obs.data[0]?.thresholds).toEqual({});
    expect(obs.data[1]?.thresholds.temp?.countAbove).toBe(2);
  });

  it("observations() keeps aggregate fields", async () => {
    const { client } = createClient([await fixture("station-observations-1h")]);
    const obs = await client.stations.observations("900001", "1h");
    expect(obs.lat).toBe(12.51);
    expect(obs.data[0]?.tempMean).toBe(22.4);
    expect(obs.data[0]?.windGustMax).toBe(18);
    expect(obs.data[0]?.thresholds.temp?.thresholdValue).toBe(0.1);
  });

  it("rejects unknown time steps", async () => {
    const { client, requests } = createClient([{}]);
    // @ts-expect-error invalid on purpose
    await expect(client.stations.observations("900001", "3h")).rejects.toThrow(TypeError);
    expect(requests).toHaveLength(0);
  });

  it("exports the observed radius limit without enforcing it", async () => {
    expect(STATION_SEARCH_MAX_RADIUS_KM).toBe(25);
    const { client, requests } = createClient([await fixture("station-search")]);
    await client.stations.search(LOCATION, { radius: STATION_SEARCH_MAX_RADIUS_KM + 5 });
    expect(requests[0]?.url.searchParams.get("radius")).toBe("30");
  });
});
