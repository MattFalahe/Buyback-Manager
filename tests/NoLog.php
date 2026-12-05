<?php

namespace BuybackManager\Tests;

/**
 * Stands in for Laravel's Log facade. Nothing is written anywhere; each line
 * is kept so a test can say what should, or should not, have been logged.
 */
final class NoLog
{
    /** @var array<int, array{level: string, message: string}> */
    public static array $lines = [];

    public static function __callStatic(string $name, array $arguments): void
    {
        self::$lines[] = ['level' => $name, 'message' => (string) ($arguments[0] ?? '')];
    }
}
