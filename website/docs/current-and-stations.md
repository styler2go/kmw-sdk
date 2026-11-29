# Current weather and stations

## Current weather

`GET /current/{lat}/{lon}` returns the current value of each parameter, keyed by parameter name. Each value has
`dateTime`, `name`, `value` and a `source`: a nearby station (`OBSERVATION`), a gridded analysis (`ANALYSIS`, Germany,
Austria, Switzerland and surroundings) or a forecast model (`FORECAST`, worldwide). Units follow the client's
[units](units.md), like forecasts.

=== "TypeScript"

    ```ts
    const current = await client.current(location);
    console.log(current.data.temp?.value, "°C", current.data.windSpeed?.value, "m/s");
    ```

=== "Python"

    ```python
    current = client.current(berlin)
    temp = current["data"].get("temp")
    if temp is not None:
        print(temp["value"], "°C from", temp.get("source"))
    ```

=== "Go"

    ```go
    current, err := client.Current(ctx, berlin, nil)
    if err != nil {
    	log.Fatal(err)
    }
    if temp, ok := current.Data["temp"].Number(); ok {
    	fmt.Printf("now: %.1f °C\n", temp)
    }
    ```

    Values are `kmw.CurrentValue`; `Number()` and `Bool()` convert them.

=== "PHP"

    ```php
    $current = $client->current($location);
    echo $current['data']['temp']['value'] ?? '?', " °C\n";
    ```

## Stations

!!! info "Station values are always metric"

    Station observations ignore the `units` option. Wind speeds are in **knots**, snow height in **cm** and global
    radiation in kJ/m² (24 h: J/cm²). See [Units](units.md) for conversion helpers.

### Search

`GET /station/search/{lat}/{lon}` lists stations near a location, nearest first. `radius` and the returned `distance` are
in km. The API answers radii above **25 km** with HTTP 403. The spec does not mention this limit and it may depend on the
plan, so the SDKs do not block larger values; compare against the exported constant instead
(TypeScript `STATION_SEARCH_MAX_RADIUS_KM`, Python `kmw.STATION_SEARCH_MAX_RADIUS_KM`, Go `kmw.StationSearchMaxRadius`,
PHP `StationsResource::MAX_RADIUS`).

=== "TypeScript"

    ```ts
    const stations = await client.stations.search(location, { radius: 10 });
    for (const s of stations) console.log(s.id, s.name, s.distance, "km", s.alt, "m");
    ```

=== "Python"

    ```python
    stations = client.stations.search(berlin, radius=10)
    for s in stations:
        print(s["id"], s["name"], s.get("distance"), "km")
    ```

=== "Go"

    ```go
    stations, err := client.Stations.Search(ctx, berlin, &kmw.StationSearchOptions{Radius: 10})
    if err != nil {
    	log.Fatal(err)
    }
    for _, s := range stations {
    	fmt.Println(s.ID, s.Name)
    }
    ```

=== "PHP"

    ```php
    $stations = $client->stations->search($location, radius: 10);
    foreach ($stations as $s) {
        echo $s['id'], ' ', $s['name'], ' ', $s['distance'] ?? '?', " km\n";
    }
    ```

### Latest values

`GET /station/{id}/observations/latest` returns the latest value of each measured parameter, keyed by name.

=== "TypeScript"

    ```ts
    const latest = await client.stations.latest("10637");
    console.log(latest.data.temp?.value, "°C at", latest.data.temp?.dateTime);
    ```

=== "Python"

    ```python
    latest = client.stations.latest("10637")
    temp = latest["data"].get("temp")
    if temp is not None:
        print(temp["value"], "°C at", temp["dateTime"])
    ```

=== "Go"

    ```go
    latest, err := client.Stations.Latest(ctx, "10637")
    if err != nil {
    	log.Fatal(err)
    }
    if gust, ok := latest.Data["windGust"].Number(); ok {
    	fmt.Printf("gusts: %.0f km/h\n", kmw.KnotsToKmh(gust))
    }
    ```

=== "PHP"

    ```php
    $latest = $client->stations->latest('10637');
    echo $latest['data']['temp']['value'] ?? '?', " °C\n";
    ```

### Observations

`GET /station/{id}/observations/{steps}` returns raw 10-minute values of the last 6 hours (`10min`), hourly aggregates
of the last 24 hours (`1h`) or daily aggregates of the last 7 days (`1d`). A `threshold` per parameter counts how
many values lie above it; it is sent as `threshold[name]=value`.

=== "TypeScript"

    ```ts
    const raw = await client.stations.observations("10637", "10min");
    const { data } = await client.stations.observations("10637", "1h", { threshold: { temp: 0 } });
    // data[i].thresholds.temp.countAbove
    ```

=== "Python"

    ```python
    raw = client.stations.observations("10637", "10min")
    obs = client.stations.observations("10637", "1h", threshold={"temp": 0})
    # obs["data"][i]["thresholds"]["temp"]["countAbove"]
    ```

    The return type follows the literal time step, so type checkers know whether you get raw values or aggregates.

=== "Go"

    ```go
    raw, err := client.Stations.Observations(ctx, "10637", nil) // 10-minute values
    obs, err := client.Stations.Aggregates(ctx, "10637", kmw.Observations1h,
    	&kmw.ObservationOptions{Threshold: map[string]float64{"temp": 0}})
    // obs.Data[i].Thresholds["temp"].CountAbove
    ```

    Go has separate methods for raw values (`Observations`) and aggregates (`Aggregates` with `kmw.Observations1h` or
    `kmw.Observations1d`).

=== "PHP"

    ```php
    $raw = $client->stations->observations('10637', '10min');
    $obs = $client->stations->observations('10637', '1h', threshold: ['temp' => 0, 'windGust' => 30]);
    // $obs['data'][$i]['thresholds']['temp']['countAbove']
    ```
