import { describe, expect, it } from "vitest";
import type { ClimateHeatmapOptions, ClimateStripesOptions } from "../src/index.js";
import { createClient, fixture, TEST_KEY } from "./helpers.js";

describe("climate (experimental)", () => {
  it("lives under client.experimental only", () => {
    const { client } = createClient([{}]);
    expect("climate" in client).toBe(false);
    expect(Object.isFrozen(client.experimental)).toBe(true);
    expect(Object.keys(client.experimental)).toEqual(["climate"]);
  });

  it("stations() uses the frontend base path and the user's key", async () => {
    const { client, requests } = createClient([await fixture("climate-map")]);
    const list = await client.experimental.climate.stations("xx");
    expect(requests[0]?.url.pathname).toBe("/v02/_frontend/v2/climate/map");
    expect(requests[0]?.url.searchParams.get("country")).toBe("XX");
    expect(requests[0]?.headers.get("x-api-key")).toBe(TEST_KEY);
    expect(list.stations[0]?.station).toBe("ex-00001");
    expect(list.cities[0]?.population).toBe(100000);
  });

  it("stations() validates the country code", async () => {
    const { client, requests } = createClient([{}]);
    await expect(client.experimental.climate.stations("DEU")).rejects.toThrow(TypeError);
    expect(requests).toHaveLength(0);
  });

  it("search() trims the query", async () => {
    const { client, requests } = createClient([await fixture("climate-search")]);
    const results = await client.experimental.climate.search("  Example  ");
    expect(requests[0]?.url.pathname).toBe("/v02/_frontend/climate/search");
    expect(requests[0]?.url.searchParams.get("query")).toBe("Example");
    expect(results[0]?.name).toBe("ex-00001");
    await expect(client.experimental.climate.search(" ")).rejects.toThrow(TypeError);
  });

  it("station() returns details, capabilities and records", async () => {
    const { client, requests } = createClient([await fixture("climate-station")]);
    const station = await client.experimental.climate.station("ex-00001");
    expect(requests[0]?.url.pathname).toBe("/v02/_frontend/climate/ex-00001");
    expect(station.station.details.title).toBe("Example Climate Station");
    expect(station.station.capabilities[0]?.type).toBe("stripes");
    expect(station.records.max_temp?.temp).toBe(35.5);
  });

  it("stripes() sends the chart parameters", async () => {
    const { client, requests } = createClient([await fixture("climate-stripes")]);
    const stripes = await client.experimental.climate.stripes("ex-00001", {
      param: "tlmean",
      type: "difference",
      reference: "1961-1990",
      start: 1999,
      end: 2000,
    });
    const url = requests[0]?.url;
    expect(url?.pathname).toBe("/v02/_frontend/climate/ex-00001/stripes/byYear");
    expect(Object.fromEntries(url?.searchParams ?? [])).toEqual({
      param: "tlmean",
      type: "difference",
      reference: "1961-1990",
      start: "1999",
      end: "2000",
    });
    expect(stripes.matrix).toEqual([
      [1999, 0, -0.4],
      [2000, 0, 0.6],
    ]);
  });

  it("stripes() by season sends the season", async () => {
    const { client, requests } = createClient([await fixture("climate-stripes")]);
    await client.experimental.climate.stripes("ex-00001", {
      param: "tlmean",
      by: "bySeason",
      season: "winter",
    });
    expect(requests[0]?.url.pathname).toBe("/v02/_frontend/climate/ex-00001/stripes/bySeason");
    expect(requests[0]?.url.searchParams.get("seasons")).toBe("winter");
  });

  it("heatmap() sends the year", async () => {
    const { client, requests } = createClient([await fixture("climate-heatmap")]);
    const heatmap = await client.experimental.climate.heatmap("ex-00001", {
      param: "rrsum",
      by: "byMonth",
      year: 2000,
    });
    expect(requests[0]?.url.pathname).toBe("/v02/_frontend/climate/ex-00001/heatmap/byMonth");
    expect(requests[0]?.url.searchParams.get("year")).toBe("2000");
    expect(heatmap.matrix.monthly?.[0]).toEqual([2000, 1, 40.2]);
  });

  it("spaghetti() encodes compared years with brackets", async () => {
    const { client, requests } = createClient([await fixture("climate-spaghetti")]);
    const spaghetti = await client.experimental.climate.spaghetti("ex-00001", {
      param: "tlmean",
      comparedYears: [2020, 2019],
    });
    expect(requests[0]?.url.pathname).toBe("/v02/_frontend/climate/ex-00001/spaghetti/daily");
    expect(requests[0]?.url.search).toBe(
      "?param=tlmean&comparedYear%5B0%5D=2020&comparedYear%5B1%5D=2019",
    );
    expect(spaghetti.series.map((s) => s.name)).toEqual([2019, 2020]);
    expect(spaghetti.reference.data[0]).toEqual([1, 0.4]);
  });

  it("validates chart options before any request", async () => {
    const { client, requests } = createClient([{}]);
    await expect(
      client.experimental.climate.spaghetti("ex-00001", {
        param: "tlmean",
        comparedYears: [2020, 2019, 2018, 2017, 2016, 2015],
      }),
    ).rejects.toThrow(RangeError);
    const invalidParam = { param: "wind" } as unknown as ClimateStripesOptions;
    await expect(client.experimental.climate.stripes("ex-00001", invalidParam)).rejects.toThrow(
      TypeError,
    );
    const invalidBy = { param: "tlmean", by: "bySeason" } as unknown as ClimateHeatmapOptions;
    await expect(client.experimental.climate.heatmap("ex-00001", invalidBy)).rejects.toThrow(
      TypeError,
    );
    expect(requests).toHaveLength(0);
  });
});
