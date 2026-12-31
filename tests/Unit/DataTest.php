<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Exceptions\CannotCastEnum;
use Szabrob\LaravelBillingo\Billingo;
use Szabrob\LaravelBillingo\Data\BankAccounts\BankAccountData;
use Szabrob\LaravelBillingo\Data\BillingoData;
use Szabrob\LaravelBillingo\Data\Documents\CustomItemData;
use Szabrob\LaravelBillingo\Data\Documents\DocumentData;
use Szabrob\LaravelBillingo\Data\Documents\DocumentSettingsData;
use Szabrob\LaravelBillingo\Data\Organization\SubscriptionData;
use Szabrob\LaravelBillingo\Data\Partners\PartnerData;
use Szabrob\LaravelBillingo\Data\Products\ProductData;
use Szabrob\LaravelBillingo\Data\Shared\AddressData;
use Szabrob\LaravelBillingo\Enums\Country;
use Szabrob\LaravelBillingo\Enums\Currency;
use Szabrob\LaravelBillingo\Enums\DocumentFormat;
use Szabrob\LaravelBillingo\Enums\DocumentType;
use Szabrob\LaravelBillingo\Enums\Feature;
use Szabrob\LaravelBillingo\Enums\OnlinePayment;
use Szabrob\LaravelBillingo\Enums\PartnerTaxType;
use Szabrob\LaravelBillingo\Enums\PaymentStatus;
use Szabrob\LaravelBillingo\Enums\Round;
use Szabrob\LaravelBillingo\Enums\UnitPriceType;
use Szabrob\LaravelBillingo\Enums\Vat;

it('omits unset values from nested payloads', function () {
    $partner = new PartnerData(
        name: 'Teszt Kft.',
        address: new AddressData(countryCode: Country::HU, postCode: '1111', city: 'Budapest', address: 'Fő utca 1.'),
    );

    expect($partner->toPayload())->toBe([
        'name' => 'Teszt Kft.',
        'address' => ['country_code' => 'HU', 'post_code' => '1111', 'city' => 'Budapest', 'address' => 'Fő utca 1.'],
    ]);
});

it('leaves response-only fields out of payloads', function (BillingoData $data) {
    expect($data->toPayload())->not->toHaveKey('id')
        ->and($data->toArray())->toHaveKey('id', 7);
})->with([
    'partner' => fn () => new PartnerData(id: 7, name: 'Teszt Kft.'),
    'product' => fn () => new ProductData(name: 'Tanácsadás', currency: Currency::HUF, vat: Vat::Percent27, unit: 'óra', id: 7),
    'bank account' => fn () => new BankAccountData(name: 'OTP', accountNumber: '11773016-11111111', currency: Currency::HUF, id: 7),
]);

it('sends amounts as json numbers without rounding them', function () {
    $item = new CustomItemData(name: 'Kávé', unitPrice: 1270.1, unitPriceType: UnitPriceType::Gross, quantity: 10000, unit: 'db', vat: Vat::Percent27);

    expect(json_encode($item->toPayload()))->toContain('"unit_price":1270.1,', '"quantity":10000,')
        ->and(CustomItemData::from(['name' => 'Kávé', 'unit_price' => 0.1, 'unit_price_type' => 'gross', 'quantity' => 3, 'unit' => 'db', 'vat' => '27%'])->unitPrice)->toBe(0.1);
});

it('keeps false and empty string values in payloads', function () {
    $settings = new DocumentSettingsData(mediatedService: false, round: Round::None, orderNumber: '');

    expect($settings->toPayload())->toBe(['mediated_service' => false, 'round' => 'none', 'order_number' => '']);
});

it('casts billingo dates and treats empty dates as missing', function () {
    $document = DocumentData::from(['invoice_date' => '2026-11-08', 'paid_date' => '']);

    expect($document->invoiceDate)->toBeInstanceOf(CarbonImmutable::class)
        ->and($document->invoiceDate?->toDateString())->toBe('2026-11-08')
        ->and($document->paidDate)->toBeNull()
        ->and($document->toPayload())->toMatchArray(['invoice_date' => '2026-11-08']);
});

it('accepts date objects when creating data from arrays', function () {
    $document = DocumentData::from(['due_date' => new DateTime('2026-12-01')]);

    expect($document->dueDate?->toDateString())->toBe('2026-12-01');
});

it('casts and transforms enum lists', function () {
    $subscription = SubscriptionData::from(['features' => ['inventory', Feature::Softpos]]);

    expect($subscription->features)->toBe([Feature::Inventory, Feature::Softpos])
        ->and($subscription->toPayload())->toBe(['features' => ['inventory', 'softpos']])
        ->and(SubscriptionData::from(['features' => null])->features)->toBeNull();
});

it('turns enum values that are not part of the billingo spec into null', function () {
    $document = DocumentData::from(['id' => 1, 'type' => 'new-type', 'payment_status' => 'paid', 'partner' => ['tax_type' => 'NEW']]);

    expect($document->type)->toBeNull()
        ->and($document->paymentStatus)->toBe(PaymentStatus::Paid)
        ->and($document->partner?->taxType)->toBeNull()
        ->and(DocumentData::from(['type' => DocumentType::Invoice])->type)->toBe(DocumentType::Invoice);
});

it('leaves unknown values out of enum lists', function () {
    expect(SubscriptionData::from(['features' => ['inventory', 'new-feature', 42]])->features)->toBe([Feature::Inventory]);
});

it('notifies the handler about unknown enum values', function () {
    $unknown = [];

    Billingo::handleUnknownEnumValuesUsing(function (string $dataClass, string $property, string $enum, mixed $value) use (&$unknown): void {
        $unknown[] = [$dataClass, $property, $enum, $value];
    });

    DocumentData::from(['type' => 'new-type', 'payment_status' => 'paid', 'partner' => ['tax_type' => 'NEW']]);
    SubscriptionData::from(['features' => ['inventory', 'new-feature']]);

    expect($unknown)->toBe([
        [DocumentData::class, 'type', DocumentType::class, 'new-type'],
        [PartnerData::class, 'taxType', PartnerTaxType::class, 'NEW'],
        [SubscriptionData::class, 'features', Feature::class, 'new-feature'],
    ]);
});

it('fails on unknown enum values when the handler throws', function () {
    Billingo::handleUnknownEnumValuesUsing(fn (): never => throw new UnexpectedValueException('Unknown enum value.'));

    DocumentData::from(['type' => 'new-type']);
})->throws(UnexpectedValueException::class, 'Unknown enum value.');

it('keeps failing on unknown values of required enum properties', function () {
    CustomItemData::from(['name' => 'Consulting', 'unit_price' => 100, 'unit_price_type' => 'net', 'quantity' => 1, 'unit' => 'hour', 'vat' => 'new-vat']);
})->throws(CannotCastEnum::class);

it('reads empty enum values from billingo as unspecified', function (string $enum) {
    expect($enum::from(''))->toBe($enum::Unspecified);
})->with([
    Country::class,
    DocumentFormat::class,
    OnlinePayment::class,
    PartnerTaxType::class,
]);

it('treats an enum list that is not a list as missing', function () {
    expect(SubscriptionData::from(['features' => 'inventory'])->features)->toBeNull();
});

it('transforms plain values in enum lists as given', function () {
    expect((new SubscriptionData(features: ['inventory', Feature::Softpos]))->toPayload())
        ->toBe(['features' => ['inventory', 'softpos']]);
});
