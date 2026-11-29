# Locations

Every location-based endpoint takes a latitude and a longitude in decimal degrees (WGS 84).
Coordinates outside −90…90 / −180…180 are rejected **before** any request is sent.

=== "TypeScript"

    A location is an object with `lat` and either `lon` or `lng`. Objects from Leaflet, Google Maps or Mapbox
    (`{ lat, lng }`) and from API responses (`{ lat, lon }`) can be passed directly:

    ```ts
    import type { Coordinates } from "kmw-sdk";

    const berlin: Coordinates = { lat: 52.52, lon: 13.41 };
    await client.current({ lat: 52.52, lng: 13.41 }); // same request

    const [station] = await client.stations.search(berlin);
    if (station) await client.forecast.threeDay(station); // station has lat/lon
    ```

    Invalid coordinates throw a `RangeError`. The types `LatLon`, `LatLng` and `Coordinates` (either of the two) are exported.

=== "Python"

    A location is a mapping with `lat` and `lon` (or `lng`), or a `(lat, lon)` tuple. Other keys are ignored,
    so a station from a search can be passed on directly:

    ```python
    berlin = {"lat": 52.52, "lon": 13.41}
    client.current((52.52, 13.41))  # same request

    stations = client.stations.search(berlin, radius=10)
    if stations:
        trend = client.forecast.trend_14_days(stations[0])
    ```

    Out-of-range coordinates, NaN, infinities, non-numbers and a `lon` that conflicts with `lng` raise
    `kmw.InvalidArgumentError`.

=== "Go"

    A `kmw.Location` holds `Lat` and `Lon`. Stations have a `Location()` method, so a search result can be passed on directly:

    ```go
    berlin := kmw.Location{Lat: 52.52, Lon: 13.41}

    stations, err := client.Stations.Search(ctx, berlin, &kmw.StationSearchOptions{Radius: 10})
    if err == nil && len(stations) > 0 {
    	forecast, err := client.Forecast.Trend14Days(ctx, stations[0].Location(), nil)
    	// ...
    }
    ```

    Out-of-range coordinates, NaN and infinities return an error matching `kmw.ErrInvalidArgument`.

=== "PHP"

    A location is an array with `lat` and either `lon` or `lng`, or a `Kmw\Sdk\Location`:

    ```php
    use Kmw\Sdk\Location;

    $client->current(['lat' => 52.52, 'lon' => 13.41]);
    $client->current(['lat' => 52.52, 'lng' => 13.41]); // same request
    $client->current(new Location(52.52, 13.41));       // validated on construction

    [$station] = $client->stations->search(['lat' => 52.52, 'lon' => 13.41]);
    $client->forecast->threeDay(Location::from($station)); // a station has lat/lon
    ```

    Location arrays are typed as `array{lat, lon?, lng?}`; wrap arrays with more keys (such as a station) in
    `Location::from()` to keep PHPStan happy. Invalid coordinates throw an `InvalidArgumentException`.

## One location, many calls

`client.location()` fixes the location once and validates it right there. The returned location client has the same
methods as the client, without the location argument, and sends exactly the same requests.

=== "TypeScript"

    ```ts
    const berlin = client.location({ lat: 52.52, lon: 13.41 });

    const { data } = await berlin.current();
    const days = await berlin.forecast.threeDay({ units: "imperial" });
    const hourly = await berlin.forecast.standard("1h");
    const [nearest] = await berlin.stations.search({ radius: 10 });
    const sun = await berlin.tools.astronomy();
    ```

    `berlin.coordinates` holds the location as `{ lat, lon }`.

=== "Python"

    ```python
    berlin = client.location({"lat": 52.52, "lon": 13.41})

    current = berlin.current()
    days = berlin.forecast.three_day(units="imperial")
    hourly = berlin.forecast.standard("1h")
    nearest = berlin.stations.search(radius=10)
    sun = berlin.tools.astronomy()
    ```

    Returns a `kmw.LocationClient`; `berlin.coordinates` holds `{"lat": ..., "lon": ...}`.
    `AsyncKachelmann.location()` returns a `kmw.AsyncLocationClient` with the same methods as coroutines.

=== "Go"

    ```go
    berlin, err := client.Location(kmw.Location{Lat: 52.52, Lon: 13.41})
    if err != nil {
    	log.Fatal(err) // out-of-range coordinates, checked here once
    }
    current, err := berlin.Current(ctx, nil)
    days, err := berlin.Forecast.ThreeDay(ctx, nil)
    hourly, err := berlin.Forecast.Standard(ctx, kmw.Forecast1h, nil)
    stations, err := berlin.Stations.Search(ctx, &kmw.StationSearchOptions{Radius: 10})
    sun, err := berlin.Tools.Astronomy(ctx)
    ```

    Returns a `*kmw.LocationClient`, including the `...Raw` variants.

=== "PHP"

    ```php
    $berlin = $client->location(['lat' => 52.52, 'lon' => 13.41]); // validated here, once

    $current = $berlin->current();
    $days = $berlin->forecast->threeDay(units: 'imperial');
    $hourly = $berlin->forecast->standard('1h');
    $stations = $berlin->stations->search(radius: 10);
    $sun = $berlin->tools->astronomy();
    ```

    Returns a `Kmw\Sdk\LocationClient`, including the `...Raw()` variants; `$berlin->coordinates` holds the `Location`.
