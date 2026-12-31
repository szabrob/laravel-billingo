<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo\Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Szabrob\LaravelBillingo\Data\BankAccounts\BankAccountData;
use Szabrob\LaravelBillingo\Data\BillingoData;
use Szabrob\LaravelBillingo\Data\Currencies\ConversionRateData;
use Szabrob\LaravelBillingo\Data\DocumentBlocks\DocumentBlockData;
use Szabrob\LaravelBillingo\Data\DocumentExports\DocumentExportStatusData;
use Szabrob\LaravelBillingo\Data\Documents\DocumentData;
use Szabrob\LaravelBillingo\Data\Documents\DocumentRemindersData;
use Szabrob\LaravelBillingo\Data\Documents\OnlineSzamlaStatusData;
use Szabrob\LaravelBillingo\Data\Documents\PaymentData;
use Szabrob\LaravelBillingo\Data\Documents\PublicUrlData;
use Szabrob\LaravelBillingo\Data\Documents\SendDocumentData;
use Szabrob\LaravelBillingo\Data\Inventory\ProductQuantityData;
use Szabrob\LaravelBillingo\Data\Organization\OrganizationData;
use Szabrob\LaravelBillingo\Data\Partners\PartnerData;
use Szabrob\LaravelBillingo\Data\Products\ProductData;
use Szabrob\LaravelBillingo\Data\Spendings\SpendingData;
use Szabrob\LaravelBillingo\Data\Utils\IdConversionData;
use Szabrob\LaravelBillingo\Data\Utils\ServerTimeData;
use Szabrob\LaravelBillingo\Data\Utils\TaxNumberCheckData;

/**
 * Records anonymized Billingo API responses in the integration tests (BILLINGO_RECORD_FIXTURES=true)
 * and checks in the regular test suite that the response Data classes model every recorded field.
 */
final class ResponseFixtures
{
    /**
     * The recorded endpoints: [method, path pattern, fixture name, Data class, shape].
     * The shape tells where the sample object is: the whole body ("object"), the first item
     * of a paginated "data" list ("page") or the first item of a plain list ("list").
     *
     * @var list<array{string, string, string, class-string<BillingoData>, 'object'|'page'|'list'}>
     */
    private const ENDPOINTS = [
        ['GET', 'organization', 'organization', OrganizationData::class, 'object'],
        ['GET', 'utils/time', 'server-time', ServerTimeData::class, 'object'],
        ['GET', 'currencies', 'conversion-rate', ConversionRateData::class, 'object'],
        ['GET', 'utils/check-tax-number/*', 'tax-number-check', TaxNumberCheckData::class, 'object'],
        ['GET', 'utils/convert-legacy-id/*', 'legacy-id-conversion', IdConversionData::class, 'object'],
        ['GET', 'inventory/product/*/quantity', 'product-quantity', ProductQuantityData::class, 'object'],
        ['GET', 'document-blocks', 'document-block-list', DocumentBlockData::class, 'page'],
        ['GET', 'bank-accounts', 'bank-account-list', BankAccountData::class, 'page'],
        ['GET', 'bank-accounts/*', 'bank-account', BankAccountData::class, 'object'],
        ['GET', 'partners', 'partner-list', PartnerData::class, 'page'],
        ['GET', 'partners/*', 'partner', PartnerData::class, 'object'],
        ['POST', 'partners', 'partner-created', PartnerData::class, 'object'],
        ['PUT', 'partners/*', 'partner-updated', PartnerData::class, 'object'],
        ['GET', 'products', 'product-list', ProductData::class, 'page'],
        ['GET', 'products/*', 'product', ProductData::class, 'object'],
        ['POST', 'products', 'product-created', ProductData::class, 'object'],
        ['PUT', 'products/*', 'product-updated', ProductData::class, 'object'],
        ['GET', 'spendings', 'spending-list', SpendingData::class, 'page'],
        ['GET', 'spendings/*', 'spending', SpendingData::class, 'object'],
        ['POST', 'spendings', 'spending-created', SpendingData::class, 'object'],
        ['PUT', 'spendings/*', 'spending-updated', SpendingData::class, 'object'],
        ['GET', 'documents', 'document-list', DocumentData::class, 'page'],
        ['GET', 'documents/*/online-szamla', 'online-szamla-status', OnlineSzamlaStatusData::class, 'object'],
        ['GET', 'documents/*/reminders', 'document-reminders', DocumentRemindersData::class, 'object'],
        ['GET', 'documents/*/payments', 'payment-list', PaymentData::class, 'list'],
        ['PUT', 'documents/*/payments', 'payment-list-updated', PaymentData::class, 'list'],
        ['GET', 'documents/*/public-url', 'public-url', PublicUrlData::class, 'object'],
        ['POST', 'documents/*/send', 'document-sent', SendDocumentData::class, 'object'],
        ['GET', 'documents/vendor/*', 'document-by-vendor-id', DocumentData::class, 'object'],
        ['GET', 'documents/*', 'document', DocumentData::class, 'object'],
        ['POST', 'documents', 'document-created', DocumentData::class, 'object'],
        ['POST', 'documents/receipt', 'receipt-created', DocumentData::class, 'object'],
        ['POST', 'documents/*/cancel', 'document-cancelled', DocumentData::class, 'object'],
        ['POST', 'documents/*/copy', 'document-copied', DocumentData::class, 'object'],
        ['POST', 'documents/*/create-from-proforma', 'document-from-proforma', DocumentData::class, 'object'],
        ['POST', 'documents/*/create-modification-document', 'modification-document', DocumentData::class, 'object'],
        ['GET', 'document-export/*/poll', 'document-export-status', DocumentExportStatusData::class, 'object'],
    ];

    /**
     * String fields that may hold personal or account data, replaced when recording.
     */
    private const ANONYMIZED = [
        'name', 'partner_name', 'taxpayer_name', 'taxpayer_short_name', 'sender_name',
        'email', 'emails', 'sender_email', 'bcc_email', 'recipients', 'cancellation_recipients',
        'phone', 'taxcode', 'tax_code', 'tax_number', 'group_member_tax_number', 'eu_tax_number',
        'iban', 'swift', 'account_number', 'account_number_iban',
        'address', 'post_code', 'city', 'street', 'street_name',
        'comment', 'internal_comment', 'additional_comment', 'public_url',
        'invoice_number', 'vendor_id',
    ];

    public static function directory(): string
    {
        return dirname(__DIR__).'/Fixtures/responses';
    }

    /**
     * Save an anonymized sample of a successful Billingo JSON response, if the endpoint is recorded.
     */
    public static function record(Request $request, Response $response, string $baseUrl, ?string $directory = null): void
    {
        $url = Str::before($request->url(), '?');
        $baseUrl = rtrim($baseUrl, '/').'/';
        $json = $response->json();

        if (! $response->successful() || ! str_starts_with($url, $baseUrl) || ! is_array($json)) {
            return;
        }

        $path = trim(substr($url, strlen($baseUrl)), '/');

        foreach (self::ENDPOINTS as [$method, $pattern, $name, , $shape]) {
            if ($method !== $request->method() || ! Str::is($pattern, $path) || Str::is($pattern.'/*', $path)) {
                continue;
            }

            $sample = match ($shape) {
                'object' => $json,
                'page' => is_array($json['data'] ?? null) ? ($json['data'][0] ?? null) : null,
                'list' => $json[0] ?? null,
            };

            if (is_array($sample)) {
                file_put_contents(
                    ($directory ?? self::directory())."/{$name}.json",
                    json_encode(self::anonymize($sample), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n",
                );
            }

            return;
        }
    }

    /**
     * The recorded fixtures, keyed by name.
     *
     * @return array<string, array{class-string<BillingoData>, array<array-key, mixed>}>
     */
    public static function recorded(?string $directory = null): array
    {
        $classes = [];

        foreach (self::ENDPOINTS as [, , $name, $class]) {
            $classes[$name] = $class;
        }

        $fixtures = [];

        foreach (glob(($directory ?? self::directory()).'/*.json') ?: [] as $file) {
            $name = basename($file, '.json');
            $payload = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

            if (isset($classes[$name]) && is_array($payload)) {
                $fixtures[$name] = [$classes[$name], $payload];
            }
        }

        ksort($fixtures);

        return $fixtures;
    }

    /**
     * The keys of the raw response that are missing from the transformed Data object, as dotted paths.
     *
     * @param  array<array-key, mixed>  $raw
     * @param  array<array-key, mixed>  $mapped
     * @return list<string>
     */
    public static function unmodeledKeys(array $raw, array $mapped, string $prefix = ''): array
    {
        $missing = [];

        foreach ($raw as $key => $value) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

            if (! array_key_exists($key, $mapped)) {
                $missing[] = $path;
            } elseif (is_array($value) && is_array($mapped[$key])) {
                $missing = [...$missing, ...self::unmodeledKeys($value, $mapped[$key], $path)];
            }
        }

        return $missing;
    }

    /**
     * Replace personal data and values that change on every run, keeping the structure, types and enum values.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private static function anonymize(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, self::ANONYMIZED, true)) {
                $data[$key] = self::placeholder($key, $value);
            } elseif (is_array($value)) {
                $data[$key] = self::anonymize($value);
            } elseif (is_int($value) && is_string($key) && ($key === 'id' || str_ends_with($key, '_id'))) {
                $data[$key] = 1000;
            } elseif (is_string($value)) {
                $data[$key] = self::fixedDate($value);
            }
        }

        return $data;
    }

    private static function placeholder(string $key, mixed $value): mixed
    {
        return match (true) {
            // An object (e.g. a partner's address) keeps its other fields, such as the country code enum.
            is_array($value) && ! array_is_list($value) => self::anonymize($value),
            is_array($value) => array_map(fn (mixed $item): mixed => is_array($item) ? self::anonymize($item) : self::placeholder($key, $item), $value),
            ! is_string($value) || $value === '' => $value,
            str_contains($key, 'email') || $key === 'recipients' || $key === 'cancellation_recipients' => 'anonymized@example.com',
            $key === 'public_url' => 'https://example.com/anonymized',
            default => 'anonymized',
        };
    }

    /**
     * Dates and times change on every run; replace them with fixed ones in the same format.
     */
    private static function fixedDate(string $value): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?/', $value) !== 1) {
            return $value;
        }

        return (string) preg_replace(['/\d{4}-\d{2}-\d{2}/', '/\d{2}:\d{2}:\d{2}/', '/(?<=[ T])\d{2}:\d{2}(?!:)/'], ['2026-01-01', '12:00:00', '12:00'], $value);
    }
}
