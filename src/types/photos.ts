/**
 * Types of the **experimental** weather photo endpoints (`client.photos`).
 *
 * These endpoints power the community weather photos on kachelmannwetter.com
 * and are **not part of the documented v02 API**. Field types were inferred
 * from observed responses and may change without notice.
 *
 * Photos are licensed to Kachelmann GmbH and contain personal data (uploader
 * names, locations). Respect the photographers' rights and applicable data
 * protection law when you store or display them.
 * @module
 */

/** Wind speed unit for `weatherData` in photo responses. */
export type PhotoWindUnit = "kmh" | "mph" | "knot" | "mps";

/** A community or DWD weather photo. */
export interface WeatherPhoto {
  readonly id: string;
  /** Display name of the uploader. */
  readonly name: string | null;
  /** When the photo was taken (as reported by the uploader). */
  readonly datetime: string;
  readonly likeCount: number;
  readonly views: number;
  /** Place name. */
  readonly locationName: string | null;
  readonly description: string | null;
  readonly lat: number | null;
  readonly lon: number | null;
  /** Image ID on the photo CDN. */
  readonly imageId: string | null;
  /** URL of the full-size image. */
  readonly url?: string | null;
  /** URL of a thumbnail. */
  readonly thumbnail?: string | null;
  /** `"community"` or `"dwd"`. */
  readonly source?: "community" | "dwd" | (string & {}) | null;
  readonly external?: unknown;
  /** Weather report attached to the photo. Shape not documented. */
  readonly weatherData?: unknown;
  /** Upload time. Only set by `photos.get()`. */
  readonly uploadedAt?: string | null;
  // EXIF data, if the uploader's camera provided it.
  readonly cameraMake?: string | null;
  readonly cameraModel?: string | null;
  readonly photoOriginalTime?: string | null;
  readonly exposureTime?: string | number | null;
  readonly apertureValue?: string | number | null;
  readonly focalLength?: string | number | null;
  readonly focalLength35mm?: string | number | null;
  readonly fieldOfView?: string | number | null;
  /** Altitude from EXIF. */
  readonly altitude?: string | number | null;
  readonly isoSpeed?: string | number | null;
}
