import { afterEach, describe, expect, it, vi } from "vitest";
import { type EnterpriseAuth, Kachelmann, MissingApiKeyError } from "../src/index.js";
import { createClient, fixture, LOCATION, mockFetch } from "./helpers.js";

afterEach(() => {
  vi.unstubAllEnvs();
});

const withAuth = async (auth: EnterpriseAuth) => {
  const { client, requests } = createClient([await fixture("astronomy")], {
    apiKey: undefined,
    auth,
  });
  await client.tools.astronomy(LOCATION);
  return requests[0]?.headers;
};

describe("enterprise auth", () => {
  it("sends Basic credentials as UTF-8 base64 instead of the API key", async () => {
    const headers = await withAuth({ type: "basic", username: "user", password: "pässwörd" });
    expect(headers?.get("authorization")).toBe(
      `Basic ${Buffer.from("user:pässwörd", "utf8").toString("base64")}`,
    );
    expect(headers?.get("x-api-key")).toBeNull();
  });

  it("sends a Bearer token", async () => {
    const headers = await withAuth({ type: "bearer", token: " abc.DEF-123_~+/= " });
    expect(headers?.get("authorization")).toBe("Bearer abc.DEF-123_~+/=");
    expect(headers?.get("x-api-key")).toBeNull();
  });

  it("ignores KACHELMANN_API_KEY when auth is set", async () => {
    vi.stubEnv("KACHELMANN_API_KEY", "env-key-not-real");
    const headers = await withAuth({ type: "bearer", token: "t" });
    expect(headers?.get("x-api-key")).toBeNull();
  });

  it("never sends credentials to public endpoints", async () => {
    const { client, requests } = createClient([await fixture("photos-counts")], {
      apiKey: undefined,
      auth: { type: "bearer", token: "t" },
    });
    await client.photos.counts();
    expect(requests[0]?.headers.get("authorization")).toBeNull();
  });

  it("keeps a custom Authorization header from overriding the credentials", async () => {
    const { client, requests } = createClient([await fixture("astronomy")], {
      apiKey: undefined,
      auth: { type: "bearer", token: "t" },
      headers: { Authorization: "Bearer other" },
    });
    await client.tools.astronomy(LOCATION);
    expect(requests[0]?.headers.get("authorization")).toBe("Bearer t");
  });

  it("rejects invalid auth options without echoing secrets", () => {
    const { fetch } = mockFetch({});
    const invalid: unknown[] = [
      { type: "basic", username: "", password: "secret-1" },
      { type: "basic", username: "a:b", password: "secret-1" },
      { type: "basic", username: "a" },
      { type: "bearer", token: "  " },
      { type: "bearer", token: "secret 1" },
      { type: "bearer", token: "secret-ü" },
      { type: "digest" },
      null,
    ];
    for (const auth of invalid) {
      let error: unknown;
      try {
        new Kachelmann({ fetch, auth: auth as EnterpriseAuth });
      } catch (e) {
        error = e;
      }
      expect(error, JSON.stringify(auth)).toBeInstanceOf(TypeError);
      expect((error as Error).message).not.toContain("secret");
    }
  });

  it("rejects apiKey and auth together", () => {
    const { fetch } = mockFetch({});
    expect(
      () => new Kachelmann({ fetch, apiKey: "key", auth: { type: "bearer", token: "t" } }),
    ).toThrow(/either `apiKey` or `auth`/);
  });

  it("still throws MissingApiKeyError without any credentials", async () => {
    const { fetch, requests } = mockFetch({});
    const client = new Kachelmann({ fetch, apiKey: "" });
    await expect(client.tools.astronomy(LOCATION)).rejects.toBeInstanceOf(MissingApiKeyError);
    expect(requests).toHaveLength(0);
  });
});
