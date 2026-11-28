import { describe, expect, it } from "vitest";
import {
  celsiusToFahrenheit,
  classifyWmoCode,
  fahrenheitToCelsius,
  inchToMm,
  kmhToMps,
  knotsToKmh,
  knotsToMph,
  knotsToMps,
  mmToInch,
  mphToKmh,
  mpsToKmh,
  mpsToKnots,
} from "../src/index.js";

describe("unit conversions", () => {
  it("converts wind speeds", () => {
    expect(knotsToKmh(10)).toBeCloseTo(18.52);
    expect(knotsToMps(10, 2)).toBe(5.14);
    expect(knotsToMph(10, 1)).toBe(11.5);
    expect(mpsToKmh(10)).toBe(36);
    expect(mpsToKnots(10, 1)).toBe(19.4);
    expect(mphToKmh(10, 2)).toBe(16.09);
    expect(kmhToMps(36)).toBe(10);
  });

  it("converts temperatures and lengths", () => {
    expect(celsiusToFahrenheit(100)).toBe(212);
    expect(fahrenheitToCelsius(32)).toBe(0);
    expect(celsiusToFahrenheit(-40)).toBe(-40);
    expect(mmToInch(25.4)).toBe(1);
    expect(inchToMm(2)).toBe(50.8);
    expect(mmToInch(10, 2)).toBe(0.39);
  });
});

describe("classifyWmoCode", () => {
  it.each([
    [0, "none"],
    [5, "haze"],
    [10, "mist"],
    [17, "nearby"],
    [25, "recent"],
    [31, "duststorm"],
    [38, "blowingSnow"],
    [45, "fog"],
    [51, "drizzle"],
    [63, "rain"],
    [73, "snow"],
    [81, "showers"],
    [95, "thunderstorm"],
  ] as const)("classifies %i as %s", (code, category) => {
    expect(classifyWmoCode(code)).toBe(category);
  });

  it("returns undefined outside 0–99", () => {
    expect(classifyWmoCode(-1)).toBeUndefined();
    expect(classifyWmoCode(100)).toBeUndefined();
    expect(classifyWmoCode(1.5)).toBeUndefined();
  });
});
