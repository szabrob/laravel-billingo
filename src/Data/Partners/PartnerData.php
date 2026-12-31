<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo\Data\Partners;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Szabrob\LaravelBillingo\Attributes\ResponseOnly;
use Szabrob\LaravelBillingo\Data\BillingoData;
use Szabrob\LaravelBillingo\Data\Shared\AddressData;
use Szabrob\LaravelBillingo\Enums\PartnerShowType;
use Szabrob\LaravelBillingo\Enums\PartnerTaxType;

#[MapName(SnakeCaseMapper::class)]
final class PartnerData extends BillingoData
{
    /**
     * @param  array<int, string>|null  $emails
     */
    public function __construct(
        #[ResponseOnly]
        public ?int $id = null,
        public ?string $name = null,
        public ?AddressData $address = null,
        public ?array $emails = null,
        public ?string $taxcode = null,
        public ?string $iban = null,
        public ?string $swift = null,
        public ?string $accountNumber = null,
        public ?string $phone = null,
        public ?string $generalLedgerNumber = null,
        public ?PartnerTaxType $taxType = null,
        public ?PartnerBillingSettingsData $customBillingSettings = null,
        public ?string $groupMemberTaxNumber = null,
        public ?PartnerGiroSettingsData $giroSettings = null,
        public ?PartnerShippingData $partnerShipping = null,
        public ?string $internalComment = null,
        public ?PartnerShowType $partnerShowType = null,
    ) {}
}
