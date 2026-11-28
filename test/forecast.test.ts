import { describe, expect, it } from "vitest";
import { createClient, fixture, LOCATION } from "./helpers.js";

describe("forecast", () => {
  it("standard() requests the time steps and turns object maps into arrays", async () => {
    const { client, requests } = createClient([await fixture("forecast-standard")]);
    const forecast = await client.forecast.standard(LOCATION, "3h");
    expect(requests[0]?.url.pathname).toBe("/v02/forecast/12.5/-30.25/standard/3h");
    expect(requests[0]?.url.searchParams.get("units")).toBe("metric");
    expect(Array.isArray(forecast.data)).toBe(true);
    expect(forecast.data.map((d) => d.temp)).toEqual([21.4, 22.0]);
    expect(forecast.resolution).toBe("STANDARD");
  });

  it("advanced() uses the advanced path and the client's units", async () => {
    const { client, requests } = createClient(
      [{ ...((await fixture("forecast-standard")) as object), systemOfUnits: "imperial" }],
      {
        units: "imperial",
      },
    );
    const forecast = await client.forecast.advanced(LOCATION, "1h");
    expect(requests[0]?.url.pathname).toBe("/v02/forecast/12.5/-30.25/advanced/1h");
    expect(requests[0]?.url.searchParams.get("units")).toBe("imperial");
    expect(forecast.systemOfUnits).toBe("imperial");
  });

  it("rejects unknown time steps", async () => {
    const { client, requests } = createClient([{}]);
    // @ts-expect-error invalid on purpose
    await expect(client.forecast.standard(LOCATION, "2h")).rejects.toThrow(TypeError);
    expect(requests).toHaveLength(0);
  });

  it("threeDay() sends the v2 media type, minDays and model, and normalizes nested lists", async () => {
    const { client, requests } = createClient([await fixture("forecast-3day")]);
    const forecast = await client.forecast.threeDay(LOCATION, { minDays: 3, model: "ICON-D2" });
    const request = requests[0];
    expect(request?.url.pathname).toBe("/v02/forecast/12.5/-30.25/3day");
    expect(request?.headers.get("accept")).toBe("application/vnd.kmw.v2+json");
    expect(request?.url.searchParams.get("minDays")).toBe("3");
    expect(request?.url.searchParams.get("model")).toBe("ICON-D2");
    const day = forecast.data[0];
    expect(day?.timeOfDay.map((t) => t.timeOfDay)).toEqual(["night", "morning"]);
    expect(day?.timeOfDay[1]?.risks).toEqual([{ type: "weather", weatherSymbol: "showersheavy" }]);
  });

  it("threeDay() omits optional parameters", async () => {
    const { client, requests } = createClient([await fixture("forecast-3day")]);
    await client.forecast.threeDay(LOCATION);
    expect([...(requests[0]?.url.searchParams.keys() ?? [])]).toEqual(["units"]);
  });

  it("trend14Days() normalizes days and risks", async () => {
    const { client, requests } = createClient([await fixture("forecast-trend14days")]);
    const trend = await client.forecast.trend14Days(LOCATION, { units: "imperial" });
    expect(requests[0]?.url.pathname).toBe("/v02/forecast/12.5/-30.25/trend14days");
    expect(requests[0]?.url.searchParams.get("units")).toBe("imperial");
    expect(trend.data).toHaveLength(2);
    expect(trend.data[1]?.risks).toEqual([{ type: "wind", weatherSymbol: null }]);
    expect(trend.nextRun).toBe("2030-01-01T12:00:00+00:00");
  });
});
