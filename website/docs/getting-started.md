# Getting started

## Install

=== "TypeScript"

    ```sh
    npm install kmw-sdk
    ```

    Zero dependencies, ESM and CommonJS. Runs on Node.js 20+, Deno, Bun and in browsers (native `fetch`).

=== "Python"

    ```sh
    pip install kmw-sdk            # synchronous client, standard library only
    pip install 'kmw-sdk[async]'   # adds httpx for AsyncKachelmann
    ```

    The distribution is called `kmw-sdk`; the import name is `kmw`. Python 3.10+.

=== "Go"

    ```sh
    go get github.com/styler2go/kmw-sdk/go
    ```

    ```go
    import kmw "github.com/styler2go/kmw-sdk/go"
    ```

    Standard library only, Go 1.25+. A `*kmw.Client` is safe for concurrent use.

=== "PHP"

    ```sh
    composer require kmw/sdk
    ```

    PHP 8.3+ with `ext-curl` and `ext-json`. Any PSR-18 client can replace curl.

## Get an API key

Create a key in the [Meteologix account portal](https://accounts.meteologix.com/subscriptions) under "Manage API Keys".
The Hobby plan allows two locations, 120 requests per minute and 700 per day.

Every client reads the key from the `KACHELMANN_API_KEY` environment variable unless you pass it explicitly.
Keep it out of your source code.

!!! warning "API locations"

    Depending on the plan, a key works worldwide or only for the **API locations** set in the account portal
    (Hobby / Smart-Home plans: at most two). Set them under "Manage API locations" in the
    [subscription list](https://accounts.meteologix.com/subscriptions) before the first request.
    A request for any other location fails with HTTP 403, see [Errors](errors.md#permission-denied-http-403).

## First call

=== "TypeScript"

    ```ts
    import { Kachelmann } from "kmw-sdk";

    // Reads KACHELMANN_API_KEY from the environment if `apiKey` is omitted.
    const client = new Kachelmann({ apiKey: process.env.KACHELMANN_API_KEY });

    const location = { lat: 52.52, lon: 13.41 };

    const current = await client.current(location);
    console.log(current.data.temp?.value, "°C");

    const forecast = await client.forecast.threeDay(location);
    for (const day of forecast.data) {
      console.log(day.dateTime, day.tempMin, "–", day.tempMax, "°C", day.weatherSymbol);
    }
    ```

=== "Python"

    ```python
    import kmw

    # Reads KACHELMANN_API_KEY from the environment if api_key is omitted.
    client = kmw.Kachelmann()
    berlin = {"lat": 52.52, "lon": 13.41}

    current = client.current(berlin)
    temp = current["data"].get("temp")
    if temp is not None:
        print(f"now: {temp['value']} °C")

    forecast = client.forecast.three_day(berlin)
    for day in forecast["data"]:
        print(f"{day['dateTime']}: {day.get('tempMin')}–{day.get('tempMax')} °C")
    ```

    Results are `TypedDict`s. Keys the API may leave out are optional (use `.get()`); `None` means the API sent `null`.

    The async client has the same methods as coroutines:

    ```python
    import asyncio

    import kmw


    async def main() -> None:
        async with kmw.AsyncKachelmann() as client:
            berlin = {"lat": 52.52, "lon": 13.41}
            current, days = await asyncio.gather(
                client.current(berlin),
                client.forecast.three_day(berlin),
            )
            print(current["data"]["temp"]["value"], days["data"][0]["tempMax"])


    asyncio.run(main())
    ```

=== "Go"

    ```go
    package main

    import (
    	"context"
    	"fmt"
    	"log"

    	kmw "github.com/styler2go/kmw-sdk/go"
    )

    func main() {
    	// Reads KACHELMANN_API_KEY from the environment if WithAPIKey is omitted.
    	client, err := kmw.NewClient()
    	if err != nil {
    		log.Fatal(err)
    	}
    	ctx := context.Background()
    	berlin := kmw.Location{Lat: 52.52, Lon: 13.41}

    	current, err := client.Current(ctx, berlin, nil)
    	if err != nil {
    		log.Fatal(err)
    	}
    	if temp, ok := current.Data["temp"].Number(); ok {
    		fmt.Printf("now: %.1f °C\n", temp)
    	}

    	forecast, err := client.Forecast.ThreeDay(ctx, berlin, nil)
    	if err != nil {
    		log.Fatal(err)
    	}
    	for _, day := range forecast.Data {
    		if day.TempMin != nil && day.TempMax != nil {
    			fmt.Printf("%s: %.0f–%.0f °C\n", day.DateTime, *day.TempMin, *day.TempMax)
    		}
    	}
    }
    ```

    Optional values are pointers (`*float64`, `*string`): `nil` means the API did not send the value.

=== "PHP"

    ```php
    <?php

    use Kmw\Sdk\Kachelmann;

    require __DIR__ . '/vendor/autoload.php';

    // Reads the KACHELMANN_API_KEY environment variable; or pass `apiKey: '…'`.
    $client = new Kachelmann();

    $location = ['lat' => 52.52, 'lon' => 13.41];

    $current = $client->current($location);
    echo $current['data']['temp']['value'] ?? '?', " °C\n";

    $forecast = $client->forecast->threeDay($location);
    foreach ($forecast['data'] as $day) {
        echo $day['dateTime'], ' ', $day['tempMin'] ?? '?', '–', $day['tempMax'] ?? '?', " °C\n";
    }
    ```

    Results are arrays with [PHPStan array shapes](api/php/Shapes.md).

## Client options

=== "TypeScript"

    ```ts
    const client = new Kachelmann({
      apiKey: "…", // default: process.env.KACHELMANN_API_KEY
      units: "imperial", // default: "metric"
      timeout: 5_000, // ms per attempt, default 10 000
      retry: 2, // default: off
    });
    ```

=== "Python"

    ```python
    client = kmw.Kachelmann(
        api_key=key,  # default: $KACHELMANN_API_KEY
        units="imperial",  # default: "metric"
        timeout=5,  # seconds per attempt, default 10, 0 disables
        retry=2,  # default: 0 (off), or kmw.RetryOptions(...)
        headers={"User-Agent": "my-app/1.0"},
        transport=kmw.UrllibTransport(proxies={}),  # or your own object with send()
    )
    ```

    All options are keyword-only. `Kachelmann` is a context manager; `close()` releases the transport.

=== "Go"

    ```go
    client, err := kmw.NewClient(
    	kmw.WithAPIKey(key),            // default: $KACHELMANN_API_KEY
    	kmw.WithUnits(kmw.Imperial),    // default: kmw.Metric
    	kmw.WithTimeout(5*time.Second), // per attempt, default 10 s, 0 disables
    	kmw.WithRetries(2),             // default: 0 (off)
    	kmw.WithHeaders(map[string]string{"User-Agent": "my-app/1.0"}),
    	kmw.WithHTTPClient(httpClient), // or kmw.WithTransport(roundTripper)
    )
    ```

=== "PHP"

    ```php
    $client = new Kachelmann(
        apiKey: '…',              // default: KACHELMANN_API_KEY
        units: 'metric',          // or 'imperial'
        timeout: 10.0,            // seconds per attempt, 0 = no timeout
        retry: 2,                 // or new RetryOptions(...); default: no retries
        headers: ['User-Agent' => 'my-app/1.0'],
        transport: null,          // default: CurlTransport, or a Psr18Transport
    );
    ```

Invalid options fail right away (TypeScript `RangeError`/`TypeError`, Python `kmw.InvalidArgumentError`,
Go an error matching `kmw.ErrInvalidArgument`, PHP `InvalidArgumentException`). Custom headers cannot override
`X-API-Key` or `Authorization`.

## Endpoints at a glance

| Endpoint | TypeScript | Python | Go | PHP |
| --- | --- | --- | --- | --- |
| `GET /current/{lat}/{lon}` | `current` | `current` | `Current` | `current` |
| `GET /forecast/…/standard/{steps}` | `forecast.standard` | `forecast.standard` | `Forecast.Standard` | `forecast->standard` |
| `GET /forecast/…/advanced/{steps}` | `forecast.advanced` | `forecast.advanced` | `Forecast.Advanced` | `forecast->advanced` |
| `GET /forecast/…/3day` | `forecast.threeDay` | `forecast.three_day` | `Forecast.ThreeDay` | `forecast->threeDay` |
| `GET /forecast/…/trend14days` | `forecast.trend14Days` | `forecast.trend_14_days` | `Forecast.Trend14Days` | `forecast->trend14Days` |
| `GET /station/search/{lat}/{lon}` | `stations.search` | `stations.search` | `Stations.Search` | `stations->search` |
| `GET /station/{id}/observations/latest` | `stations.latest` | `stations.latest` | `Stations.Latest` | `stations->latest` |
| `GET /station/{id}/observations/{steps}` | `stations.observations` | `stations.observations` | `Stations.Observations` / `Aggregates` | `stations->observations` |
| `GET /tools/astronomy/{lat}/{lon}` | `tools.astronomy` | `tools.astronomy` | `Tools.Astronomy` | `tools->astronomy` |
| `GET /tools/weatherSymbol/{symbol}.svg` | `tools.weatherSymbol` | `tools.weather_symbol` | `Tools.WeatherSymbol` | `tools->weatherSymbol` |

Next: [Locations](locations.md).
