import type { DateString, DateTimeString } from "./common.js";

/** Sun and moon times for one day. Times are `null` if the event does not happen (polar day/night). */
export interface AstronomyDay {
  /** Local date. */
  readonly dateTime: DateString;
  readonly sunrise?: DateTimeString | null;
  readonly sunset?: DateTimeString | null;
  /** When the sun is at its highest point. */
  readonly transit?: DateTimeString | null;
  /** Start of civil twilight (sun 6° below the horizon). */
  readonly civilDawn?: DateTimeString | null;
  /** End of civil twilight. */
  readonly civilDusk?: DateTimeString | null;
  /** Start of nautical twilight (sun 12° below the horizon). */
  readonly nauticalDawn?: DateTimeString | null;
  /** End of nautical twilight. */
  readonly nauticalDusk?: DateTimeString | null;
  /** Start of astronomical twilight (sun 18° below the horizon). */
  readonly astronomicalDawn?: DateTimeString | null;
  /** End of astronomical twilight. */
  readonly astronomicalDusk?: DateTimeString | null;
  /** Illuminated part of the moon. Unit: % (0–100). */
  readonly moonIllumination: number;
  /** Moon phase: 0 = new moon, 1–49 waxing, 50 = full moon, 51–99 waning. */
  readonly moonPhase: number;
  readonly moonRise?: DateTimeString | null;
  readonly moonSet?: DateTimeString | null;
}

/** Response of `tools.astronomy()`. */
export interface Astronomy {
  readonly lat: number;
  readonly lon: number;
  /** IANA time zone of the location. */
  readonly timeZone: string;
  /** When the values were calculated. */
  readonly run: DateTimeString;
  readonly nextFullMoon: DateTimeString;
  readonly nextNewMoon: DateTimeString;
  /** 14 days, starting today. */
  readonly dailyData: AstronomyDay[];
}
