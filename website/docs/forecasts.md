# Forecasts

| Method | Endpoint | Returns |
| --- | --- | --- |
| standard | `GET /forecast/{lat}/{lon}/standard/{steps}` | Standard parameter package in 1 h, 3 h or 6 h steps |
| advanced | `GET /forecast/{lat}/{lon}/advanced/{steps}` | Standard parameters plus min/max, cloud layers, radiation, snow, WMO code and weather symbol |
| three-day | `GET /forecast/{lat}/{lon}/3day` | Day and time-of-day summaries with risks |
| 14-day trend | `GET /forecast/{lat}/{lon}/trend14days` | 14-day trend with ranges and probabilities |

All forecasts use the client's [units](units.md) unless you override them per call. Wind speeds are in **m/s** (metric), not km/h.

## Standard and advanced

The time step is `1h`, `3h` or `6h`. Each entry covers the preceding time step.

=== "TypeScript"

    ```ts
    const hourly = await client.forecast.standard(location, "1h");
    for (const entry of hourly.data) {
      console.log(entry.dateTime, entry.temp, "°C", entry.windSpeed, "m/s");
    }

    const advanced = await client.forecast.advanced(location, "3h", { units: "imperial" });
    ```

=== "Python"

    ```python
    hourly = client.forecast.standard(berlin, "1h")
    for entry in hourly["data"]:
        print(entry["dateTime"], entry["temp"], "°C", entry.get("windSpeed"), "m/s")

    advanced = client.forecast.advanced(berlin, "3h", units="imperial")
    ```

=== "Go"

    ```go
    hourly, err := client.Forecast.Standard(ctx, berlin, kmw.Forecast1h, nil)
    if err != nil {
    	log.Fatal(err)
    }
    for _, entry := range hourly.Data {
    	if entry.WindSpeed != nil {
    		fmt.Println(entry.DateTime, entry.Temp, "°C", *entry.WindSpeed, "m/s")
    	}
    }

    advanced, err := client.Forecast.Advanced(ctx, berlin, kmw.Forecast3h, &kmw.UnitOptions{Units: kmw.Imperial})
    ```

    Time steps are the constants `kmw.Forecast1h`, `kmw.Forecast3h` and `kmw.Forecast6h`.

=== "PHP"

    ```php
    $hourly = $client->forecast->standard($location, '1h');
    foreach ($hourly['data'] as $entry) {
        echo $entry['dateTime'], ' ', $entry['temp'], ' °C ', $entry['windSpeed'] ?? '?', " m/s\n";
    }

    $advanced = $client->forecast->advanced($location, '3h', units: 'imperial');
    ```

## Three-day forecast

Day and time-of-day summaries with weather symbols and risks. Two optional parameters: the minimum number of days
(`minDays`) and the forecast `model`, e.g. `"ICON-D2"` or `"ECMWF"`. Without a model the API picks the best one for
the location. Which models your plan may request is not documented; unknown names are passed through.
Only the three-day forecast has a model choice.

=== "TypeScript"

    ```ts
    const forecast = await client.forecast.threeDay(location, { minDays: 3, model: "ICON-D2" });
    for (const day of forecast.data) {
      console.log(day.dateTime, day.tempMin, "–", day.tempMax, "°C", day.weatherSymbol);
    }
    ```

=== "Python"

    ```python
    forecast = client.forecast.three_day(berlin, min_days=3, model="ICON-D2")
    for day in forecast["data"]:
        print(day["dateTime"], day.get("tempMin"), day.get("tempMax"), day.get("weatherSymbol"))
    ```

=== "Go"

    ```go
    forecast, err := client.Forecast.ThreeDay(ctx, berlin, &kmw.ThreeDayOptions{MinDays: 3, Model: "ICON-D2"})
    if err != nil {
    	log.Fatal(err)
    }
    for _, day := range forecast.Data {
    	if day.TempMin != nil && day.TempMax != nil {
    		fmt.Printf("%s: %.0f–%.0f °C\n", day.DateTime, *day.TempMin, *day.TempMax)
    	}
    }
    ```

=== "PHP"

    ```php
    $forecast = $client->forecast->threeDay($location, minDays: 3, model: 'ICON-D2');
    foreach ($forecast['data'] as $day) {
        echo $day['dateTime'], ' ', $day['tempMin'] ?? '?', '–', $day['tempMax'] ?? '?', " °C\n";
    }
    ```

The three-day forecast also returns `precProb`, `precProb1mm` and `precProb10mm` (in %), which the spec does not
document. They are typed as optional.

## 14-day trend

Daily values with ranges (`tempMaxLow`…`tempMaxHigh`) and precipitation probabilities.

=== "TypeScript"

    ```ts
    const trend = await client.forecast.trend14Days(location);
    for (const day of trend.data) console.log(day.weekday, day.tempMin, day.tempMax, day.precProb1mm);
    ```

=== "Python"

    ```python
    trend = client.forecast.trend_14_days(berlin)
    for day in trend["data"]:
        print(day["weekday"], day.get("tempMin"), day.get("tempMax"), day.get("precProb1mm"))
    ```

=== "Go"

    ```go
    trend, err := client.Forecast.Trend14Days(ctx, berlin, nil)
    if err != nil {
    	log.Fatal(err)
    }
    for _, day := range trend.Data {
    	if day.TempMin != nil && day.TempMax != nil {
    		fmt.Printf("%s: %.0f–%.0f °C\n", day.Weekday, *day.TempMin, *day.TempMax)
    	}
    }
    ```

=== "PHP"

    ```php
    $trend = $client->forecast->trend14Days($location);
    foreach ($trend['data'] as $day) {
        echo $day['weekday'], ' ', $day['tempMin'] ?? '?', '–', $day['tempMax'] ?? '?', "\n";
    }
    ```

The field-by-field description of every result, with units, is in the [API reference](api/index.md).
