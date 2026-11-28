<?php

declare(strict_types=1);

namespace Kmw\Sdk\Internal;

use Kmw\Sdk\BasicAuth;
use Kmw\Sdk\BearerAuth;
use Kmw\Sdk\Exception\InvalidArgumentException;

/**
 * The header that carries the credentials. Error messages never contain them.
 *
 * @internal
 */
final readonly class Credentials
{
    public const ENV_VAR = 'KACHELMANN_API_KEY';

    /**
     * @param 'X-API-Key'|'Authorization' $header
     */
    private function __construct(
        public string $header,
        #[\SensitiveParameter]
        public string $value,
    ) {
    }

    /**
     * Turns the client options into the header to send, or null if there are
     * no credentials. `$auth` may be a value object or an array like
     * `['type' => 'bearer', 'token' => '...']`.
     *
     * @param BasicAuth|BearerAuth|array<array-key, mixed>|null $auth
     *
     * @throws InvalidArgumentException
     */
    public static function resolve(
        #[\SensitiveParameter]
        ?string $apiKey,
        #[\SensitiveParameter]
        BasicAuth|BearerAuth|array|null $auth,
    ): ?self {
        $key = $apiKey === null ? '' : trim($apiKey);
        if ($auth === null) {
            $resolved = $key !== '' ? $key : self::envApiKey();
            if ($resolved === null) {
                return null;
            }
            if (preg_match('/[\x00-\x1f\x7f]/', $resolved) === 1) {
                throw new InvalidArgumentException('The API key must not contain control characters or line breaks');
            }

            return new self('X-API-Key', $resolved);
        }
        if ($key !== '') {
            throw new InvalidArgumentException('Pass either `apiKey` or `auth`, not both');
        }
        if (\is_array($auth)) {
            $auth = self::fromArray($auth);
        }

        return new self('Authorization', $auth->header());
    }

    /**
     * The trimmed `KACHELMANN_API_KEY` environment variable, or null if unset or blank.
     */
    public static function envApiKey(): ?string
    {
        $candidates = [$_SERVER[self::ENV_VAR] ?? null, $_ENV[self::ENV_VAR] ?? null, getenv(self::ENV_VAR)];
        foreach ($candidates as $candidate) {
            if (\is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }

    /** @return array{header: string, value: string} */
    public function __debugInfo(): array
    {
        return ['header' => $this->header, 'value' => '***'];
    }

    /**
     * @param array<array-key, mixed> $auth
     */
    private static function fromArray(#[\SensitiveParameter] array $auth): BasicAuth|BearerAuth
    {
        $type = $auth['type'] ?? null;
        if ($type === 'basic') {
            $username = $auth['username'] ?? null;
            $password = $auth['password'] ?? null;
            if (!\is_string($username)) {
                throw new InvalidArgumentException('auth.username must be a non-empty string');
            }
            if (!\is_string($password)) {
                throw new InvalidArgumentException('auth.password must be a string');
            }

            return new BasicAuth($username, $password);
        }
        if ($type === 'bearer') {
            $token = $auth['token'] ?? null;
            if (!\is_string($token)) {
                throw new InvalidArgumentException('auth.token must be a non-empty string');
            }

            return new BearerAuth($token);
        }

        $shown = \is_string($type) && preg_match('/^[A-Za-z0-9_-]{1,32}$/D', $type) === 1 ? $type : get_debug_type($type);

        throw new InvalidArgumentException(\sprintf('auth.type must be "basic" or "bearer", got %s', $shown));
    }
}
