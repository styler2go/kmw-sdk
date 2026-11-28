/**
 * System of units for forecast and current-weather values.
 *
 * | Quantity      | `metric`                | `imperial`               |
 * | ------------- | ----------------------- | ------------------------ |
 * | Temperature   | °C                      | °F                       |
 * | Wind speed    | **m/s** (not km/h!)     | mph                      |
 * | Precipitation | mm                      | inch                     |
 * | Snow amount   | mm water equivalent     | inch water equivalent    |
 * | Snow height   | m                       | inch                     |
 * | Altitude      | m                       | ft                       |
 *
 * Station observations ignore this setting: they are always metric with wind
 * speeds in **knots**.
 */
export type UnitSystem = "metric" | "imperial";

/** A position with `lat`/`lon` keys, as used by this API. */
export interface LatLon {
  /** Latitude in decimal degrees (WGS 84), −90 … 90. */
  readonly lat: number;
  /** Longitude in decimal degrees (WGS 84), −180 … 180. */
  readonly lon: number;
}

/** A position with `lat`/`lng` keys, as used by Google Maps, Leaflet and Mapbox. */
export interface LatLng {
  /** Latitude in decimal degrees (WGS 84), −90 … 90. */
  readonly lat: number;
  /** Longitude in decimal degrees (WGS 84), −180 … 180. */
  readonly lng: number;
}

/**
 * A geographic position in decimal degrees (WGS 84). Both `{ lat, lon }` and
 * `{ lat, lng }` are accepted, so map library objects and API responses can be
 * passed directly.
 */
export type Coordinates = LatLon | LatLng;

/** ISO 8601 date-time string, e.g. `"2022-01-01T12:00:00+00:00"`. */
export type DateTimeString = string;

/** ISO 8601 calendar date, e.g. `"2022-01-01"`. */
export type DateString = string;

/**
 * Horizontal resolution of the forecast model that produced a forecast.
 *
 * | Value        | Resolution |
 * | ------------ | ---------- |
 * | `STANDARD`   | ≥ ~10 km   |
 * | `HIGH`       | ≥ ~4 km    |
 * | `SUPER_HIGH` | < ~4 km    |
 */
export type ModelResolution = "STANDARD" | "HIGH" | "SUPER_HIGH";

/** Weather symbols currently documented by the API (without the `_night` suffix). */
export type WeatherSymbolBase =
  | "cloudy"
  | "fog"
  | "freezingrain"
  | "overcast"
  | "partlycloudy"
  | "rain"
  | "raindrizzle"
  | "rainheavy"
  | "severethunderstorm"
  | "showers"
  | "showersheavy"
  | "snow"
  | "snowheavy"
  | "snowrain"
  | "snowrainshowers"
  | "snowshowers"
  | "snowshowersheavy"
  | "sunshine"
  | "thunderstorm"
  | "wind";

/**
 * A symbol describing the weather situation, e.g. `"partlycloudy"` or
 * `"rain_night"`. Unknown future symbols are still accepted as plain strings.
 * Use `client.tools.weatherSymbol()` to get the matching SVG.
 */
export type WeatherSymbol = WeatherSymbolBase | `${WeatherSymbolBase}_night` | (string & {});

/**
 * Forecast models that can be requested explicitly. Omit the option to let
 * the API choose the best available model for the location.
 */
export type ForecastModel =
  | "ALL"
  | "AUSTRALIA"
  | "CANADA"
  | "DWD-MOSMIX"
  | "ECMWF"
  | "ECMWF_RAPID1H"
  | "GFS"
  | "HARMONIE"
  | "HRRR"
  | "ICON-D2"
  | "ICON-RUC"
  | "ICON00625"
  | "ICONWORLD"
  | "MULTIMOD"
  | "MULTIMOD-CEUR"
  | "SWISS1X1"
  | "SWISS1X1-MOS"
  | "SWISS1X1-NOW"
  | "SWISS4X4"
  | "SWISS4X4NOWCAST"
  | "SWISSMRF"
  | "UKMO"
  | (string & {});

/** A weather risk flagged for a day or part of a day. */
export interface WeatherRisk {
  /** Kind of risk. */
  readonly type: "wind" | "weather";
  readonly weatherSymbol: WeatherSymbol | null;
}

/** Fields shared by all forecast responses. */
export interface ForecastMeta<U extends UnitSystem = UnitSystem> {
  /** Latitude used for the forecast. */
  readonly lat: number;
  /** Longitude used for the forecast. */
  readonly lon: number;
  /** Altitude used for the forecast. Unit: m (metric) · ft (imperial). */
  readonly alt?: number | null;
  /** IANA time zone of the location, e.g. `"Europe/Berlin"`. */
  readonly timeZone: string;
  /** System of units of all values in this response. */
  readonly systemOfUnits: U;
  /** Model run the forecast is based on. */
  readonly run: DateTimeString;
}
