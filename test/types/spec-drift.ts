/**
 * Compile-time drift check between the OpenAPI spec (generated types) and the
 * hand-written public types. Checked by `npm run typecheck`; never executed.
 *
 * If this file fails to compile after `npm run spec:update`, the API added,
 * removed or renamed fields: update `src/types/*` accordingly.
 */
import type { components } from "../../src/generated/openapi.js";
import type {
  AdvancedForecast,
  AdvancedForecastEntry,
  Astronomy,
  AstronomyDay,
  CurrentValue,
  CurrentWeather,
  DailyForecast,
  LatestObservationValue,
  StandardForecast,
  StandardForecastEntry,
  StationInformation,
  StationLatest,
  StationObservation,
  StationObservationAggregate,
  ThreeDayForecast,
  Threshold,
  TimeOfDayForecast,
  Trend14Days,
  TrendDay,
  UndocumentedPrecipitationProbabilities,
} from "../../src/index.js";

/** Fields seen in live responses but missing from the spec. */
type Undocumented = keyof UndocumentedPrecipitationProbabilities;

type Schemas = components["schemas"];

/** Resolves to `never` when both types have exactly the same keys. */
type KeyDiff<Spec, Ours> =
  | { missingInSdk: Exclude<keyof Spec, keyof Ours> }["missingInSdk"]
  | { unknownToSpec: Exclude<keyof Ours, keyof Spec> }["unknownToSpec"];

/** Fails to compile (showing the offending keys) unless `T` is `never`. */
type Same<T extends never> = T;

export type Checks = [
  Same<KeyDiff<Schemas["StandardResponse"], StandardForecast>>,
  Same<KeyDiff<Schemas["AdvancedResponse"], AdvancedForecast>>,
  Same<KeyDiff<Schemas["StandardResponseData"], StandardForecastEntry>>,
  Same<KeyDiff<Schemas["AdvancedResponseData"], AdvancedForecastEntry>>,
  Same<KeyDiff<Schemas["DailyWeatherResponseData"], Omit<DailyForecast, Undocumented>>>,
  Same<KeyDiff<Schemas["DailyWeatherTimeOfDayData"], Omit<TimeOfDayForecast, Undocumented>>>,
  Same<KeyDiff<Schemas["DailyWeatherResponse"], ThreeDayForecast>>,
  Same<KeyDiff<Schemas["Trend14DaysResponseData"], TrendDay>>,
  Same<KeyDiff<Schemas["Trend14DaysResponse"], Trend14Days>>,
  Same<KeyDiff<Schemas["CurrentWeatherResponse"], CurrentWeather>>,
  Same<KeyDiff<Schemas["CurrentWeatherResponseData"], CurrentValue>>,
  Same<KeyDiff<Schemas["StationInformation"], StationInformation>>,
  Same<KeyDiff<Schemas["StationObservationLatestResponse"], StationLatest>>,
  Same<KeyDiff<Schemas["StationObservationLatestData"], LatestObservationValue>>,
  Same<KeyDiff<Schemas["StationObservationData"], StationObservation>>,
  Same<KeyDiff<Schemas["StationObservationAggregateData"], StationObservationAggregate>>,
  Same<KeyDiff<Schemas["Threshold"], Threshold>>,
  Same<KeyDiff<Schemas["AstronomyResponse"], Astronomy>>,
  Same<KeyDiff<Schemas["AstronomyResponseData"], AstronomyDay>>,
];
