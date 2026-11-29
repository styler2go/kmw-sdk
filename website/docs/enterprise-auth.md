# Enterprise authentication

The API also documents HTTP Basic and Bearer authentication, but only "for internal and enterprise use".
**Use it only if Meteologix told you to**; everyone else uses an API key.

With enterprise auth the client sends an `Authorization` header instead of `X-API-Key`. Don't pass an API key as well;
`KACHELMANN_API_KEY` is ignored. The SDKs' tests check the headers only, not a live enterprise account.

=== "TypeScript"

    ```ts
    const client = new Kachelmann({ auth: { type: "bearer", token: "<token from Meteologix>" } });
    // or: { type: "basic", username: "…", password: "…" }
    ```

=== "Python"

    ```python
    client = kmw.Kachelmann(auth=kmw.BearerAuth(token))
    # or: kmw.Kachelmann(auth=kmw.BasicAuth(username, password))
    ```

    Passing `api_key` as well raises `InvalidArgumentError`. Secrets are left out of `repr()`.

=== "Go"

    ```go
    client, err := kmw.NewClient(kmw.WithEnterpriseAuth(kmw.BearerAuth{Token: token}))
    // or: kmw.WithEnterpriseAuth(kmw.BasicAuth{Username: user, Password: password})
    ```

    Passing `WithAPIKey` as well makes `NewClient` return an error.

=== "PHP"

    ```php
    use Kmw\Sdk\BasicAuth;
    use Kmw\Sdk\BearerAuth;

    $client = new Kachelmann(auth: new BearerAuth('<token from Meteologix>'));
    // or: new BasicAuth('user', 'password')
    // or: auth: ['type' => 'bearer', 'token' => '…']
    ```

    Credentials do not show up in `var_dump()` or `print_r()` output.
