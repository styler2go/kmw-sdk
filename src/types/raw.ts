/**
 * Unmodified API responses, returned when you pass `{ raw: true }`. The types
 * are generated from the OpenAPI spec (`docs/api/_doc.json`), so collections
 * keep the spec's `array | object` unions and numbers may be strings.
 * @module
 */
import type { operations } from "../generated/openapi.js";

type Ok<Op extends keyof operations> = operations[Op]["responses"][200] extends {
  content: { "application/json": infer Body };
}
  ? Body
  : never;

/** Raw response of `client.current()`. */
export type RawCurrentWeather = Ok<"get_current_weather">;
/** Raw response of `client.forecast.standard()`. */
export type RawStandardForecast = Ok<"get_forecast_standard">;
/** Raw response of `client.forecast.advanced()`. */
export type RawAdvancedForecast = Ok<"get_forecast_advanced">;
/** Raw response of `client.forecast.threeDay()`. */
export type RawThreeDayForecast = Ok<"get_forecast_3days">;
/** Raw response of `client.forecast.trend14Days()`. */
export type RawTrend14Days = Ok<"get_forecast_trend14days">;
/** Raw response of `client.stations.search()`. */
export type RawStationSearch = Ok<"get_station_search">;
/** Raw response of `client.stations.latest()`. */
export type RawStationLatest = Ok<"get_station_observations_latest">;
/** Raw response of `client.stations.observations()`: raw (`"10min"`) or aggregated (`"1h"`, `"1d"`). */
export type RawObservations = Ok<"get_station_observations">;
/** Raw response of `client.tools.astronomy()`. */
export type RawAstronomy = Ok<"get_tools_astronomy">;
