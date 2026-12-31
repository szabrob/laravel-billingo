---
name: laravel-billingo-development
description: >
  Integrate the Billingo (billingo.hu) invoicing API v3 into Laravel applications with szabrob/laravel-billingo:
  create and send invoices and receipts, manage partners, products, bank accounts and spendings using laravel-data DTOs,
  test with Billingo::fake(), and upgrade applications from 0.x to 1.x.
license: MIT
metadata:
  author: Szabó Róbert
---

# Laravel Billingo

Use this skill when a Laravel application needs to call the Billingo API v3 through the `szabrob/laravel-billingo` package.

## Primary Goal

- apply the package's `Billingo` facade, resource methods, Data objects and enums in the smallest correct way

## Workflow

### 1. Install and configure

- `composer require szabrob/laravel-billingo` (PHP 8.3+, Laravel 12 or 13)
- set `BILLINGO_API_KEY` in `.env`; optional: `BILLINGO_BASE_URL`, `BILLINGO_TIMEOUT` (30 s), `BILLINGO_RATE_LIMIT_RETRIES` (2), `BILLINGO_RATE_LIMIT_MAX_DELAY` (10 s), `BILLINGO_TRANSIENT_ERROR_RETRIES` (0, off), `BILLINGO_TRANSIENT_ERROR_DELAY` (500 ms)
- publish config only when it must be customized: `php artisan vendor:publish --tag="laravel-billingo-config"` (creates `config/laravel-billingo.php`)
- verify the key: `php artisan billingo:check`; exits non-zero on failure. `--key=...` checks another key but puts it in the shell history

### 2. Get a client

- `Szabrob\LaravelBillingo\Facades\Billingo`, or inject `Szabrob\LaravelBillingo\Billingo`
- resources: `bankAccounts()`, `currencies()`, `documentBlocks()`, `documentExports()`, `documents()`, `inventory()`, `organization()`, `partners()`, `products()`, `spendings()`, `utils()`
- several Billingo accounts: `Billingo::withApiKey($company->billingo_api_key)->documents()->...` returns a new client and leaves the configured one unchanged
- proxy, headers, Guzzle middleware: `Billingo::withRequest(fn (PendingRequest $request) => $request->withOptions([...]))`; for every request, `$this->app->extend(Billingo::class, fn (Billingo $billingo) => $billingo->withRequest(...))` in a service provider
- other settings: `new Billingo(apiKey: ..., timeout: 120)` with named arguments
- in queued jobs, resolve the client in `handle(Billingo $billingo)`: the client and resources throw a `LogicException` when serialized, because they hold the API key

### 3. Build requests with Data objects and enums

- DTOs live in `Szabrob\LaravelBillingo\Data\{BankAccounts,Currencies,DocumentBlocks,DocumentExports,Documents,Inventory,Organization,Partners,Products,Shared,Spendings,Utils}`; enums in `Szabrob\LaravelBillingo\Enums` (e.g. `Currency::HUF`, `Vat::Percent27`, `PaymentMethod::WireTransfer`, `DocumentLanguage::Hu`, `Country::HU`)
- properties are camelCase; dates are `CarbonImmutable`; optional fields default to `null` and are left out of the payload
- `PartnerData`, `ProductData` and `BankAccountData` serve both requests and responses: modify a fetched object and pass it to `update()` (its `id` is not sent)
- spendings are saved with `SaveSpendingData` and returned as `SpendingData`; `spendings()->update()` replaces the whole spending, so pass every field
- invoice items: `ProductItemData(productId: ...)` for a saved product or `CustomItemData` for an ad-hoc line; receipt items: `ReceiptProductItemData` / `ReceiptCustomItemData`
- amounts (prices, totals, quantities, conversion rates) are `float`s as in the Billingo API and are not rounded; do the arithmetic with integers or `bcmath`/`brick/math`, and cast Eloquent `decimal` strings with `(float)`
- enum values unknown to the package become `null` in nullable properties and are left out of enum lists (e.g. `SubscriptionData::$features`); register `Billingo::handleUnknownEnumValuesUsing(fn (string $dataClass, string $property, string $enum, mixed $value) => ...)` to log them, or throw from it to fail. New cases come in minor releases, so give `match` on package enums a `default` arm

### 4. Handle lists, retries and errors

- `list($filter, page: 1, perPage: 25)` returns `Szabrob\LaravelBillingo\Support\PaginatedResponse` (`data`, `total`, `perPage`, `currentPage`, `lastPage`, `hasMorePages()`, countable and iterable); `lazy($filter, perPage: 100)` iterates all pages
- the filter is `?string $query` (partners, products), `?DocumentBlockType $type` (document blocks), `DocumentFilterData` or `SpendingFilterData` (its `categories`, `currencies` and `paymentMethods` are lists of enums); always pass page parameters by name
- HTTP 429 is retried automatically (2 retries, honoring `Retry-After` up to `rate_limit.max_delay` seconds); a `RateLimitException` is thrown after that
- with `transient_errors.retries` above `0`, `GET` requests retry connection errors and 5xx responses; `POST`/`PUT`/`DELETE` are never retried, so make invoice issuing idempotent with stored IDs and `vendorId`
- catch `Szabrob\LaravelBillingo\Exceptions\BillingoException` (`getCode()` is the HTTP status); subclasses: `ValidationException` (`errors()`: field => messages), `RateLimitException` (`retryAfter()`), `DocumentNotReadyException` (PDF not generated yet), `ConnectionFailedException` (network error or timeout; `response` is `null`, the original exception is `getPrevious()`)
- decide by exception class, `getCode()` or `errors()`; the message wording is not part of the backward compatibility promise
- the bank sync endpoints (Billingo preview) are not supported

### 5. Common workflows

- look up `blockId` with `documentBlocks()->lazy(DocumentBlockType::Invoice)` and bank accounts with `bankAccounts()->lazy()`; store the IDs in config
- returning customers: `partners()->guess(new PartnerData(...))` finds the matching partner or creates it
- issue documents from queued jobs; store the returned Billingo partner and document IDs on the app's models so retries do not create duplicates, and pass the app's order identifier as `vendorId` (`documents()->findByVendorId()` looks it up)
- PDFs are generated asynchronously: on `DocumentNotReadyException` release the job and download later
- issued invoices cannot be edited: `cancel($id, new CancelDocumentData(...))` (sztornó) or `createModification($id, CreateModificationDocumentData)` (módosító számla); only drafts can be `delete()`d
- proforma (díjbekérő): create with `DocumentInsertType::Proforma`, then `createFromProforma($id, CreateFromProformaData)` or `archive($id)`; drafts: `DocumentInsertType::Draft`, then `createFromDraft($id, CreateDocumentData)`
- receipts (nyugta): `createReceipt(CreateReceiptData)` with `DocumentType::Receipt`, no partner needed; `posPrint($id, 58|80)`
- `send($id, $emails)` e-mails a document and returns the addresses; `publicUrl($id)` throws a `BillingoException` when Billingo returns no link
- payments: `updatePayments($id, [PaymentData])` replaces the payment history; overdue invoices: `DocumentFilterData(paymentStatus: PaymentStatus::Expired)`
- foreign currency spendings: pass the HUF totals and `conversionRate`, e.g. from `currencies()->conversionRate(Currency::EUR, Currency::HUF, $date)->conversationRate`
- `documentBlocks()->create()` returns nothing (find the new block with `lazy()`); Billingo cannot delete or rename document blocks
- tax numbers: `utils()->checkTaxNumber()` (`result === TaxNumberCheckResult::ValidationOk`, needs a live NAV connection); NAV status: `documents()->onlineSzamlaStatus($id)`
- stock: `inventory()->productQuantity($productId)->availableQuantity` (needs the Billingo inventory subscription); legacy API v2 IDs: `utils()->convertLegacyId($legacyId)->id`
- accounting exports: `documentExports()->create()` returns an ID, `poll($id)->state === DocumentExportState::Success`, then `download($id)`
- logging: listen to Laravel's `ResponseReceived` / `ConnectionFailed` HTTP client events and filter by `config('laravel-billingo.base_url')`

### 6. Upgrade from 0.x to 1.x

Follow the package's `UPGRADE.md`; the changes that need code changes:

- `partners()->list()`, `products()->list()` and `documentBlocks()->list()` take the filter first. Find positional calls with `grep -rnE "(partners|products|documentBlocks)\(\)->list\([^)]" app`: without `strict_types`, `partners()->list(2, 50)` silently searches for "2" instead of failing. Rewrite them with named arguments: `list(page: 2, perPage: 50)`
- `SpendingFilterData(category:, currency:, paymentMethod:)` becomes `SpendingFilterData(categories: [...], currencies: [...], paymentMethods: [...])`
- move the `Billingo` client out of queued job, listener and notification constructors into `handle()`
- replace `catch (CannotCastEnum ...)` for unknown Billingo values with `Billingo::handleUnknownEnumValuesUsing()`
- Data classes and exceptions are `final`: replace subclasses with composition and Mockery mocks with real instances and `Billingo::fake()`

## Rules, References, and Templates

- no additional resource files for this skill
- the package README documents every resource method and the backward compatibility promise; `UPGRADE.md` covers upgrading between versions

## Examples

Create and send an invoice:

```php
use Carbon\CarbonImmutable;
use Szabrob\LaravelBillingo\Data\Documents\CreateDocumentData;
use Szabrob\LaravelBillingo\Data\Documents\CustomItemData;
use Szabrob\LaravelBillingo\Enums\{Currency, DocumentInsertType, DocumentLanguage, PaymentMethod, UnitPriceType, Vat};
use Szabrob\LaravelBillingo\Facades\Billingo;

$invoice = Billingo::documents()->create(new CreateDocumentData(
    partnerId: $partnerId,
    blockId: $blockId,
    type: DocumentInsertType::Invoice,
    fulfillmentDate: CarbonImmutable::today(),
    dueDate: CarbonImmutable::today()->addDays(8),
    paymentMethod: PaymentMethod::WireTransfer,
    language: DocumentLanguage::Hu,
    currency: Currency::HUF,
    items: [new CustomItemData(name: 'Consulting', unitPrice: 10000, unitPriceType: UnitPriceType::Net, quantity: 1, unit: 'hour', vat: Vat::Percent27)],
));

Billingo::documents()->send($invoice->id);
```

Issue from a queued job, resolving the client in `handle()`:

```php
use Szabrob\LaravelBillingo\Billingo;
use Szabrob\LaravelBillingo\Exceptions\RateLimitException;

public function __construct(private Order $order) {}

public function handle(Billingo $billingo): void
{
    try {
        $document = $billingo->withApiKey($this->order->company->billingo_api_key)->documents()->create(/* ... */);
        $this->order->update(['billingo_document_id' => $document->id]);
    } catch (RateLimitException $e) {
        $this->release($e->retryAfter() ?? 60);
    }
}
```

Test application code without hitting Billingo:

```php
use Illuminate\Http\Client\Request;
use Szabrob\LaravelBillingo\Data\Documents\DocumentData;
use Szabrob\LaravelBillingo\Facades\Billingo;

Billingo::fake([
    'POST documents' => new DocumentData(id: 1001, invoiceNumber: 'INV-1'), // keys: "[METHOD ]path", `*` wildcard, first match wins
    'documents/*/download' => '%PDF-fake',                                  // also arrays, null, Http::response(), Http::sequence(), closures
]);
Billingo::stub(['documents/*/public-url' => ['public_url' => 'https://example.com/doc']]); // later stubs take priority

// ... run code ...

Billingo::assertSent('POST documents', fn (Request $request) => $request['partner_id'] === 42);
Billingo::assertSent('POST documents', fn (Request $request) => $request->hasHeader('X-API-KEY', $company->billingo_api_key));
Billingo::assertNotSent('documents/*/cancel');
Billingo::assertSentCount(1); // also assertNothingSent(), recorded()
```

The fake also covers clients created with `withApiKey()`, `withRequest()` or the constructor with the configured base URL, before or after faking. Unmatched Billingo requests get an empty `200` response; no API key is needed; query strings are ignored when matching.

## Anti-patterns

- do not call the Billingo API with raw `Http::` requests when a resource method exists, and do not fake it with raw `Http::fake()` URL patterns; use `Billingo::fake()`
- do not pass snake_case arrays to resource methods; construct the Data objects instead
- do not pass page numbers to `list()` positionally; use `page:` and `perPage:`
- do not read `env('BILLINGO_API_KEY')` in application code; use config or `withApiKey()`
- do not store the `Billingo` client or a resource in a queued job property, a dispatched closure or the cache; resolve the client in `handle()`
- never log the `X-API-KEY` header (the package hides it from Telescope automatically), and do not deep-dump `ConnectionFailedException::getPrevious()`, which holds the sent request headers
- do not call `retry()` in a `withRequest()` callback; configure `rate_limit` and `transient_errors` instead
- do not retry `POST`/`PUT`/`DELETE` calls yourself without checking `findByVendorId()` or stored IDs first; a timed-out request may have created the document
- do not instantiate `Connector`, resources, `PaginatedResponse` or `BillingoFake` directly, and do not rely on `@internal` classes or methods
- do not extend the package's Data, resource or exception classes (they are `final`), and do not compare exception messages
