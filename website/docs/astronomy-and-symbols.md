# Astronomy and weather symbols

## Astronomy

`GET /tools/astronomy/{lat}/{lon}` returns sun and moon times for 14 days, starting today, plus the next full and new
moon. Each day in `dailyData` has `sunrise`, `sunset`, `transit` (sun at its highest), civil, nautical and astronomical
dawn and dusk, `moonRise`, `moonSet`, `moonIllumination` (%) and `moonPhase` (0 = new moon, 50 = full moon).
Times are ISO 8601 strings in the location's time zone (`timeZone`).

=== "TypeScript"

    ```ts
    const sun = await client.tools.astronomy(location);
    const today = sun.dailyData[0];
    console.log(sun.timeZone, today?.sunrise, today?.sunset, "next full moon:", sun.nextFullMoon);
    ```

=== "Python"

    ```python
    sun = client.tools.astronomy(berlin)
    today = sun["dailyData"][0]
    print(sun["timeZone"], today.get("sunrise"), today.get("sunset"), "next full moon:", sun["nextFullMoon"])
    ```

=== "Go"

    ```go
    sun, err := client.Tools.Astronomy(ctx, berlin)
    if err != nil {
    	log.Fatal(err)
    }
    if today := sun.DailyData[0]; today.Sunrise != nil && today.Sunset != nil {
    	fmt.Println(sun.TimeZone, *today.Sunrise, *today.Sunset, "next full moon:", sun.NextFullMoon)
    }
    ```

=== "PHP"

    ```php
    $sun = $client->tools->astronomy($location);
    $today = $sun['dailyData'][0];
    echo $sun['timeZone'], ' ', $today['sunrise'] ?? '?', ' ', $today['sunset'] ?? '?', "\n";
    ```

## Weather symbols

Forecasts contain a `weatherSymbol` name such as `sunshine`, `partlycloudy`, `rain` or `thunderstorm`, with a `_night`
suffix at night. `GET /tools/weatherSymbol/{symbol}.svg` returns the matching SVG. The endpoint answered without an API
key in a live test (November 2026), so the URL helper, which sends no request, can be used directly in `<img src>`.

=== "TypeScript"

    ```ts
    const svg = await client.tools.weatherSymbol("partlycloudy_night"); // SVG markup
    const url = client.tools.weatherSymbolUrl("rain"); // no request
    ```

=== "Python"

    ```python
    svg = client.tools.weather_symbol("partlycloudy_night")  # SVG markup (str)
    url = client.tools.weather_symbol_url("rain")  # no request, also a plain method on AsyncKachelmann
    ```

=== "Go"

    ```go
    svg, err := client.Tools.WeatherSymbol(ctx, "partlycloudy_night") // SVG markup
    url, err := client.Tools.WeatherSymbolURL("rain")                 // no request; err for invalid names
    ```

=== "PHP"

    ```php
    $svg = $client->tools->weatherSymbol('partlycloudy_night'); // SVG markup
    $url = $client->tools->weatherSymbolUrl('rain');            // no request
    ```
