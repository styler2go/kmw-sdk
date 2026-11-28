import { describe, expect, it } from "vitest";
import { Kachelmann } from "../src/index.js";
import { createClient, fixture, LOCATION, mockFetch, TEST_KEY } from "./helpers.js";

const SVG = '<svg xmlns="http://www.w3.org/2000/svg"/>';

describe("tools", () => {
  it("astronomy() turns dailyData into an array", async () => {
    const { client, requests } = createClient([await fixture("astronomy")]);
    const astronomy = await client.tools.astronomy(LOCATION);
    expect(requests[0]?.url.pathname).toBe("/v02/tools/astronomy/12.5/-30.25");
    expect(astronomy.dailyData).toHaveLength(1);
    expect(astronomy.dailyData[0]?.moonIllumination).toBe(61.5);
  });

  it("weatherSymbol() returns the SVG text and sends the key if configured", async () => {
    const { client, requests } = createClient([new Response(SVG)]);
    await expect(client.tools.weatherSymbol("rain_night")).resolves.toBe(SVG);
    expect(requests[0]?.url.pathname).toBe("/v02/tools/weatherSymbol/rain_night.svg");
    expect(requests[0]?.headers.get("accept")).toBe("image/svg+xml");
    expect(requests[0]?.headers.get("x-api-key")).toBe(TEST_KEY);
  });

  it("weatherSymbol() works without an API key", async () => {
    const { fetch, requests } = mockFetch(new Response(SVG));
    const client = new Kachelmann({ apiKey: "", fetch });
    await expect(client.tools.weatherSymbol("sunshine")).resolves.toBe(SVG);
    expect(requests[0]?.headers.get("x-api-key")).toBeNull();
  });

  it("weatherSymbolUrl() builds a URL without credentials", () => {
    const { client } = createClient([]);
    const url = client.tools.weatherSymbolUrl("partlycloudy");
    expect(url).toBe("https://api.kachelmannwetter.com/v02/tools/weatherSymbol/partlycloudy.svg");
    expect(url).not.toContain(TEST_KEY);
  });

  it("rejects symbols that would change the path", () => {
    const { client } = createClient([]);
    expect(() => client.tools.weatherSymbolUrl("../current")).toThrow(TypeError);
    expect(() => client.tools.weatherSymbolUrl("")).toThrow(TypeError);
  });
});
