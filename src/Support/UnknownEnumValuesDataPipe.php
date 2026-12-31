<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo\Support;

use BackedEnum;
use Spatie\LaravelData\DataPipes\DataPipe;
use Spatie\LaravelData\Support\Creation\CreationContext;
use Spatie\LaravelData\Support\DataClass;
use Szabrob\LaravelBillingo\Data\BillingoData;

/**
 * Turns values of nullable enum properties that are not part of the Billingo API spec into null,
 * so new values introduced by Billingo do not break reading responses.
 *
 * @internal
 */
final class UnknownEnumValuesDataPipe implements DataPipe
{
    /**
     * @param  array<array-key, mixed>  $properties
     * @param  CreationContext<BillingoData>  $creationContext
     * @return array<array-key, mixed>
     */
    public function handle(mixed $payload, DataClass $class, array $properties, CreationContext $creationContext): array
    {
        foreach ($properties as $name => $value) {
            $property = $class->properties[$name] ?? null;

            if ($property === null || $property->cast !== null || ! $property->type->isNullable) {
                continue;
            }

            if (! is_string($value) && ! is_int($value)) {
                continue;
            }

            $enum = $property->type->findAcceptedTypeForBaseType(BackedEnum::class);

            if ($enum !== null && is_subclass_of($enum, BackedEnum::class)) {
                $properties[$name] = UnknownEnumValues::resolve($enum, $value, $class->name, $property->name);
            }
        }

        return $properties;
    }
}
