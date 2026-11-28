<?php

declare(strict_types=1);

namespace Kmw\Sdk;

use Kmw\Sdk\Exception\InvalidArgumentException;

/**
 * HTTP Basic authentication. **Enterprise only**: the API documents it as
 * "currently for internal and enterprise use only". Use it only if
 * Meteologix told you to; everyone else authenticates with an API key.
 *
 * ```php
 * $client = new Kachelmann(auth: new BasicAuth('user', $password));
 * ```
 */
final readonly class BasicAuth
{
    /**
     * @param string $username User name. Must not be empty or contain a colon (RFC 7617).
     *
     * @throws InvalidArgumentException if the user name is empty or contains a colon
     */
    public function __construct(
        public string $username,
        #[\SensitiveParameter]
        private string $password,
    ) {
        if (trim($username) === '') {
            throw new InvalidArgumentException('auth.username must be a non-empty string');
        }
        if (str_contains($username, ':')) {
            throw new InvalidArgumentException('auth.username must not contain a colon');
        }
    }

    /**
     * Value of the `Authorization` header.
     *
     * @internal
     */
    public function header(): string
    {
        return 'Basic ' . base64_encode($this->username . ':' . $this->password);
    }

    /** @return array{username: string, password: string} */
    public function __debugInfo(): array
    {
        return ['username' => $this->username, 'password' => '***'];
    }
}
