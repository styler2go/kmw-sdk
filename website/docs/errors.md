# Errors

The SDKs throw (or, in Go, return) typed errors. They all distinguish the same cases:

| Case | TypeScript | Python | Go | PHP |
| --- | --- | --- | --- | --- |
| Base type | `KachelmannError` | `kmw.KachelmannError` | any `error` | `KachelmannException` (interface) |
| No API key configured ¹ | `MissingApiKeyError` | `MissingAPIKeyError` | `ErrMissingAPIKey` | `MissingApiKeyException` |
| Invalid argument or option ¹ | `RangeError` / `TypeError` | `InvalidArgumentError` | `ErrInvalidArgument` | `InvalidArgumentException` |
| Any HTTP error | `ApiError` | `APIError` | `*APIError` | `ApiException` |
| 400 Bad Request | `BadRequestError` | `BadRequestError` | `*BadRequestError` | `BadRequestException` |
| 401 Unauthorized | `AuthenticationError` | `AuthenticationError` | `*AuthenticationError` | `AuthenticationException` |
| 403 Forbidden | `PermissionDeniedError` | `PermissionDeniedError` | `*PermissionDeniedError` | `PermissionDeniedException` |
| 404 Not Found | `NotFoundError` | `NotFoundError` | `*NotFoundError` | `NotFoundException` |
| 429 Too Many Requests | `RateLimitError` | `RateLimitError` | `*RateLimitError` | `RateLimitException` |
| 5xx | `ServerError` | `ServerError` | `*ServerError` | `ServerException` |
| Timeout | `RequestTimeoutError` | `APITimeoutError` | `*TimeoutError` | `TimeoutException` |
| Network failure | `ConnectionError` | `APIConnectionError` | `*ConnectionError` | `ConnectionException` |
| Body is not the expected JSON | `InvalidResponseError` | `InvalidResponseError` | `*InvalidResponseError` | `InvalidResponseException` |

¹ Raised before any request is sent.

HTTP errors carry the status code, the URL, the decoded [RFC 7807](https://www.rfc-editor.org/rfc/rfc7807) problem body
and the rate-limit headers of the failed response. A rate-limit error also tells you when to try again.

=== "TypeScript"

    ```ts
    import { PermissionDeniedError, RateLimitError } from "kmw-sdk";

    try {
      await client.stations.observations("10637", "1h");
    } catch (error) {
      if (error instanceof RateLimitError) console.log("Try again at", error.retryAfter); // Date
      else if (error instanceof PermissionDeniedError) console.log("Not in your plan");
      else throw error;
    }
    ```

    `ApiError` has `status`, `url`, `problem` and `rateLimit`.

=== "Python"

    ```python
    try:
        client.stations.observations("10637", "1h")
    except kmw.RateLimitError as error:
        print("try again at", error.retry_after)  # aware datetime or None
    except kmw.APIError as error:
        print("HTTP", error.status, error.problem)
    except kmw.KachelmannError:
        raise
    ```

    `APIError` has `status`, `method`, `url`, `problem`, `body` and `rate_limit`. `InvalidArgumentError` is also a `ValueError`.

=== "Go"

    ```go
    _, err := client.Stations.Aggregates(ctx, "10637", kmw.Observations1h, nil)
    var rateLimited *kmw.RateLimitError
    var apiErr *kmw.APIError
    switch {
    case errors.As(err, &rateLimited):
    	fmt.Println("try again at", rateLimited.RetryAfter)
    case errors.As(err, &apiErr):
    	fmt.Println("HTTP", apiErr.StatusCode, apiErr.Problem)
    case errors.Is(err, context.Canceled):
    	// your context was cancelled
    case err != nil:
    	log.Fatal(err)
    }
    ```

    Use `errors.Is` for the sentinel errors and `errors.As` for the types. `*APIError` has `StatusCode`, `URL`,
    `Problem`, `Body` and `RateLimit`.

=== "PHP"

    ```php
    use Kmw\Sdk\Exception\KachelmannException;
    use Kmw\Sdk\Exception\PermissionDeniedException;
    use Kmw\Sdk\Exception\RateLimitException;

    try {
        $client->stations->observations('10637', '1h');
    } catch (RateLimitException $e) {
        echo 'Try again at ', $e->getRetryAfter()?->format(DATE_ATOM), "\n";
    } catch (PermissionDeniedException) {
        echo "Not in your plan\n";
    } catch (KachelmannException $e) {
        echo $e->getMessage(), "\n";
    }
    ```

    `ApiException` has `getStatus()`, `getUrl()`, `getProblem()` and `getRateLimit()`. Messages look like
    `GET <url> failed with HTTP 403 (Forbidden: <detail>). <hint>`.

## Permission denied (HTTP 403)

Depending on the subscription, a key works worldwide or only for the **API locations** set in the
[account portal](https://accounts.meteologix.com/subscriptions) (Hobby / Smart-Home plans: at most two). The API has no
endpoint to read these locations, so the clients cannot check a location before sending a request. A request outside
your locations, or for a station your plan does not cover, fails with HTTP 403. The problem body holds the API's
explanation; the error message contains it too, followed by a hint to check the API locations
(Python `kmw.PERMISSION_DENIED_HINT`, Go `kmw.PermissionDeniedHint`).

=== "TypeScript"

    ```ts
    try {
      await client.forecast.threeDay({ lat: 48.14, lon: 11.58 });
    } catch (error) {
      if (error instanceof PermissionDeniedError) {
        console.log("Not covered by this key:", error.problem?.detail ?? error.message);
      } else throw error;
    }
    ```

=== "Python"

    ```python
    try:
        client.forecast.three_day({"lat": 48.14, "lon": 11.58})
    except kmw.PermissionDeniedError as error:
        print("not covered by this key:", error)
    ```

=== "Go"

    ```go
    _, err := client.Forecast.ThreeDay(ctx, kmw.Location{Lat: 48.14, Lon: 11.58}, nil)
    var denied *kmw.PermissionDeniedError
    if errors.As(err, &denied) {
    	fmt.Println("not covered by this key:", err)
    }
    ```

=== "PHP"

    ```php
    try {
        $client->forecast->threeDay(['lat' => 48.14, 'lon' => 11.58]);
    } catch (PermissionDeniedException $e) {
        echo 'Not covered by this key: ', $e->getMessage(), "\n";
        $problem = $e->getProblem(); // e.g. ['title' => 'Forbidden', 'detail' => '…']
    }
    ```

## Credentials stay out of errors

Error messages never contain your API key or enterprise credentials. They are sent only in a header (`X-API-Key` or
`Authorization`), never in a URL.
