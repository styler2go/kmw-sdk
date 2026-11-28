/**
 * The API is served by a PHP backend: a list may be serialized as a JSON
 * array or as an object with numeric keys, and an empty map as `[]`. The spec
 * documents this as `oneOf: [array, object]` on almost every collection.
 * These helpers give every collection one stable shape.
 * @internal
 */

const isObject = (value: unknown): value is Record<string, unknown> =>
  typeof value === "object" && value !== null && !Array.isArray(value);

/** Array or object-map → array. `null`/`undefined` → `[]`. */
export function toArray<T>(value: unknown): T[] {
  if (Array.isArray(value)) return value as T[];
  if (isObject(value)) return Object.values(value) as T[];
  return [];
}

/** Like {@link toArray}, but keeps `null` (for fields documented as nullable). */
export function toArrayOrNull<T>(value: unknown): T[] | null {
  return value === null ? null : toArray<T>(value);
}

/**
 * Object-map or array → map keyed by `name`. An empty array (PHP's empty map)
 * becomes `{}`; array items are keyed by their `name` property.
 */
export function toRecordByName<T extends { name: string }>(value: unknown): Record<string, T> {
  if (isObject(value)) return value as Record<string, T>;
  const record: Record<string, T> = {};
  if (Array.isArray(value)) {
    for (const item of value) {
      if (isObject(item) && typeof item.name === "string") record[item.name] = item as T;
    }
  }
  return record;
}

/** Numeric strings → numbers; other values are passed through. */
export function toNumberish<T>(value: T): T | number {
  if (typeof value !== "string" || value.trim() === "") return value;
  const n = Number(value);
  return Number.isFinite(n) ? n : value;
}

/** Numbers and numeric strings → number; anything else → `null`. */
export function toNumberOrNull(value: unknown): number | null {
  if (typeof value === "number") return Number.isFinite(value) ? value : null;
  const n = toNumberish(value);
  return typeof n === "number" ? n : null;
}
