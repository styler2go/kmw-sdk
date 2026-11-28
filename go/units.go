package kmw

import "math"

// Unit conversion helpers. Forecasts use m/s for wind (metric), station
// observations use knots, and most people expect km/h. Round the results
// with [Round] if needed.

// KnotsToKmh converts knots to km/h.
func KnotsToKmh(kn float64) float64 { return kn * 1.852 }

// KnotsToMps converts knots to m/s.
func KnotsToMps(kn float64) float64 { return kn * 1852 / 3600 }

// KnotsToMph converts knots to mph.
func KnotsToMph(kn float64) float64 { return kn * 1.852 / 1.609344 }

// MpsToKmh converts m/s to km/h.
func MpsToKmh(mps float64) float64 { return mps * 3.6 }

// MpsToKnots converts m/s to knots.
func MpsToKnots(mps float64) float64 { return mps * 3600 / 1852 }

// MphToKmh converts mph to km/h.
func MphToKmh(mph float64) float64 { return mph * 1.609344 }

// KmhToMps converts km/h to m/s.
func KmhToMps(kmh float64) float64 { return kmh / 3.6 }

// CelsiusToFahrenheit converts °C to °F.
func CelsiusToFahrenheit(c float64) float64 { return c*9/5 + 32 }

// FahrenheitToCelsius converts °F to °C.
func FahrenheitToCelsius(f float64) float64 { return (f - 32) * 5 / 9 }

// MmToInch converts millimetres to inches.
func MmToInch(mm float64) float64 { return mm / 25.4 }

// InchToMm converts inches to millimetres.
func InchToMm(inch float64) float64 { return inch * 25.4 }

// Round rounds value to the given number of decimal places. Halves are
// rounded up (towards +Inf), like JavaScript's Math.round, so the result
// matches the other SDKs: Round(-2.5, 0) is -2.
func Round(value float64, digits int) float64 {
	factor := math.Pow(10, float64(digits))
	return math.Floor(value*factor+0.5) / factor
}

// WmoCategory is a rough group of WMO present weather codes (code table
// 4677).
type WmoCategory string

// The WMO categories and the codes they cover.
const (
	WmoNone         WmoCategory = "none"         // 0–3: no significant weather
	WmoHaze         WmoCategory = "haze"         // 4–9: haze, smoke, dust
	WmoMist         WmoCategory = "mist"         // 10–12: mist, shallow fog
	WmoNearby       WmoCategory = "nearby"       // 13–19: lightning, squalls, precipitation in sight
	WmoRecent       WmoCategory = "recent"       // 20–29: weather in the past hour, not now
	WmoDuststorm    WmoCategory = "duststorm"    // 30–35
	WmoBlowingSnow  WmoCategory = "blowingSnow"  // 36–39
	WmoFog          WmoCategory = "fog"          // 40–49
	WmoDrizzle      WmoCategory = "drizzle"      // 50–59
	WmoRain         WmoCategory = "rain"         // 60–69
	WmoSnow         WmoCategory = "snow"         // 70–79: solid precipitation, not showers
	WmoShowers      WmoCategory = "showers"      // 80–90
	WmoThunderstorm WmoCategory = "thunderstorm" // 91–99
)

// ClassifyWmoCode groups a WMO 4677 present weather code, such as the
// WmoCode of [AdvancedForecastEntry]. It returns false for values that are
// not whole numbers between 0 and 99.
func ClassifyWmoCode(code float64) (WmoCategory, bool) {
	if code != math.Trunc(code) || code < 0 || code > 99 {
		return "", false
	}
	switch {
	case code <= 3:
		return WmoNone, true
	case code <= 9:
		return WmoHaze, true
	case code <= 12:
		return WmoMist, true
	case code <= 19:
		return WmoNearby, true
	case code <= 29:
		return WmoRecent, true
	case code <= 35:
		return WmoDuststorm, true
	case code <= 39:
		return WmoBlowingSnow, true
	case code <= 49:
		return WmoFog, true
	case code <= 59:
		return WmoDrizzle, true
	case code <= 69:
		return WmoRain, true
	case code <= 79:
		return WmoSnow, true
	case code <= 90:
		return WmoShowers, true
	default:
		return WmoThunderstorm, true
	}
}
