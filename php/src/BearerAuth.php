<?php

declare(strict_types=1);

namespace Kmw\Sdk;

use Kmw\Sdk\Exception\InvalidArgumentException;

/**
 * HTTP Bearer authentication with a token issued by Meteologix. **Enterprise
 * only**: the API documents it as "currently for internal and enterprise use
 * only". Use it only if Meteologix told you to; everyone else authenticates
 * with an API key.
 *
 * ```php
 * $client = new Kachelmann(auth: new BearerAuth($token));
 * ```
 */
final readonly class BearerAuth
{
    private string $token;

    /**
     * @param string $token The token, sent as `Authorization: Bearer <token>`.
     *                      Surrounding whitespace is removed.
     *
     * @throws InvalidArgumentException if the token is empty or contains whitespace or non-ASCII characters
     */
    public function __construct(#[\SensitiveParameter] string $token)
    {
        $token = trim($token);
        if ($token === '') {
            throw new InvalidArgumentException('auth.token must be a non-empty string');
        }
        if (preg_match('/^[\x21-\x7e]+$/D', $token) !== 1) {
            throw new InvalidArgumentException('auth.token must not contain whitespace or non-ASCII characters');
        }
        $this->token = $token;
    }

    /**
     * Value of the `Authorization` header.
     *
     * @internal
     */
    public function header(): string
    {
        return 'Bearer ' . $this->token;
    }

    /** @return array{token: string} */
    public function __debugInfo(): array
    {
        return ['token' => '***'];
    }
}
