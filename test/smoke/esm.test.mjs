// Smoke test of the built ESM bundle with node:test (runs on every supported
// Node.js version, including those the dev tooling no longer supports).
import assert from "node:assert/strict";
import { test } from "node:test";
import { Kachelmann, MissingApiKeyError, NotFoundError } from "../../dist/index.js";

const respond = (status, body) => async () =>
  new Response(JSON.stringify(body), { status, headers: { "content-type": "application/json" } });

test("ESM: sends the key and normalizes a response", async () => {
  let seen;
  const fetch = async (url, init) => {
    seen = { url: String(url), key: new Headers(init.headers).get("x-api-key") };
    return respond(200, { lat: 12.5, lon: -30.25, data: [] })();
  };
  const client = new Kachelmann({ apiKey: "test-key-not-real", fetch });
  const current = await client.current({ lat: 12.5, lon: -30.25 });
  assert.equal(seen.url, "https://api.kachelmannwetter.com/v02/current/12.5/-30.25?units=metric");
  assert.equal(seen.key, "test-key-not-real");
  assert.deepEqual(current.data, {});
});

test("ESM: typed errors", async () => {
  const client = new Kachelmann({ apiKey: "test-key-not-real", fetch: respond(404, {}) });
  await assert.rejects(client.stations.latest("1"), NotFoundError);
  const anonymous = new Kachelmann({ apiKey: "", fetch: respond(200, {}) });
  await assert.rejects(anonymous.current({ lat: 0, lon: 0 }), MissingApiKeyError);
});
