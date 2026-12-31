<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo\Data\Partners;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Szabrob\LaravelBillingo\Data\BillingoData;

#[MapName(SnakeCaseMapper::class)]
final class CustomLabelData extends BillingoData
{
    public function __construct(
        public ?string $label = null,
        public ?bool $isVisible = null,
    ) {}
}
