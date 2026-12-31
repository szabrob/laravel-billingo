<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo\Data\Documents;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Szabrob\LaravelBillingo\Data\BillingoData;

#[MapName(SnakeCaseMapper::class)]
final class ProductItemData extends BillingoData
{
    public function __construct(
        public int $productId,
        public float $quantity,
        public ?string $comment = null,
    ) {}
}
