// Smoke test of the built CommonJS bundle with node:test.
const assert = require("node:assert/strict");
const { test } = require("node:test");
const { Kachelmann, KachelmannError, mpsToKmh } = require("../../dist/index.cjs");

test("CJS: exports load and work", async () => {
  assert.equal(mpsToKmh(10), 36);
  const fetch = async () => new Response("not json", { status: 200 });
  const client = new Kachelmann({ apiKey: "test-key-not-real", fetch });
  await assert.rejects(client.tools.astronomy({ lat: 1, lon: 2 }), KachelmannError);
});
