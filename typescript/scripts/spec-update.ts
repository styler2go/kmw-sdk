/**
 * Downloads the live OpenAPI spec into docs/api/_doc.json (repository root) and reports what
 * changed. `npm run spec:update` then regenerates src/generated/openapi.ts;
 * run `npm run typecheck` afterwards: test/types/spec-drift.ts fails where the
 * public types no longer match the spec.
 *
 * Requires Node.js 22.18+ (runs TypeScript directly). No API key needed.
 */
import { readFile, writeFile } from "node:fs/promises";

const SPEC_URL = "https://api.kachelmannwetter.com/v02/_doc.json";
const target = new URL("../../docs/api/_doc.json", import.meta.url);

interface Spec {
  openapi?: unknown;
  info?: { version?: unknown };
  paths?: Record<string, unknown>;
  components?: { schemas?: Record<string, unknown> };
}

const keys = (record: Record<string, unknown> | undefined): Set<string> =>
  new Set(Object.keys(record ?? {}));

function diff(label: string, before: Set<string>, after: Set<string>): void {
  const added = [...after].filter((k) => !before.has(k));
  const removed = [...before].filter((k) => !after.has(k));
  for (const k of added) console.log(`  + ${label} ${k}`);
  for (const k of removed) console.log(`  - ${label} ${k}`);
}

const response = await fetch(SPEC_URL, { headers: { Accept: "application/json" } });
if (!response.ok) throw new Error(`GET ${SPEC_URL} failed: HTTP ${response.status}`);
// Stored byte for byte as served, so a diff only shows real changes.
const nextText = await response.text();
const next = JSON.parse(nextText) as Spec;
if (typeof next.openapi !== "string" || !next.paths) {
  throw new Error("The downloaded document is not an OpenAPI spec");
}

const previousText = await readFile(target, "utf8").catch(() => "{}");
const previous = JSON.parse(previousText) as Spec;

if (nextText === previousText) {
  console.log(`Spec unchanged (version ${String(next.info?.version)}).`);
} else {
  await writeFile(target, nextText);
  console.log(
    `Spec updated: version ${String(previous.info?.version)} → ${String(next.info?.version)}`,
  );
  diff("path", keys(previous.paths), keys(next.paths));
  diff("schema", keys(previous.components?.schemas), keys(next.components?.schemas));
  console.log("Changed schemas show up as type errors in test/types/spec-drift.ts.");
}
