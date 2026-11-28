import { describe, expect, it } from "vitest";
import { InvalidResponseError, NotFoundError } from "../src/index.js";
import { createClient, fixture, json } from "./helpers.js";

describe("photos (experimental)", () => {
  it("never sends the API key", async () => {
    const { client, requests } = createClient([await fixture("photos-counts")], {
      headers: { "X-Api-Key": "custom" },
    });
    await client.photos.counts();
    expect(requests[0]?.headers.get("x-api-key")).toBeNull();
  });

  it("counts() returns the per-day counts", async () => {
    const { client, requests } = createClient([await fixture("photos-counts")]);
    await expect(client.photos.counts()).resolves.toEqual({ "2030-01-01": 3, "2030-01-02": 1 });
    expect(requests[0]?.url.pathname).toBe("/v02/community/weatherphotos/counts");
  });

  it("list() requests GeoJSON and returns the feature properties", async () => {
    const { client, requests } = createClient([await fixture("photos-list")]);
    const photos = await client.photos.list({
      from: new Date(Date.UTC(2030, 0, 1, 23)),
      to: "2030-01-02",
      windUnit: "kmh",
      units: "imperial",
    });
    expect(requests[0]?.url.pathname).toBe("/v02/community/weatherphotos/list");
    expect(Object.fromEntries(requests[0]?.url.searchParams ?? [])).toEqual({
      startDate: "2030-01-01",
      endDate: "2030-01-02",
      format: "geojson",
      windUnit: "kmh",
      lengthUnit: "anglo",
    });
    expect(photos).toHaveLength(1);
    expect(photos[0]?.id).toBe("ph-0001");
    expect(photos[0]?.url).toBe("https://photos.example.invalid/img-0001.jpg");
  });

  it("list() maps metric units and validates dates", async () => {
    const { client, requests } = createClient([await fixture("photos-list")]);
    await client.photos.list({ from: "2030-01-01", to: "2030-01-01", units: "metric" });
    expect(requests[0]?.url.searchParams.get("lengthUnit")).toBe("metrisch");
    await expect(client.photos.list({ from: "01.01.2030", to: "2030-01-01" })).rejects.toThrow(
      RangeError,
    );
    await expect(
      client.photos.list({ from: new Date(Number.NaN), to: "2030-01-01" }),
    ).rejects.toThrow(RangeError);
    expect(requests).toHaveLength(1);
  });

  it("get() unwraps the photo", async () => {
    const { client, requests } = createClient([await fixture("photos-detail")]);
    const photo = await client.photos.get("ph-0001");
    expect(requests[0]?.url.pathname).toBe("/v02/community/weatherphotos/ph-0001");
    expect(photo.views).toBe(16);
    expect(photo.uploadedAt).toBe("2030-01-01 10:05:00");
  });

  it("rejects a response whose status is not success", async () => {
    const { client } = createClient([{ status: "error", message: "nope" }]);
    await expect(client.photos.counts()).rejects.toBeInstanceOf(InvalidResponseError);
  });

  it("maps a missing photo to NotFoundError", async () => {
    const { client } = createClient([json({ status: "error" }, { status: 404 })]);
    await expect(client.photos.get("missing")).rejects.toBeInstanceOf(NotFoundError);
  });
});
