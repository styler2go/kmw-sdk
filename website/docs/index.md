# Kachelmannwetter API SDKs

Typed clients for the [Kachelmannwetter / Meteologix weather API](https://api.kachelmannwetter.com/v02/_doc.json) (v02)
in TypeScript, Python, Go and PHP. Each SDK is written by hand for its language, and all of them have the same features:

- every documented endpoint: current weather, forecasts, station observations, astronomy and weather symbols
- the unit of every value in the docs
- normalized responses (collections are always lists or maps, numeric strings become numbers), or the raw response on request
- typed errors, timeouts, optional retries and rate-limit info
- `{ lat, lon }` or `{ lat, lng }` locations, or a client bound to one location
- optional enterprise Basic / Bearer authentication
- experimental modules for climate time series and community weather photos

| Language | Package | Install | Status |
| --- | --- | --- | --- |
| TypeScript / JavaScript | [`kmw-sdk`](https://www.npmjs.com/package/kmw-sdk) (npm) | `npm install kmw-sdk` | released |
| Python | [`kmw-sdk`](https://pypi.org/project/kmw-sdk/) (PyPI) | `pip install kmw-sdk` | not yet on PyPI |
| Go | [`github.com/styler2go/kmw-sdk/go`](https://pkg.go.dev/github.com/styler2go/kmw-sdk/go) | `go get github.com/styler2go/kmw-sdk/go` | released |
| PHP | [`kmw/sdk`](https://packagist.org/packages/kmw/sdk) (Composer) | `composer require kmw/sdk` | not yet on Packagist |

=== "TypeScript"

    ```ts
    import { Kachelmann } from "kmw-sdk";

    const client = new Kachelmann(); // reads KACHELMANN_API_KEY

    // Pass the location with each call ...
    const forecast = await client.forecast.threeDay({ lat: 52.52, lon: 13.41 });

    // ... or bind it once.
    const berlin = client.location({ lat: 52.52, lon: 13.41 });
    const current = await berlin.current();
    ```

=== "Python"

    ```python
    import kmw

    client = kmw.Kachelmann()  # reads KACHELMANN_API_KEY

    # Pass the location with each call, as a (lat, lon) tuple ...
    forecast = client.forecast.three_day((52.52, 13.41))

    # ... or bind it once.
    berlin = client.location((52.52, 13.41))
    current = berlin.current()
    ```

=== "Go"

    ```go
    client, err := kmw.NewClient() // reads KACHELMANN_API_KEY

    // Pass the location with each call ...
    forecast, err := client.Forecast.ThreeDay(ctx, kmw.Location{Lat: 52.52, Lon: 13.41}, nil)

    // ... or bind it once.
    berlin, err := client.Location(kmw.Location{Lat: 52.52, Lon: 13.41})
    current, err := berlin.Current(ctx, nil)
    ```

=== "PHP"

    ```php
    $client = new Kmw\Sdk\Kachelmann(); // reads KACHELMANN_API_KEY

    // Pass the location with each call ...
    $forecast = $client->forecast->threeDay(['lat' => 52.52, 'lon' => 13.41]);

    // ... or bind it once.
    $berlin = $client->location(['lat' => 52.52, 'lon' => 13.41]);
    $current = $berlin->current();
    ```

[Get started](getting-started.md){ .md-button .md-button--primary }
[API reference](api/index.md){ .md-button }

!!! tip "Pick your language once"

    Code examples come in tabs. When you pick a language in one tab, every tab on the site switches to it.

!!! note

    These are unofficial clients. They are not affiliated with Kachelmann GmbH or Meteologix AG.
    Using the API requires your own subscription and API key; their
    [terms of service](https://accounts.meteologix.com/static/api-nutzungsbedingungen) apply.
