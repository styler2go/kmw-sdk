<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Support;

/**
 * Sets or unsets an environment variable (getenv, $_ENV and $_SERVER) for
 * one test and restores it afterwards.
 */
final class Env
{
    private function __construct(
        private readonly string $name,
        private readonly string|false $getenv,
        private readonly mixed $env,
        private readonly mixed $server,
    ) {
    }

    public static function unset(string $name): self
    {
        $saved = self::save($name);
        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);

        return $saved;
    }

    public static function set(string $name, string $value): self
    {
        $saved = self::save($name);
        putenv($name . '=' . $value);
        unset($_ENV[$name], $_SERVER[$name]);

        return $saved;
    }

    public function restore(): void
    {
        if ($this->getenv === false) {
            putenv($this->name);
        } else {
            putenv($this->name . '=' . $this->getenv);
        }
        unset($_ENV[$this->name], $_SERVER[$this->name]);
        if ($this->env !== null) {
            $_ENV[$this->name] = $this->env;
        }
        if ($this->server !== null) {
            $_SERVER[$this->name] = $this->server;
        }
    }

    private static function save(string $name): self
    {
        return new self($name, getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null);
    }
}
