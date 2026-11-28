import type { HttpClient } from "../http.js";
import { type CallOptions, coordinatesPath, expectObject, requestOptions } from "../internal.js";
import { toArray } from "../normalize.js";
import type { Coordinates, WeatherSymbol } from "../types/common.js";
import type { Astronomy, AstronomyDay } from "../types/tools.js";

const SYMBOL_PATTERN = /^[A-Za-z0-9_-]+$/;

const symbolPath = (symbol: WeatherSymbol): string => {
  if (typeof symbol !== "string" || !SYMBOL_PATTERN.test(symbol)) {
    throw new TypeError(`Invalid weather symbol: ${String(symbol)}`);
  }
  return `/tools/weatherSymbol/${symbol}.svg`;
};

/** Tool endpoints (astronomy, weather symbols). Access via `client.tools`. */
export class ToolsResource {
  readonly #http: HttpClient;

  /** @internal */
  constructor(http: HttpClient) {
    this.#http = http;
  }

  /** Sunrise, sunset, twilight and moon data for the next 14 days. */
  async astronomy(location: Coordinates, options?: CallOptions): Promise<Astronomy> {
    const raw = expectObject(
      await this.#http.get({
        path: `/tools/astronomy${coordinatesPath(location)}`,
        ...requestOptions(options),
      }),
      "astronomy",
    );
    return { ...raw, dailyData: toArray<AstronomyDay>(raw.dailyData) } as unknown as Astronomy;
  }

  /**
   * Downloads the SVG markup of a weather symbol, e.g. `"partlycloudy_night"`.
   * The API key is sent if one is configured; whether the endpoint requires
   * it is not documented.
   */
  async weatherSymbol(symbol: WeatherSymbol, options?: CallOptions): Promise<string> {
    return this.#http.get<string>({
      path: symbolPath(symbol),
      accept: "image/svg+xml",
      responseType: "text",
      auth: "optional",
      ...requestOptions(options),
    });
  }

  /**
   * URL of a weather symbol SVG, e.g. for an `<img src>`. The URL contains no
   * credentials. **Unconfirmed:** if the endpoint requires an API key, the URL
   * will not work without one; use `weatherSymbol()` then.
   */
  weatherSymbolUrl(symbol: WeatherSymbol): string {
    return this.#http.url(symbolPath(symbol));
  }
}
