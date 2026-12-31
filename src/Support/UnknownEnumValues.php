<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo\Support;

use BackedEnum;
use Closure;

/**
 * Resolves Billingo values to enum cases, tolerating values that are not part of the Billingo API spec.
 *
 * @internal Use Billingo::handleUnknownEnumValuesUsing() to be notified about unknown values.
 */
final class UnknownEnumValues
{
    /**
     * @var (Closure(string, string, class-string<BackedEnum>, mixed): mixed)|null
     */
    private static ?Closure $handler = null;

    /**
     * @param  (Closure(string, string, class-string<BackedEnum>, mixed): mixed)|null  $handler
     */
    public static function handleUsing(?Closure $handler): void
    {
        self::$handler = $handler;
    }

    /**
     * Get the enum case for the value, or null (after notifying the handler) when the enum has no such case.
     *
     * @template TEnum of BackedEnum
     *
     * @param  class-string<TEnum>  $enum
     * @return TEnum|null
     */
    public static function resolve(string $enum, mixed $value, string $dataClass, string $property): ?BackedEnum
    {
        // Every package enum is string backed (see the architecture tests).
        $case = is_string($value) || is_int($value) ? $enum::tryFrom((string) $value) : null;

        if ($case === null && self::$handler !== null) {
            (self::$handler)($dataClass, $property, $enum, $value);
        }

        return $case;
    }
}
