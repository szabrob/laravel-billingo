<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo\Data;

use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataPipeline;
use Spatie\LaravelData\DataPipes\CastPropertiesDataPipe;
use Spatie\LaravelData\Support\DataConfig;
use Szabrob\LaravelBillingo\Attributes\ResponseOnly;
use Szabrob\LaravelBillingo\Support\UnknownEnumValuesDataPipe;

abstract class BillingoData extends Data
{
    /**
     * Resolve enum values that are not part of the Billingo API spec before the properties are cast.
     */
    public static function pipeline(): DataPipeline
    {
        return parent::pipeline()
            ->replace(CastPropertiesDataPipe::class, UnknownEnumValuesDataPipe::class)
            ->through(CastPropertiesDataPipe::class);
    }

    /**
     * Transform the data object into a Billingo API payload, omitting unset (null) values and the
     * properties marked #[ResponseOnly], such as the ID of a partner fetched before updating it.
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        $payload = $this->toArray();

        foreach (app(DataConfig::class)->getDataClass(static::class)->properties as $property) {
            if ($property->attributes->has(ResponseOnly::class)) {
                unset($payload[$property->outputMappedName ?? $property->name]);
            }
        }

        return self::withoutNulls($payload);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function withoutNulls(array $values): array
    {
        $result = [];

        foreach ($values as $key => $value) {
            if ($value === null) {
                continue;
            }

            $result[$key] = is_array($value) ? self::withoutNulls($value) : $value;
        }

        return $result;
    }
}
