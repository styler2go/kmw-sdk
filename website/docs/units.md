# Units

Forecasts and current weather use the client's units, `metric` (default) or `imperial`. You can override them per call.
Forecast results report the system they use in `systemOfUnits`.

=== "TypeScript"

    ```ts
    const client = new Kachelmann({ units: "imperial" });
    const f = await client.forecast.standard(location, "1h"); // f.systemOfUnits: "imperial"
    const m = await client.forecast.standard(location, "1h", { units: "metric" });
    ```

=== "Python"

    ```python
    client = kmw.Kachelmann(units="imperial")
    f = client.forecast.standard(berlin, "1h")  # f["systemOfUnits"] == "imperial"
    m = client.forecast.standard(berlin, "1h", units="metric")
    ```

=== "Go"

    ```go
    client, _ := kmw.NewClient(kmw.WithUnits(kmw.Imperial))
    f, _ := client.Forecast.Standard(ctx, berlin, kmw.Forecast1h, nil) // f.SystemOfUnits == kmw.Imperial
    m, _ := client.Forecast.Standard(ctx, berlin, kmw.Forecast1h, &kmw.UnitOptions{Units: kmw.Metric})
    ```

=== "PHP"

    ```php
    $client = new Kachelmann(units: 'imperial');
    $f = $client->forecast->standard($location, '1h');                  // $f['systemOfUnits'] === 'imperial'
    $m = $client->forecast->standard($location, '1h', units: 'metric');
    ```

| Quantity | `metric` | `imperial` |
| --- | --- | --- |
| Temperature | °C | °F |
| Wind speed and gusts (forecast, current) | **m/s**, not km/h | mph |
| Precipitation | mm | inch |
| Snow amount (`snowAmount*`) | mm water equivalent ¹ | inch water equivalent ¹ |
| Snow height (forecast) | m | inch |
| Global radiation (forecast) | Wh/m² | Wh/m² |
| Sunshine (`sunHours`) | h | h |

¹ The spec gives `kg/m²`, which is the water equivalent and not snow depth. 1 mm of water equivalent is very roughly
1 cm of fresh snow, but the ratio varies a lot. `snowAmount` covers one forecast time step, i.e. the preceding 1, 3 or
6 hours; `snowAmount6h`/`12h`/`24h` cover their named windows. The spec does not state the window of `snowAmount`;
live data from November 2026 confirm it: six hourly values add up to `snowAmount6h`.

!!! warning "Station observations ignore `units`"

    They are always metric with wind in **knots**, snow height in **cm**, and global radiation in kJ/m² (24 h: J/cm²).

## Conversion helpers

Each SDK includes the same conversions: knots ↔ km/h, m/s, mph; m/s ↔ km/h, knots; mph → km/h; km/h → m/s;
°C ↔ °F; mm ↔ inch. Rounding is half up, like JavaScript's `Math.round`.
A WMO present-weather code (0–99, the `wmoCode` forecast field) can be mapped to a category such as `fog`, `drizzle`,
`rain`, `snow`, `showers` or `thunderstorm`.

=== "TypeScript"

    ```ts
    import { classifyWmoCode, knotsToKmh, mpsToKmh } from "kmw-sdk";

    mpsToKmh(4.2, 1); // 15.1
    knotsToKmh(10, 0); // 19
    classifyWmoCode(63); // "rain"
    ```

=== "Python"

    ```python
    from kmw import units

    units.mps_to_kmh(4.2, 1)  # 15.1
    units.knots_to_kmh(10, 0)  # 19.0
    units.classify_wmo_code(63)  # "rain" (None for other values)
    ```

=== "Go"

    ```go
    kmw.Round(kmw.MpsToKmh(4.2), 1)  // 15.1
    kmw.Round(kmw.KnotsToKmh(10), 0) // 19
    kmw.ClassifyWmoCode(63)          // kmw.WmoRain, true
    ```

=== "PHP"

    ```php
    use Kmw\Sdk\Units;

    Units::mpsToKmh(4.2, 1);    // 15.1
    Units::knotsToKmh(10, 0);   // 19.0
    Units::classifyWmoCode(63); // WmoCategory::Rain (null for unknown codes)
    ```
