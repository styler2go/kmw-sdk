# Timeouts, retries and rate limit

## Timeouts

The timeout applies **per attempt** and defaults to 10 seconds. Every call can override it.

=== "TypeScript"

    ```ts
    const client = new Kachelmann({ timeout: 5_000 }); // milliseconds

    const controller = new AbortController();
    const forecast = client.forecast.standard(location, "1h", { signal: controller.signal, timeout: 2_000 });
    ```

    Every method accepts `{ signal, timeout }`. Aborting through your signal rejects with the signal's `reason`.

=== "Python"

    ```python
    client = kmw.Kachelmann(timeout=5)  # seconds, 0 disables
    forecast = client.forecast.standard(berlin, "1h", timeout=30)  # this call only
    ```

    The async client waits with `asyncio.sleep`, so cancelling the task (for example with `asyncio.timeout()`) stops
    the call at once.

=== "Go"

    ```go
    client, err := kmw.NewClient(kmw.WithTimeout(5 * time.Second)) // 0 disables

    ctx, cancel := context.WithTimeout(context.Background(), 30*time.Second)
    defer cancel()
    forecast, err := client.Forecast.Standard(ctx, berlin, kmw.Forecast1h, nil)
    ```

    The context covers the whole call, including retry waits. When it is cancelled or its deadline passes, the call
    returns at once with an error that matches `context.Canceled` or `context.DeadlineExceeded` (not a `*kmw.TimeoutError`).

=== "PHP"

    ```php
    $client = new Kachelmann(timeout: 5.0); // seconds, 0 = no timeout
    $forecast = $client->forecast->standard($location, '1h', timeout: 2.0);
    ```

    The per-request timeout is enforced by `CurlTransport`; configure timeouts on your PSR-18 client if you use one.

## Retries

Retries are **off by default** because plans have a daily request limit. When enabled, they apply to connection errors,
timeouts, HTTP 500/502/503/504 and HTTP 429. A 429 is retried only if the `x-ratelimit-retry-after` time lies within the
maximum delay. Backoff is exponential with jitter: `min(maxDelay, minDelay · 2^attempt)`, multiplied by a random factor
between 0.5 and 1.

=== "TypeScript"

    ```ts
    const client = new Kachelmann({
      retry: { retries: 2, minDelay: 500, maxDelay: 10_000 }, // or simply `retry: 2`
    });
    ```

=== "Python"

    ```python
    client = kmw.Kachelmann(
        retry=kmw.RetryOptions(retries=2, min_delay=0.5, max_delay=10),
        # or simply retry=2 with the default delays
    )
    ```

=== "Go"

    ```go
    client, err := kmw.NewClient(
    	kmw.WithRetry(kmw.RetryConfig{Retries: 2, MinDelay: 500 * time.Millisecond, MaxDelay: 10 * time.Second}),
    	// or simply kmw.WithRetries(2) with the default delays
    )
    ```

=== "PHP"

    ```php
    use Kmw\Sdk\RetryOptions;

    $client = new Kachelmann(
        retry: new RetryOptions(retries: 2, minDelay: 0.5, maxDelay: 10.0), // or simply `retry: 2`
    );
    ```

    `RetryOptions` also accepts a `sleep` closure, e.g. for tests or async runtimes.

## Rate limit

The API reports its limits in `x-ratelimit-*` headers. The Hobby plan allows 120 requests per minute and 700 per day.
Each client keeps the headers of the most recent response that had any: `limit`, `remaining` and, after a 429,
`retryAfter`.

=== "TypeScript"

    ```ts
    await client.current(location);
    client.rateLimit; // { limit: 700, remaining: 623 } (retryAfter: Date after a 429)
    ```

=== "Python"

    ```python
    client.current(berlin)
    info = client.rate_limit
    if info is not None and info.remaining is not None:
        print(info.remaining, "requests left")  # retry_after is set after a 429
    ```

=== "Go"

    ```go
    client.Current(ctx, berlin, nil)
    if rl := client.RateLimit(); rl != nil && rl.Remaining != nil {
    	fmt.Println(*rl.Remaining, "requests left") // RetryAfter is set after a 429
    }
    ```

    `RateLimit()` returns a copy and is safe to call from several goroutines.

=== "PHP"

    ```php
    $client->current($location);
    $rateLimit = $client->rateLimit(); // RateLimit{limit: 700, remaining: 623}, or null
    $rateLimit?->retryAfter;           // DateTimeImmutable after a 429
    ```
