# Experimental: climate and photos

The clients also offer two modules for endpoints that the kachelmannwetter.com website uses.

!!! danger "Not part of the documented API"

    These endpoints are not part of the documented v02 API. They may change or disappear without notice and are not
    covered by the packages' compatibility promise. They have no raw option.

## Climate time series

Climate stations, warming stripes, heatmaps and daily comparisons, as shown on the website's climate time-series page.
The module lives under `experimental` because it does not work with regular API keys yet: requests send **your own API
key**, and in a live test (November 2026) the API **rejected a customer key with HTTP 403**. It currently only works
with keys the API accepts for these endpoints. Responses are passed through mostly unchanged, including snake_case fields.

=== "TypeScript"

    ```ts
    const [hit] = await client.experimental.climate.search("Potsdam");
    if (!hit) throw new Error("No climate station found");
    const stripes = await client.experimental.climate.stripes(hit.name, { param: "tlmean", type: "difference", reference: "1961-1990" });
    // stripes.matrix: [year, categoryIndex, value][]   (tlmean °C, rrsum mm, shsum h)

    await client.experimental.climate.stations("DE");
    await client.experimental.climate.station(hit.name); // details, capabilities, records
    await client.experimental.climate.heatmap(hit.name, { param: "rrsum", by: "byMonth", year: 2024 });
    await client.experimental.climate.spaghetti(hit.name, { param: "tlmean", comparedYears: [2024, 2003] }); // at most 5 years
    ```

=== "Python"

    ```python
    climate = client.experimental.climate
    hits = climate.search("Potsdam")
    station_id = hits[0]["name"]
    stripes = climate.stripes(station_id, param="tlmean", type="difference", reference="1961-1990")
    # stripes["matrix"]: [year, category index, value]   (tlmean °C, rrsum mm, shsum h)

    climate.stations("DE")
    climate.station(station_id)  # details, capabilities, records
    climate.heatmap(station_id, param="rrsum", by="byMonth", year=2024)
    climate.spaghetti(station_id, param="tlmean", compared_years=[2024, 2003])  # at most 5
    ```

=== "Go"

    ```go
    climate := client.Experimental.Climate
    hits, err := climate.Search(ctx, "Potsdam")
    if err != nil || len(hits) == 0 {
    	log.Fatal("no climate station found", err)
    }
    id := hits[0].Name
    stripes, err := climate.Stripes(ctx, id, kmw.ClimateStripesOptions{
    	ClimateChartOptions: kmw.ClimateChartOptions{Param: kmw.ClimateMeanTemperature, Type: "difference", Reference: "1961-1990"},
    	By:                  "byYear",
    })
    // stripes.Matrix: []kmw.ClimateCell{Year, Index, Value}   (tlmean °C, rrsum mm, shsum h)

    climate.Stations(ctx, "DE")
    climate.Station(ctx, id) // details, capabilities, records
    climate.Heatmap(ctx, id, kmw.ClimateHeatmapOptions{
    	ClimateChartOptions: kmw.ClimateChartOptions{Param: kmw.ClimatePrecipitation}, By: "byMonth", Year: 2024,
    })
    climate.Spaghetti(ctx, id, kmw.ClimateSpaghettiOptions{
    	ClimateChartOptions: kmw.ClimateChartOptions{Param: kmw.ClimateMeanTemperature}, ComparedYears: []int{2024, 2003}, // at most 5
    })
    ```

=== "PHP"

    ```php
    $climate = $client->experimental->climate;

    $hit = $climate->search('Potsdam')[0] ?? throw new RuntimeException('No climate station found');
    $stripes = $climate->stripes($hit['name'], param: 'tlmean', type: 'difference', reference: '1961-1990');
    // $stripes['matrix']: list of [year, categoryIndex, value]   (tlmean °C, rrsum mm, shsum h)

    $climate->stations('DE');
    $climate->station($hit['name']); // details, capabilities, records
    $climate->heatmap($hit['name'], param: 'rrsum', by: 'byMonth', year: 2024);
    $climate->spaghetti($hit['name'], param: 'tlmean', comparedYears: [2024, 2003]); // at most 5 years
    ```

## Weather photos

Read-only access to the community weather photos. No API key is sent.

=== "TypeScript"

    ```ts
    const counts = await client.photos.counts(); // { "2026-11-27": 42, … }
    const photos = await client.photos.list({ from: "2026-11-27", to: "2026-11-28", units: "metric" });
    const photo = photos[0] && (await client.photos.get(photos[0].id));
    ```

=== "Python"

    ```python
    counts = client.photos.counts()  # {"2026-11-27": 42, ...}
    photos = client.photos.list("2026-11-27", "2026-11-28", units="metric")  # str, date or datetime
    photo = client.photos.get(photos[0]["id"])
    ```

=== "Go"

    ```go
    counts, err := client.Photos.Counts(ctx) // map["2026-11-27"]42
    photos, err := client.Photos.List(ctx, kmw.PhotoListOptions{From: "2026-11-27", To: "2026-11-28", Units: kmw.Metric})
    photo, err := client.Photos.Get(ctx, photos[0].ID)
    ```

=== "PHP"

    ```php
    $counts = $client->photos->counts(); // ['2026-11-27' => 42, …]
    $photos = $client->photos->list(from: '2026-11-27', to: new DateTimeImmutable('2026-11-28'), units: 'metric');
    $photo = isset($photos[0]) ? $client->photos->get($photos[0]['id']) : null;
    ```

!!! warning "Licensing and personal data"

    Photos are licensed to Kachelmann GmbH and include personal data (uploader names, locations). Respect copyright and
    data-protection law; do not republish them without permission. Liking, uploading and view counting need a user
    account and are not supported.
