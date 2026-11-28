/**
 * Small unit conversion helpers. Forecasts use m/s for wind (metric), station
 * observations use knots, and most people expect km/h.
 * @module
 */

const round = (value: number, digits: number | undefined): number => {
  if (digits === undefined) return value;
  const factor = 10 ** digits;
  return Math.round(value * factor) / factor;
};

/** Knots → km/h. */
export const knotsToKmh = (kn: number, digits?: number): number => round(kn * 1.852, digits);
/** Knots → m/s. */
export const knotsToMps = (kn: number, digits?: number): number =>
  round((kn * 1852) / 3600, digits);
/** Knots → mph. */
export const knotsToMph = (kn: number, digits?: number): number =>
  round((kn * 1.852) / 1.609344, digits);
/** m/s → km/h. */
export const mpsToKmh = (mps: number, digits?: number): number => round(mps * 3.6, digits);
/** m/s → knots. */
export const mpsToKnots = (mps: number, digits?: number): number =>
  round((mps * 3600) / 1852, digits);
/** mph → km/h. */
export const mphToKmh = (mph: number, digits?: number): number => round(mph * 1.609344, digits);
/** km/h → m/s. */
export const kmhToMps = (kmh: number, digits?: number): number => round(kmh / 3.6, digits);
/** °C → °F. */
export const celsiusToFahrenheit = (c: number, digits?: number): number =>
  round((c * 9) / 5 + 32, digits);
/** °F → °C. */
export const fahrenheitToCelsius = (f: number, digits?: number): number =>
  round(((f - 32) * 5) / 9, digits);
/** Millimetres → inches. */
export const mmToInch = (mm: number, digits?: number): number => round(mm / 25.4, digits);
/** Inches → millimetres. */
export const inchToMm = (inch: number, digits?: number): number => round(inch * 25.4, digits);

/**
 * Rough group of a WMO present weather code (code table 4677, `0`–`99`):
 *
 * | Category        | Codes                                     |
 * | --------------- | ----------------------------------------- |
 * | `none`          | 0–3 (no significant weather)              |
 * | `haze`          | 4–9 (haze, smoke, dust)                   |
 * | `mist`          | 10–12 (mist, shallow fog)                 |
 * | `nearby`        | 13–19 (lightning, squalls, precipitation in sight) |
 * | `recent`        | 20–29 (weather in the past hour, not now) |
 * | `duststorm`     | 30–35                                     |
 * | `blowingSnow`   | 36–39                                     |
 * | `fog`           | 40–49                                     |
 * | `drizzle`       | 50–59                                     |
 * | `rain`          | 60–69                                     |
 * | `snow`          | 70–79 (solid precipitation, not showers)  |
 * | `showers`       | 80–90                                     |
 * | `thunderstorm`  | 91–99                                     |
 */
export type WmoCategory =
  | "none"
  | "haze"
  | "mist"
  | "nearby"
  | "recent"
  | "duststorm"
  | "blowingSnow"
  | "fog"
  | "drizzle"
  | "rain"
  | "snow"
  | "showers"
  | "thunderstorm";

/** Groups a WMO 4677 present weather code. Returns `undefined` for values outside 0–99. */
export function classifyWmoCode(code: number): WmoCategory | undefined {
  if (!Number.isInteger(code) || code < 0 || code > 99) return undefined;
  if (code <= 3) return "none";
  if (code <= 9) return "haze";
  if (code <= 12) return "mist";
  if (code <= 19) return "nearby";
  if (code <= 29) return "recent";
  if (code <= 35) return "duststorm";
  if (code <= 39) return "blowingSnow";
  if (code <= 49) return "fog";
  if (code <= 59) return "drizzle";
  if (code <= 69) return "rain";
  if (code <= 79) return "snow";
  if (code <= 90) return "showers";
  return "thunderstorm";
}
