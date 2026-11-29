# Raw responses

By default the SDKs normalize responses: the API serializes some collections as arrays and others as objects, sends
some numbers as strings and leaves out fields; the clients even that out. Collections are always lists or maps, and
numeric strings become numbers.

If you need the body exactly as the API sent it, ask for the raw response. It is available on every documented
endpoint: current weather, all forecasts, all station endpoints and astronomy. Arguments are still validated, and units
are still sent. The [experimental modules](experimental.md) have no raw option.

=== "TypeScript"

    ```ts
    const forecast = await client.forecast.standard(location, "1h", { raw: true });
    // forecast: RawStandardForecast. `data` may be an array or an object map, as documented in the spec.
    ```

    Raw results are typed after the OpenAPI spec.

=== "Python"

    ```python
    body = client.forecast.standard(berlin, "1h", raw=True)
    # body["data"] may be a list or an object map, as documented in the spec.
    ```

    Raw results are typed as `Any`. Only a body that is not JSON raises `kmw.InvalidResponseError`.

=== "Go"

    ```go
    body, err := client.Forecast.StandardRaw(ctx, berlin, kmw.Forecast1h, nil)
    // body is a json.RawMessage; "data" may be an array or an object map.
    ```

    Raw variants: `CurrentRaw`, `Forecast.StandardRaw`, `AdvancedRaw`, `ThreeDayRaw`, `Trend14DaysRaw`,
    `Stations.SearchRaw`, `LatestRaw`, `ObservationsRaw` (all time steps) and `Tools.AstronomyRaw`.

=== "PHP"

    ```php
    $forecast = $client->forecast->standardRaw($location, '1h');
    // $forecast['data'] may be a list or a map, as documented in the spec.
    ```

    Raw variants (`currentRaw()`, `forecast->*Raw()`, `stations->*Raw()`, `tools->astronomyRaw()`) return
    `json_decode(..., true)` of the body.
