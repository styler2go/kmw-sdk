import type {
  DateString,
  DateTimeString,
  ForecastMeta,
  ModelResolution,
  UnitSystem,
  WeatherRisk,
  WeatherSymbol,
} from "./common.js";

/**
 * Forecast resolution. It also determines how far the forecast reaches:
 *
 * | `timeSteps` | Forecast horizon |
 * | ----------- | ---------------- |
 * | `"1h"`      | up to 24 hours   |
 * | `"3h"`      | up to 120 hours  |
 * | `"6h"`      | up to 240 hours  |
 */
export type ForecastTimeSteps = "1h" | "3h" | "6h";

// ---------------------------------------------------------------------------
// Standard / advanced parameter packages
// ---------------------------------------------------------------------------

/**
 * One time step of the standard parameter package.
 *
 * Values marked "preceding timespan" cover the interval that ends at
 * `dateTime` and whose length is the requested `timeSteps`.
 */
export interface StandardForecastEntry {
  /** Valid time of the values. */
  readonly dateTime: DateTimeString;
  /** Whether it is daytime at `dateTime`. */
  readonly isDay: boolean;
  /** Air temperature 2 m above ground at `dateTime`. Unit: °C (metric) · °F (imperial). */
  readonly temp: number;
  /** Dew point at `dateTime`. Unit: °C (metric) · °F (imperial). */
  readonly dewpoint?: number | null;
  /** Air pressure reduced to mean sea level at `dateTime`. Unit: hPa (both systems). */
  readonly pressureMsl?: number | null;
  /** Relative humidity. Unit: % (0–100). */
  readonly humidityRelative?: number | null;
  /**
   * Average wind speed over the preceding timespan.
   * Unit: **m/s** (metric) · mph (imperial). Multiply m/s by 3.6 for km/h,
   * see `mpsToKmh()`.
   */
  readonly windSpeed?: number | null;
  /** Direction the wind blows from, in degrees (0 = N, 90 = E, 180 = S, 270 = W). */
  readonly windDirection?: number | null;
  /** Wind gust speed over the preceding timespan. Unit: **m/s** (metric) · mph (imperial). */
  readonly windGust?: number | null;
  /** Maximum wind gust speed over the last 3 hours. Unit: **m/s** (metric) · mph (imperial). */
  readonly windGust3h?: number | null;
  /**
   * Effective cloud coverage over the preceding timespan, in % (0–100). Low
   * clouds are weighted more than high clouds.
   */
  readonly cloudCoverage?: number | null;
  /** Sunshine duration in the preceding timespan, in hours (`0.5` = 30 minutes). */
  readonly sunHours?: number | null;
  /**
   * Precipitation (rain and snow) in the current time step, i.e. within the
   * last 1 h / 3 h / 6 h depending on `timeSteps`. Unit: mm (metric) · inch (imperial).
   */
  readonly precCurrent?: number | null;
  /** Precipitation (rain and snow) over the previous 6 hours, if available. Unit: mm · inch. */
  readonly prec6h?: number | null;
  /**
   * Amount of snow as **water equivalent** (kg/m²). This is *not* a snow
   * depth: 1 mm water equivalent is very roughly 1 cm of fresh snow, but the
   * ratio varies a lot. Unit: mm water equivalent (metric) · inch water
   * equivalent (imperial).
   *
   * **Unconfirmed:** the spec does not state the time window of this field
   * (unlike `snowAmount6h`/`12h`/`24h` in the advanced package). It most likely
   * refers to the current time step like `precCurrent`, but this has not been
   * verified.
   */
  readonly snowAmount?: number | null;
  /** Snow depth on the ground. Unit: **m** (metric) · inch (imperial). */
  readonly snowHeight?: number | null;
}

/** One time step of the advanced parameter package. */
export interface AdvancedForecastEntry extends StandardForecastEntry {
  /** Minimum 2 m temperature in the preceding 6 hours. Unit: °C · °F. */
  readonly tempMin6h?: number | null;
  /** Maximum 2 m temperature in the preceding 6 hours. Unit: °C · °F. */
  readonly tempMax6h?: number | null;
  /** Minimum 2 m temperature in the preceding 12 hours. Unit: °C · °F. */
  readonly tempMin12h?: number | null;
  /** Maximum 2 m temperature in the preceding 12 hours. Unit: °C · °F. */
  readonly tempMax12h?: number | null;
  /** Low cloud coverage over the preceding timespan, in %. */
  readonly cloudCoverageLow?: number | null;
  /** Medium-height cloud coverage over the preceding timespan, in %. */
  readonly cloudCoverageMedium?: number | null;
  /** High cloud coverage over the preceding timespan, in %. */
  readonly cloudCoverageHigh?: number | null;
  /** Global radiation over the preceding timespan. Unit: Wh/m² (both systems). */
  readonly globalRadiation: number | null;
  /** Precipitation over the previous 12 hours, if available. Unit: mm · inch. */
  readonly prec12h?: number | null;
  /** Precipitation over the previous 24 hours, if available. Unit: mm · inch. */
  readonly prec24h?: number | null;
  /** Precipitation summed up since the start of the model run. Unit: mm · inch. */
  readonly precTotal?: number | null;
  /** Snow within the last 6 hours as water equivalent. Unit: mm WE · inch WE. */
  readonly snowAmount6h?: number | null;
  /** Snow within the last 12 hours as water equivalent. Unit: mm WE · inch WE. */
  readonly snowAmount12h?: number | null;
  /** Snow within the last 24 hours as water equivalent. Unit: mm WE · inch WE. */
  readonly snowAmount24h?: number | null;
  /**
   * Present weather code according to WMO code table 4677 (0–99), e.g. `61` =
   * slight continuous rain. See `classifyWmoCode()`.
   */
  readonly wmoCode?: number | null;
  /** Symbol for display purposes. */
  readonly weatherSymbol: WeatherSymbol | null;
}

/** Response of `forecast.standard()`. */
export interface StandardForecast<U extends UnitSystem = UnitSystem> extends ForecastMeta<U> {
  readonly resolution: ModelResolution;
  /** Time steps in chronological order. */
  readonly data: StandardForecastEntry[];
}

/** Response of `forecast.advanced()`. */
export interface AdvancedForecast<U extends UnitSystem = UnitSystem> extends ForecastMeta<U> {
  readonly resolution: ModelResolution;
  /** Time steps in chronological order. */
  readonly data: AdvancedForecastEntry[];
}

// ---------------------------------------------------------------------------
// 3-day forecast
// ---------------------------------------------------------------------------

/** Day names used by the 3-day forecast, handy as translation keys. */
export type DayName =
  | "today"
  | "tomorrow"
  | "monday"
  | "tuesday"
  | "wednesday"
  | "thursday"
  | "friday"
  | "saturday"
  | "sunday";

/** Part of a day: night (0–6), morning (6–12), afternoon (12–18), evening (18–24). */
export type TimeOfDay = "night" | "morning" | "afternoon" | "evening" | (string & {});

/**
 * Precipitation probabilities that the 3-day forecast returns but the spec
 * does not document (seen in live responses, November 2026). They may be
 * missing or change without notice.
 */
export interface UndocumentedPrecipitationProbabilities {
  /** Probability of any precipitation in this period, in %. Undocumented. */
  readonly precProb?: number | null;
  /** Probability of at least 1 mm of precipitation in this period, in %. Undocumented. */
  readonly precProb1mm?: number | null;
  /** Probability of at least 10 mm of precipitation in this period, in %. Undocumented. */
  readonly precProb10mm?: number | null;
}

interface DailySummaryValues extends UndocumentedPrecipitationProbabilities {
  /** Most probable maximum 2 m temperature. Unit: °C · °F. */
  readonly tempMax?: number | null;
  /** Most probable minimum 2 m temperature. Unit: °C · °F. */
  readonly tempMin?: number | null;
  /** Expected precipitation (rain and snow) in this period. Unit: mm · inch. */
  readonly precCurrent?: number | null;
  /** Most probable wind gust speed. Unit: **m/s** (metric) · mph (imperial). */
  readonly windGust?: number | null;
  /** Average wind speed. Unit: **m/s** (metric) · mph (imperial). */
  readonly windSpeed?: number | null;
  /** Average direction the wind blows from, in degrees (0 = N, 90 = E). */
  readonly windDirection?: number | null;
  readonly weatherSymbol: WeatherSymbol | null;
  /** Weather risks during this period. */
  readonly risks: WeatherRisk[];
}

/** Summary for one part of a day. */
export interface TimeOfDayForecast extends DailySummaryValues {
  readonly timeOfDay: TimeOfDay;
  /** Whether most of this period is during daytime. */
  readonly isDay: boolean;
}

/** Summary for one day. */
export interface DailyForecast extends DailySummaryValues {
  /** Local date. */
  readonly dateTime: DateString;
  /** `"today"`, `"tomorrow"` or the weekday. */
  readonly dayName: DayName;
  /** Most probable sunshine duration, in hours. */
  readonly sunHours?: number | null;
  /** Effective cloud coverage, in %. */
  readonly cloudCoverage?: number | null;
  /** Night, morning, afternoon and evening, in this order. */
  readonly timeOfDay: TimeOfDayForecast[];
}

/** Response of `forecast.threeDay()`. */
export interface ThreeDayForecast<U extends UnitSystem = UnitSystem> extends ForecastMeta<U> {
  readonly resolution: ModelResolution;
  /**
   * Three days. Early in the day the first entry is today; later in the day
   * the forecast starts with tomorrow.
   */
  readonly data: DailyForecast[];
}

// ---------------------------------------------------------------------------
// 14-day trend
// ---------------------------------------------------------------------------

/** One day of the 14-day trend. `…Low`/`…High` are the range across the models used. */
export interface TrendDay {
  /** Local date. */
  readonly dateTime: DateString;
  readonly isWeekend: boolean;
  /** Abbreviated weekday: `Mon`, `Tue`, `Wed`, `Thu`, `Fri`, `Sat`, `Sun`. */
  readonly weekday: string;
  /** Most probable maximum 2 m temperature. Unit: °C · °F. */
  readonly tempMax?: number | null;
  /** Lowest maximum temperature across models. Unit: °C · °F. */
  readonly tempMaxLow?: number | null;
  /** Highest maximum temperature across models. Unit: °C · °F. */
  readonly tempMaxHigh?: number | null;
  /** Most probable minimum 2 m temperature. Unit: °C · °F. */
  readonly tempMin?: number | null;
  /** Lowest minimum temperature across models. Unit: °C · °F. */
  readonly tempMinLow?: number | null;
  /** Highest minimum temperature across models. Unit: °C · °F. */
  readonly tempMinHigh?: number | null;
  /** Most probable precipitation amount. Unit: mm · inch. */
  readonly prec?: number | null;
  /** Lowest precipitation amount across models. Unit: mm · inch. */
  readonly precLow?: number | null;
  /** Highest precipitation amount across models. Unit: mm · inch. */
  readonly precHigh?: number | null;
  /** Probability of at least 1 mm of precipitation, in %. */
  readonly precProb1mm?: number | null;
  /** Probability of at least 10 mm of precipitation, in %. */
  readonly precProb10mm?: number | null;
  /** `"rain"`, `"snow"` or `"snowrain"` (rain, snow or sleet). */
  readonly precType?: "rain" | "snow" | "snowrain" | (string & {}) | null;
  /** 1 = normal precipitation, 2 = showers, 3 = heavy showers. */
  readonly precIntensity?: number | null;
  /** Text key describing precipitation, for display or translation. */
  readonly precWord?: string | null;
  /** Most probable wind gust speed. Unit: **m/s** (metric) · mph (imperial). */
  readonly windGust?: number | null;
  /** Lowest gust speed across models. Unit: **m/s** · mph. */
  readonly windGustLow?: number | null;
  /** Highest gust speed across models. Unit: **m/s** · mph. */
  readonly windGustHigh?: number | null;
  /** Astronomically possible sunshine duration without clouds, in hours. */
  readonly sunMaxPos?: number | null;
  /** Most probable sunshine duration, in hours. */
  readonly sunHours?: number | null;
  /** Sunshine relative to the possible maximum, in %. */
  readonly sunHoursRelative?: number | null;
  /** Lowest sunshine duration across models, in hours. */
  readonly sunHoursLow?: number | null;
  /** Highest sunshine duration across models, in hours. */
  readonly sunHoursHigh?: number | null;
  /** Cloud coverage in eighths (okta): `4` = 4/8 = 50 %. */
  readonly cloudCoverageEighths: number;
  /** `"clear"`, `"few"`, `"scattered"`, `"broken"` or `"overcast"`. */
  readonly cloudWord: "clear" | "few" | "scattered" | "broken" | "overcast" | (string & {});
  /** 1 = thunderstorms expected, 2 = heavy thunderstorms expected. */
  readonly thunderStorm?: number | null;
  readonly weatherSymbol: WeatherSymbol | null;
  /** Weather risks on this day. */
  readonly risks: WeatherRisk[];
}

/** Response of `forecast.trend14Days()`. */
export interface Trend14Days<U extends UnitSystem = UnitSystem> extends ForecastMeta<U> {
  /** Approximate time when the next trend will be available. */
  readonly nextRun: DateTimeString;
  readonly data: TrendDay[];
}
