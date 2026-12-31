<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo\Data\Utils;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Szabrob\LaravelBillingo\Data\BillingoData;

#[MapName(SnakeCaseMapper::class)]
final class IdConversionData extends BillingoData
{
    public function __construct(
        public ?int $id = null,
        public ?int $legacyId = null,
    ) {}
}
