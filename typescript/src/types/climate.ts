/**
 * Types of the **experimental** climate endpoints (`client.climate`).
 *
 * These endpoints power the climate time series on kachelmannwetter.com and
 * are **not part of the documented v02 API**. Shapes are passed through
 * largely as the API returns them (including snake_case keys) and may change
 * without notice.
 * @module
 */

/**
 * Climate parameter:
 *
 * | Value    | Meaning              | Unit |
 * | -------- | -------------------- | ---- |
 * | `tlmean` | mean air temperature | °C   |
 * | `rrsum`  | precipitation sum    | mm   |
 * | `shsum`  | sunshine duration    | h    |
 */
export type ClimateParameter = "tlmean" | "rrsum" | "shsum";

/** A 30-year reference period such as `"1961-1990"` or `"1991-2020"`. */
export type ClimatePeriod = string;

/** Season used by `climate.stripes({ by: "bySeason" })`. */
export type ClimateSeason = "spring" | "summer" | "autumn" | "winter";

/** `absolute` values, or the `difference` to the reference period. */
export type ClimateValueType = "absolute" | "difference";

/** A span of years with data: `x` = first year, `x2` = last year (inclusive). */
export interface ClimateYearSpan {
  readonly x: number;
  readonly x2: number;
}

/** Years with data per parameter. */
export type ClimateAvailability = Readonly<Partial<Record<ClimateParameter, ClimateYearSpan[]>>>;

/** A station of `climate.stations()`. */
export interface ClimateMapStation {
  /** Data source, e.g. `"dwd_daily"`. */
  readonly member: string;
  /** ISO 3166-1 alpha-2 country code. */
  readonly country: string;
  /** Climate station ID for the other `climate` methods, e.g. `"dwd-00000"`. */
  readonly station: string;
  /** Display name. */
  readonly title: string;
  readonly lat: number;
  readonly lon: number;
  /** First day with data, e.g. `"1891-01-01 00:00:00+00"`. */
  readonly start: string;
  /** Highest temperature on record. Unit: °C. */
  readonly max?: number | null;
  /** Date of `max`. */
  readonly max_time?: string | null;
  /** Number of years with data. */
  readonly years: number;
  /** Share of available data, 0–1. */
  readonly availability: number;
  /** Data quality, 0–1. */
  readonly quality: number;
  readonly details?: ClimateAvailability;
}

/** A large city, shown on the climate map for orientation. */
export interface ClimateCity {
  readonly name: string;
  readonly lat: number;
  /** Longitude (named `lng` by the API). */
  readonly lng: number;
  readonly country: string;
  readonly population: number;
}

/** Response of `climate.stations()`. */
export interface ClimateStationList {
  readonly stations: ClimateMapStation[];
  readonly cities: ClimateCity[];
}

/** One hit of `climate.search()`. */
export interface ClimateSearchResult {
  /** Climate station ID for the other `climate` methods, e.g. `"dwd-00000"`. */
  readonly name: string;
  /** Display name. */
  readonly title: string;
  /** Internal numeric station ID. */
  readonly station_id: number;
  /** Data source, e.g. `"dwd_daily"`. */
  readonly member: string;
  /** ISO 3166-1 alpha-2 country code. */
  readonly country: string;
  /** First year with data. */
  readonly start: number;
  /** Last year with data. */
  readonly end: number;
  readonly years: number;
  readonly actual_years: number;
  /** Years with temperature data. */
  readonly tlmean_avail?: number;
  /** Years with precipitation data. */
  readonly rrsum_avail?: number;
  /** Distance to the matched place. Unit: **m**. `0` for a direct match. */
  readonly distance: number;
  /** `"m"` = the station itself matched, `"r"` = station near a matching place. */
  readonly feature: string;
  /** `"direct_match"` or the name of the matching place. */
  readonly source: string;
  readonly source_type: number;
  readonly number_max?: number;
  readonly match_type: number;
}

/** A filter of a climate chart, as used by the website's controls. */
export interface ClimateFilter {
  /** Query parameter(s) the filter sets, e.g. `["start", "end"]` or `"seasons"`. */
  readonly param: string | string[];
  /** Control type, e.g. `"year-span"`, `"select"`, `"toggle"`, `"year"`, `"year-multiselect"`. */
  readonly type: string;
  readonly name: string;
  readonly config: {
    readonly from?: number;
    readonly to?: number;
    readonly default?: unknown;
    /** Maximum number of selected values. */
    readonly limit?: number;
    readonly values?: string[];
  };
}

/** A chart type a climate station supports, with its parameters and filters. */
export interface ClimateCapability {
  /** Localized display name. */
  readonly name: string;
  readonly type: "stripes" | "heatmap" | "spaghetti" | (string & {});
  readonly parameters: {
    /** Reference periods available for this parameter. */
    readonly climatePeriods: ClimatePeriod[];
    readonly type: ClimateParameter;
    /** Localized display name. */
    readonly name: string;
    /** `"sum"` for totals (precipitation, sunshine), `"none"` for means. */
    readonly aggregation: "none" | "sum" | (string & {});
  }[];
  readonly filters: {
    /** Grouping, e.g. `"byYear"`, `"bySeason"`, `"byMonth"`, `"daily"`. */
    readonly groupType: string;
    readonly filters: ClimateFilter[];
  }[];
}

/** A record value of a climate station. */
export interface ClimateRecord {
  /** Unit of `temp`, e.g. `"°C"` or `"mm"`. */
  readonly unit: string;
  /** The record value (named `temp` for every record type). */
  readonly temp: number;
  /** When the record happened. */
  readonly date: string;
  /** Display format hint, e.g. for monthly records. */
  readonly format?: string;
}

/** Response of `climate.station()`. */
export interface ClimateStation {
  readonly station: {
    readonly details: {
      /** Climate station ID, e.g. `"dwd-00000"`. */
      readonly name: string;
      readonly title: string;
      /** Country name. */
      readonly country: string;
      readonly start: string;
      readonly end: string;
      /** Available reference periods. */
      readonly references: ClimatePeriod[];
      readonly region?: string | null;
      readonly source: string;
      readonly id: string;
    };
    readonly capabilities: ClimateCapability[];
    readonly observations: ClimateAvailability;
    readonly stationId: string;
  };
  readonly records: {
    /** Highest temperature. */
    readonly max_temp?: ClimateRecord;
    /** Lowest temperature. */
    readonly min_temp?: ClimateRecord;
    /** Highest daily precipitation. */
    readonly rain_day?: ClimateRecord;
    /** Highest monthly precipitation. */
    readonly rain_avg_month?: ClimateRecord;
    readonly [key: string]: ClimateRecord | undefined;
  };
}

/** The request parameters as echoed back by the API. */
export type ClimateRequestEcho = Readonly<Record<string, unknown>>;

/**
 * Response of `climate.stripes()` ("warming stripes").
 *
 * Each `matrix` row is `[year, categoryIndex, value]`, where `categoryIndex`
 * points into `categories`. Value unit: see {@link ClimateParameter}.
 */
export interface ClimateStripes {
  readonly categories: string[];
  readonly matrix: [year: number, categoryIndex: number, value: number | null][];
  readonly request: ClimateRequestEcho;
}

/**
 * Response of `climate.heatmap()`. Value unit: see {@link ClimateParameter}.
 *
 * - `monthly`: `[year, month (1–12), value]`
 * - `seasonal`: `[year, season (0 = spring, 1 = summer, 2 = autumn, 3 = winter), value]`
 * - `yearly`: `[year, 1, value]`
 */
export interface ClimateHeatmap {
  readonly type: ClimateValueType;
  readonly param: ClimateParameter;
  readonly matrix: {
    readonly monthly?: [year: number, month: number, value: number | null][];
    readonly seasonal?: [year: number, season: number, value: number | null][];
    readonly yearly?: [year: number, index: number, value: number | null][];
  };
  readonly request: ClimateRequestEcho;
}

/** A daily series of one year. Points are `[dayOfYear (1–366), value]`. */
export interface ClimateDailySeries {
  /** The year. */
  readonly name: number;
  /** Whether this year was requested in `comparedYears`. */
  readonly selected: boolean;
  readonly data: [dayOfYear: number, value: number | null][];
}

/** Response of `climate.spaghetti()`: one line per year plus the reference period. */
export interface ClimateSpaghetti {
  readonly series: ClimateDailySeries[];
  readonly reference: {
    /** Reference period, e.g. `"1961-1990"`. */
    readonly name: ClimatePeriod;
    readonly data: [dayOfYear: number, value: number | null][];
  };
  readonly request: ClimateRequestEcho;
}
