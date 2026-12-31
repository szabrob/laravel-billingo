<div align="center">
    <h1>Laravel Billingo</h1>
</div>

<p align="center">
    <a href="https://packagist.org/packages/szabrob/laravel-billingo"><img src="https://img.shields.io/packagist/v/szabrob/laravel-billingo.svg?style=flat-square" alt="Packagist"></a>
    <a href="https://packagist.org/packages/szabrob/laravel-billingo"><img src="https://img.shields.io/packagist/php-v/szabrob/laravel-billingo.svg?style=flat-square" alt="PHP from Packagist"></a>
    <a href="https://packagist.org/packages/szabrob/laravel-billingo"><img src="https://badge.laravel.cloud/badge/szabrob/laravel-billingo?style=flat" alt="Laravel versions"></a>
    <a href="https://github.com/szabrob/laravel-billingo/actions"><img alt="GitHub Workflow Status (main)" src="https://img.shields.io/github/actions/workflow/status/szabrob/laravel-billingo/tests.yml?branch=main&label=Tests&style=flat-square"></a>
    <a href="https://packagist.org/packages/szabrob/laravel-billingo"><img src="https://img.shields.io/packagist/dt/szabrob/laravel-billingo.svg?style=flat-square" alt="Total Downloads"></a>
</p>

Laravel integration for the Billingo API - create, send and manage invoices, partners and products.

## Requirements

- PHP 8.3+
- Laravel 12 or 13

## Installation

You can install the package via Composer:

```bash
composer require szabrob/laravel-billingo
```

Add your [Billingo API v3 key](https://app.billingo.hu/api-key) to your `.env` file:

```dotenv
BILLINGO_API_KEY=your-api-key
```

Optionally, publish the configuration file:

```bash
php artisan vendor:publish --tag="laravel-billingo-config"
```

| Key | Env variable | Default |
| --- | --- | --- |
| `api_key` | `BILLINGO_API_KEY` | `null` |
| `base_url` | `BILLINGO_BASE_URL` | `https://api.billingo.hu/v3` |
| `timeout` | `BILLINGO_TIMEOUT` | `30` (seconds) |
| `rate_limit.retries` | `BILLINGO_RATE_LIMIT_RETRIES` | `2` |
| `rate_limit.max_delay` | `BILLINGO_RATE_LIMIT_MAX_DELAY` | `10` (seconds) |
| `transient_errors.retries` | `BILLINGO_TRANSIENT_ERROR_RETRIES` | `0` (disabled) |
| `transient_errors.delay` | `BILLINGO_TRANSIENT_ERROR_DELAY` | `500` (milliseconds) |

### Checking the connection

Verify that the API key works and see the account details:

```bash
php artisan billingo:check

# Check another API key without changing the configuration
php artisan billingo:check --key=another-api-key
```

The command prints the organization's tax code, subscription expiry, enabled features and NAV connection status, and exits with a non-zero code when the request fails.

## Usage

The Billingo API v3 resources (except the bank sync preview, see below) are available through the `Billingo` facade (or by injecting `Szabrob\LaravelBillingo\Billingo`). Requests and responses use [`spatie/laravel-data`](https://spatie.be/docs/laravel-data) objects with camelCase properties, PHP enums and `CarbonImmutable` dates.

### Creating an invoice

```php
use Carbon\CarbonImmutable;
use Szabrob\LaravelBillingo\Data\Documents\CreateDocumentData;
use Szabrob\LaravelBillingo\Data\Documents\CustomItemData;
use Szabrob\LaravelBillingo\Data\Documents\ProductItemData;
use Szabrob\LaravelBillingo\Enums\Currency;
use Szabrob\LaravelBillingo\Enums\DocumentInsertType;
use Szabrob\LaravelBillingo\Enums\DocumentLanguage;
use Szabrob\LaravelBillingo\Enums\PaymentMethod;
use Szabrob\LaravelBillingo\Enums\UnitPriceType;
use Szabrob\LaravelBillingo\Enums\Vat;
use Szabrob\LaravelBillingo\Facades\Billingo;

$invoice = Billingo::documents()->create(new CreateDocumentData(
    partnerId: 42,
    blockId: 7,
    type: DocumentInsertType::Invoice,
    fulfillmentDate: CarbonImmutable::today(),
    dueDate: CarbonImmutable::today()->addDays(8),
    paymentMethod: PaymentMethod::WireTransfer,
    language: DocumentLanguage::Hu,
    currency: Currency::HUF,
    electronic: true,
    items: [
        // A product saved in Billingo
        new ProductItemData(productId: 9, quantity: 2),
        // An ad-hoc line item
        new CustomItemData(
            name: 'Consulting',
            unitPrice: 10000,
            unitPriceType: UnitPriceType::Net,
            quantity: 1,
            unit: 'hour',
            vat: Vat::Percent27,
        ),
    ],
));

$invoice->id;            // 1001
$invoice->invoiceNumber; // "INV-2026-1"
$invoice->grossTotal;    // 12700.0

Billingo::documents()->send($invoice->id);              // to the partner's e-mail addresses
$pdf = Billingo::documents()->download($invoice->id);   // raw PDF contents
```

Optional fields default to `null` and are left out of the request payload. See [Common workflows](#common-workflows) for queued invoicing, cancellations, receipts, payments and more.

### Partners and products

```php
use Szabrob\LaravelBillingo\Data\Partners\PartnerData;
use Szabrob\LaravelBillingo\Data\Shared\AddressData;
use Szabrob\LaravelBillingo\Enums\Country;
use Szabrob\LaravelBillingo\Enums\PartnerTaxType;

$partner = Billingo::partners()->create(new PartnerData(
    name: 'Example Ltd.',
    address: new AddressData(countryCode: Country::HU, postCode: '1111', city: 'Budapest', address: 'Fő utca 1.'),
    emails: ['billing@example.com'],
    taxcode: '12345678-2-42',
    taxType: PartnerTaxType::HasTaxNumber,
));

$partner = Billingo::partners()->get($partner->id);
$partner->emails = ['invoices@example.com'];
Billingo::partners()->update($partner->id, $partner);

Billingo::partners()->delete($partner->id);
```

`guess()` returns the partner matching the given details, and creates it when Billingo finds none, e.g. to avoid duplicate partners for returning webshop customers:

```php
$partner = Billingo::partners()->guess(new PartnerData(
    name: $order->billing_name,
    address: new AddressData(countryCode: Country::HU, postCode: $order->post_code, city: $order->city, address: $order->street),
    emails: [$order->email],
    taxType: PartnerTaxType::NoTaxNumber,
));
```

Products work the same way. A product saved in Billingo can be put on a document by its ID instead of repeating its name, price and VAT, see [Creating an invoice](#creating-an-invoice):

```php
use Szabrob\LaravelBillingo\Data\Products\ProductData;
use Szabrob\LaravelBillingo\Enums\Currency;
use Szabrob\LaravelBillingo\Enums\Vat;

$product = Billingo::products()->create(new ProductData(
    name: 'Consulting',
    currency: Currency::HUF,
    vat: Vat::Percent27,
    unit: 'hour',
    netUnitPrice: 20000,
    sku: 'CONSULT-1H',
));

$product = Billingo::products()->get($product->id);
$product->netUnitPrice = 25000;
Billingo::products()->update($product->id, $product);

$skus = Billingo::products()->lazy(query: 'Consulting')->pluck('sku');

Billingo::products()->delete($product->id);
```

Partners, products and bank accounts use the same Data class for requests and responses, as in the Billingo API spec, so a fetched object can be modified and passed to `update()`. Fields that Billingo only returns, such as `id`, are left out of the request payload. Spendings have a separate `SaveSpendingData` class, because the spec has a separate schema for saving them.

### Spendings

Spendings are the incoming invoices and other costs of your business. They are saved with `SaveSpendingData` and returned as `SpendingData`. `update()` replaces the whole spending, so pass every field again:

```php
use Carbon\CarbonImmutable;
use Szabrob\LaravelBillingo\Data\Spendings\SaveSpendingData;
use Szabrob\LaravelBillingo\Enums\Currency;
use Szabrob\LaravelBillingo\Enums\PaymentMethod;
use Szabrob\LaravelBillingo\Enums\SpendingCategory;

$spending = new SaveSpendingData(
    currency: Currency::HUF,
    totalGross: 12700,
    totalGrossHuf: 12700,
    totalVatAmount: 2700,
    totalVatAmountHuf: 2700,
    fulfillmentDate: CarbonImmutable::parse('2026-11-05'),
    category: SpendingCategory::Software,
    paymentMethod: PaymentMethod::WireTransfer,
    invoiceNumber: 'SUP-2026-0042',
    invoiceDate: CarbonImmutable::parse('2026-11-05'),
    dueDate: CarbonImmutable::parse('2026-11-13'),
    partnerId: $supplier->id,
);

$saved = Billingo::spendings()->create($spending);

$spending->paidAt = CarbonImmutable::today();
Billingo::spendings()->update($saved->id, $spending);

Billingo::spendings()->delete($saved->id);
```

For a foreign currency spending, pass the HUF amounts in `totalGrossHuf` and `totalVatAmountHuf`, and the rate in `conversionRate` (default `1.0`), e.g. from `Billingo::currencies()->conversionRate(Currency::EUR, Currency::HUF, $date)`.

Spendings can be filtered by several categories, currencies and payment methods at once:

```php
use Szabrob\LaravelBillingo\Data\Spendings\SpendingFilterData;

Billingo::spendings()->lazy(new SpendingFilterData(
    startDate: CarbonImmutable::parse('first day of last month'),
    categories: [SpendingCategory::Overheads, SpendingCategory::Software],
    currencies: [Currency::HUF, Currency::EUR],
));
```

### Bank accounts and document blocks

Bank accounts are shown on wire transfer invoices. Document blocks (invoice pads) number the documents; most accounts only need the default one, see [Finding the document block and bank account IDs](#finding-the-document-block-and-bank-account-ids):

```php
use Szabrob\LaravelBillingo\Data\BankAccounts\BankAccountData;
use Szabrob\LaravelBillingo\Data\DocumentBlocks\CreateDocumentBlockData;
use Szabrob\LaravelBillingo\Enums\Currency;
use Szabrob\LaravelBillingo\Enums\DocumentBlockType;

$account = Billingo::bankAccounts()->create(new BankAccountData(
    name: 'OTP EUR',
    accountNumber: '11773016-11111111-00000000',
    currency: Currency::EUR,
    accountNumberIban: 'HU60117730161111111100000000',
    swift: 'OTPVHUHB',
));

$account->name = 'OTP EUR (main)';
Billingo::bankAccounts()->update($account->id, $account);

Billingo::documentBlocks()->create(new CreateDocumentBlockData(
    name: 'Webshop',
    prefix: 'WEB',
    type: DocumentBlockType::Invoice,
    bankAccountId: $account->id,
));
```

`documentBlocks()->create()` returns nothing, because Billingo does not return the new block; find its ID with `documentBlocks()->lazy()`. Billingo has no endpoint to delete or rename a document block.

### Stock and legacy IDs

With the Billingo inventory subscription, read the available quantity of a product in the default warehouse:

```php
Billingo::inventory()->productQuantity($product->id)->availableQuantity; // e.g. 12.0
```

IDs from the legacy Billingo API v2 can be converted to API v3 IDs, e.g. when migrating stored partner or document IDs:

```php
$id = Billingo::utils()->convertLegacyId($legacyId)->id;
```

### Listing and pagination

List methods return a single page as `Szabrob\LaravelBillingo\Support\PaginatedResponse`. Use `lazy()` to iterate over every page as a `LazyCollection`. Both take the optional filter first (a search query, a document block type or a filter Data object), followed by `page` and `perPage` (`lazy()` only takes `perPage`, default `100`):

```php
use Szabrob\LaravelBillingo\Data\Documents\DocumentFilterData;
use Szabrob\LaravelBillingo\Enums\PaymentStatus;

$page = Billingo::partners()->list(page: 1, perPage: 50, query: 'Example');

$page->data;            // Collection<int, PartnerData>
$page->total;
$page->hasMorePages();

Billingo::documents()
    ->lazy(new DocumentFilterData(paymentStatus: PaymentStatus::Outstanding))
    ->each(fn ($document) => /* ... */);
```

### Available resources

| Resource | Methods |
| --- | --- |
| `bankAccounts()` | `list`, `lazy`, `get`, `create`, `update`, `delete` |
| `currencies()` | `conversionRate` |
| `documentBlocks()` | `list`, `lazy`, `create` |
| `documentExports()` | `create`, `poll`, `download` |
| `documents()` | `list`, `lazy`, `get`, `findByVendorId`, `create`, `createFromDraft`, `createReceipt`, `createReceiptFromDraft`, `createFromProforma`, `createModification`, `cancel`, `copy`, `delete`, `archive`, `send`, `download`, `posPrint`, `publicUrl`, `onlineSzamlaStatus`, `reminders`, `payments`, `updatePayments`, `deletePayments` |
| `inventory()` | `productQuantity` |
| `organization()` | `get` |
| `partners()` | `list`, `lazy`, `get`, `create`, `update`, `delete`, `guess` |
| `products()` | `list`, `lazy`, `get`, `create`, `update`, `delete` |
| `spendings()` | `list`, `lazy`, `get`, `create`, `update`, `delete` |
| `utils()` | `checkTaxNumber`, `convertLegacyId`, `serverTime` |

The bank sync endpoints (`/bank-sync/accounts`, `/bank-sync/transactions`) are not supported yet: Billingo marks them as a preview that is available on request and whose contract may change.

### Using another API key

To work with multiple Billingo accounts, switch the key at runtime. The configured default client is not modified:

```php
Billingo::withApiKey($company->billingo_api_key)->documents()->list();
```

To use other settings as well (e.g. a longer timeout for exports), create a client yourself:

```php
use Szabrob\LaravelBillingo\Billingo as BillingoClient;

$client = new BillingoClient(
    apiKey: $company->billingo_api_key,
    baseUrl: 'https://api.billingo.hu/v3',
    timeout: 120,
    retries: 2,       // retries of rate limited (HTTP 429) requests
    maxRetryDelay: 10, // the longest Retry-After delay in seconds that is still retried
);

$client->documentExports()->download($exportId);
```

`Billingo::fake()` answers the requests of such clients too, as long as they use the configured `base_url`.

### Customizing the HTTP requests

Use `withRequest()` to customize the Laravel HTTP client request of every Billingo call, e.g. to use a proxy, add headers or Guzzle middleware. Like `withApiKey()`, it returns a new client and leaves the configured one unchanged:

```php
use Illuminate\Http\Client\PendingRequest;

Billingo::withRequest(fn (PendingRequest $request) => $request->withOptions(['proxy' => 'http://proxy.internal:8080']))
    ->documents()
    ->list();
```

To customize every request of the configured client, extend its container binding, for example in the `register()` method of your `AppServiceProvider`. The callbacks are kept by `withApiKey()` and `Billingo::fake()`:

```php
use Illuminate\Http\Client\PendingRequest;
use Szabrob\LaravelBillingo\Billingo;

$this->app->extend(Billingo::class, fn (Billingo $billingo) => $billingo->withRequest(
    fn (PendingRequest $request) => $request->withUserAgent(config('app.name')),
));
```

- The callback runs after the package configured the request (base URL, API key, timeout and retries), so it can change the timeout too. Calling `retry()` replaces the package's [rate limit](#rate-limiting) and [transient error](#retrying-transient-errors) retries, so avoid it.
- Return nothing, or the request when a method returns a new instance. Callbacks of several `withRequest()` calls run in the order they were added.
- To change the HTTP requests of your whole application, Laravel's `Http::globalOptions()` and `Http::globalRequestMiddleware()` apply to Billingo requests as well.

### Error handling

Failed requests, including network errors, throw a `Szabrob\LaravelBillingo\Exceptions\BillingoException` (the HTTP response is available as `$exception->response`). More specific subclasses are thrown for some cases:

| Exception | When |
| --- | --- |
| `ValidationException` | HTTP 422; `errors()` returns the messages keyed by field |
| `RateLimitException` | HTTP 429; `retryAfter()` returns the seconds to wait |
| `DocumentNotReadyException` | The document PDF is not generated yet (HTTP 202 on download) |
| `ConnectionFailedException` | Billingo could not be reached (DNS failure, connection refused, timeout); `$exception->response` is `null` and the original `ConnectionException` is available via `getPrevious()` |

```php
use Szabrob\LaravelBillingo\Exceptions\RateLimitException;
use Szabrob\LaravelBillingo\Exceptions\ValidationException;

try {
    Billingo::partners()->create($partner);
} catch (ValidationException $exception) {
    $exception->errors(); // ['name' => ['The name field is required.']]
} catch (RateLimitException $exception) {
    $this->release($exception->retryAfter() ?? 60);
}
```

### Amounts

Prices, totals, VAT amounts, quantities and conversion rates are `float`s, because the Billingo API sends and expects them as JSON numbers. They are sent as given and read as received, the package does not round them.

- Do arithmetic on amounts, such as summing order lines or splitting a total, with integers (e.g. fillér) or a decimal library such as `bcmath` or `brick/math` in your application, and pass the final values to the Data objects.
- Eloquent's `decimal` casts return strings; convert them with `(float) $line->gross_unit_price` before passing them to a Data object, otherwise PHP throws a `TypeError` in files with `declare(strict_types=1)`.
- Integer values are accepted wherever a `float` is expected, e.g. `unitPrice: 10000`.

### Unknown enum values

Billingo may introduce new values (a new currency, payment method or subscription feature) before the package knows them. So that reading a response does not fail, unknown values of enum properties become `null`, and unknown items of enum lists (such as `SubscriptionData::$features`) are left out. Required enum properties of request objects (e.g. `CustomItemData::$vat`) still throw.

Register a callback, for example in a service provider, to find out when this happens and update the package:

```php
use Illuminate\Support\Facades\Log;
use Szabrob\LaravelBillingo\Billingo;

Billingo::handleUnknownEnumValuesUsing(function (string $dataClass, string $property, string $enum, mixed $value) {
    Log::warning("Unknown Billingo value for {$dataClass}::\${$property}", ['enum' => $enum, 'value' => $value]);
});
```

Throw an exception from the callback to fail on unknown values instead, e.g. in your tests. Pass `null` to remove the callback.

### Rate limiting

When Billingo responds with `429 Too Many Requests`, the request is retried automatically (twice by default) after waiting the number of seconds sent in the `Retry-After` header. If Billingo asks to wait longer than `rate_limit.max_delay` seconds, the request is not retried, so web requests are not blocked for long; a `RateLimitException` is thrown instead. Set `BILLINGO_RATE_LIMIT_RETRIES=0` to disable retries.

### Retrying transient errors

`GET` requests that fail with a connection error (DNS failure, refused connection, timeout) or a server error (HTTP 5xx) can be retried, because reading is safe to repeat. This is disabled by default; enable it with:

```dotenv
BILLINGO_TRANSIENT_ERROR_RETRIES=2
BILLINGO_TRANSIENT_ERROR_DELAY=500
```

The first retry waits `delay` milliseconds and every further one twice as long (500 ms, 1 s, …). When Billingo sends a `Retry-After` header, it is honored up to `rate_limit.max_delay` seconds, like for rate limits. Rate limit and transient error retries are counted separately.

- Requests that create or change data (`POST`, `PUT`, `DELETE`, e.g. issuing an invoice) are never retried, because a request that failed with a timeout may still have been processed by Billingo, and repeating it could create a second invoice. Handle these with your queue's retries and the `vendorId` / stored ID approach shown in [Invoicing a webshop order from a queued job](#invoicing-a-webshop-order-from-a-queued-job).
- A timeout is retried too, and every retry can wait up to `timeout` seconds again: with the defaults, 2 retries can make a slow request take over 90 seconds. Keep the retries low, or lower `timeout`, in web requests.
- Client errors (HTTP 4xx other than 429) are never retried.

### Logging and monitoring

Billingo requests are sent with Laravel's HTTP client, so its `RequestSending`, `ResponseReceived` and `ConnectionFailed` events are dispatched for every attempt, including the [retries](#rate-limiting). Tell Billingo requests apart by the configured base URL, for example to log them on a separate channel:

```php
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

Event::listen(function (ResponseReceived $event) {
    if (! str_starts_with($event->request->url(), config('laravel-billingo.base_url'))) {
        return;
    }

    Log::channel('billingo')->info('Billingo request', [
        'method' => $event->request->method(),
        'url' => $event->request->url(),
        'status' => $event->response->status(),
        'seconds' => $event->response->handlerStats()['total_time'] ?? null,
    ]);
});
```

- Do not log the request headers: the `X-API-KEY` header holds your API key. Request and response bodies hold your partners' names, addresses, e-mail addresses and tax numbers, so log them only where that is allowed.
- [Telescope](https://laravel.com/docs/telescope) records Billingo requests in its HTTP Client tab. It only hides the `authorization` header by default, so the package adds the `x-api-key` header to `Telescope::hideRequestHeaders()` when Telescope is installed (this hides the header of your application's incoming requests too).
- [Pulse](https://laravel.com/docs/pulse) lists slow Billingo requests on its slow outgoing requests card. Group them by endpoint with the `groups` option of the `SlowOutgoingRequests` recorder, e.g. `'#^https://api\.billingo\.hu/v3/(.*?)/\d+#' => 'billingo: \1/*'`.
- Failed requests throw a [`BillingoException`](#error-handling), which Laravel reports like any other exception. Its message describes the error (a `ValidationException` lists the failed fields), and the response is available on `$exception->response`.

### Keeping the API key secret

- The API key is masked in `dump()`, `dd()`, `var_dump()` and `print_r()` output of the client and the resources, and is marked `#[\SensitiveParameter]`, so it is left out of stack traces.
- The client and the resources cannot be serialized, because the serialized value would hold the API key: storing them in a property of a queued job or in the cache throws a `LogicException`. Resolve the client where you use it, e.g. call `Billingo::...` or inject `Billingo` in the `handle()` method of the job.
- `$exception->response` of a `BillingoException` does not hold the sent request, so dumping it does not show the API key (`effectiveUri()` and `handlerStats()` are empty). The previous exceptions of a `ConnectionFailedException` are Laravel's and Guzzle's originals, and dumping them in depth, e.g. with `dd($exception)`, shows the sent request headers, as for every Laravel HTTP request.
- `php artisan billingo:check --key=...` puts the key in your shell history; prefer checking the configured key.

### Testing

Call `Billingo::fake()` in your tests to answer Billingo API requests with fake responses and assert what was sent. Responses are keyed by the endpoint relative to the base URL, optionally prefixed with the HTTP method; `*` is a wildcard and the first matching key wins:

```php
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Szabrob\LaravelBillingo\Data\Documents\DocumentData;
use Szabrob\LaravelBillingo\Facades\Billingo;

Billingo::fake([
    'POST documents' => new DocumentData(id: 1001, invoiceNumber: 'INV-2026-1'),
    'documents/*/download' => '%PDF-1.4 ...',
    'partners/*' => ['id' => 42, 'name' => 'Example Ltd.'],
    'POST partners' => Http::response(['message' => 'The given data was invalid.'], 422),
    'GET documents/*' => Http::sequence()->push(['id' => 1001])->push(['id' => 1002]),
    'products/*' => fn (Request $request) => ['id' => (int) basename($request->url())],
]);

// ... run your application code ...

Billingo::assertSent('POST documents', fn (Request $request) => $request['partner_id'] === 42);
Billingo::assertSent('documents/*/send');
Billingo::assertNotSent('DELETE partners/*');
Billingo::assertSentCount(2);
Billingo::assertNothingSent();
```

- Responses can be Data objects, arrays, strings (raw bodies such as PDFs), `Http::response()`, `Http::sequence()` or closures receiving the request.
- Unmatched Billingo requests get an empty `200` response, so you only need to fake the responses your code reads.
- The query string is ignored when matching, so `'documents'` matches every page of `documents()->list()` and `lazy()`.
- The real resources and Laravel's HTTP client are still used, so payload serialization and error handling behave as in production. No API key is needed, and only requests to the configured `base_url` are faked; `Http::preventStrayRequests()` keeps working for other hosts.
- Calling `Billingo::fake()` again adds responses that take priority over the earlier ones.
- Clients created with `withApiKey()` or `withRequest()` are faked too, also when they were created before `Billingo::fake()` was called, and `stub()` on them adds responses for every client. Tell the requests of several Billingo accounts apart by their API key:

  ```php
  Billingo::assertSent('POST documents', fn (Request $request) => $request->hasHeader('X-API-KEY', $company->billingo_api_key));
  ```

## Common workflows

### Finding the document block and bank account IDs

Every document is issued in a document block (invoice pad), and wire transfer invoices usually reference one of your bank accounts. Look up their IDs once and store them in your configuration:

```php
use Szabrob\LaravelBillingo\Enums\DocumentBlockType;

Billingo::documentBlocks()->lazy(DocumentBlockType::Invoice)
    ->each(fn ($block) => dump($block->id, $block->name));

Billingo::bankAccounts()->lazy()
    ->each(fn ($account) => dump($account->id, $account->name, $account->accountNumber));
```

### Invoicing a webshop order from a queued job

Billingo calls are network calls, so issue documents from a queued job. Store the Billingo IDs on your own models, so a retried job does not create a second partner or invoice, and pass your own order identifier as `vendorId` so the invoice can be looked up with `findByVendorId()` later:

```php
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Szabrob\LaravelBillingo\Data\Documents\CreateDocumentData;
use Szabrob\LaravelBillingo\Data\Documents\CustomItemData;
use Szabrob\LaravelBillingo\Data\Partners\PartnerData;
use Szabrob\LaravelBillingo\Data\Shared\AddressData;
use Szabrob\LaravelBillingo\Enums\Country;
use Szabrob\LaravelBillingo\Enums\Currency;
use Szabrob\LaravelBillingo\Enums\DocumentInsertType;
use Szabrob\LaravelBillingo\Enums\DocumentLanguage;
use Szabrob\LaravelBillingo\Enums\PartnerTaxType;
use Szabrob\LaravelBillingo\Enums\PaymentMethod;
use Szabrob\LaravelBillingo\Enums\UnitPriceType;
use Szabrob\LaravelBillingo\Enums\Vat;
use Szabrob\LaravelBillingo\Exceptions\DocumentNotReadyException;
use Szabrob\LaravelBillingo\Exceptions\RateLimitException;
use Szabrob\LaravelBillingo\Facades\Billingo;

class IssueInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public Order $order) {}

    public function handle(): void
    {
        $customer = $this->order->customer;

        try {
            // 1. Create the partner once and remember its ID
            $customer->billingo_partner_id ??= Billingo::partners()->create(new PartnerData(
                name: $customer->company_name ?? $customer->name,
                address: new AddressData(
                    countryCode: Country::HU,
                    postCode: $customer->post_code,
                    city: $customer->city,
                    address: $customer->street,
                ),
                emails: [$customer->email],
                taxcode: $customer->tax_number,
                taxType: $customer->tax_number ? PartnerTaxType::HasTaxNumber : PartnerTaxType::NoTaxNumber,
            ))->id;
            $customer->save();

            // 2. Issue the invoice once and remember its ID
            if ($this->order->billingo_document_id === null) {
                $invoice = Billingo::documents()->create(new CreateDocumentData(
                    partnerId: $customer->billingo_partner_id,
                    blockId: config('services.billingo.block_id'),
                    type: DocumentInsertType::Invoice,
                    fulfillmentDate: CarbonImmutable::today(),
                    dueDate: CarbonImmutable::today(),
                    paymentMethod: PaymentMethod::Bankcard,
                    language: DocumentLanguage::Hu,
                    currency: Currency::HUF,
                    vendorId: 'order-'.$this->order->id,
                    electronic: true,
                    paid: true,
                    items: $this->order->lines->map(fn ($line) => new CustomItemData(
                        name: $line->name,
                        unitPrice: $line->gross_unit_price,
                        unitPriceType: UnitPriceType::Gross,
                        quantity: $line->quantity,
                        unit: 'db',
                        vat: Vat::Percent27,
                    ))->all(),
                ));

                $this->order->update([
                    'billingo_document_id' => $invoice->id,
                    'invoice_number' => $invoice->invoiceNumber,
                ]);

                // 3. E-mail it to the partner's addresses
                Billingo::documents()->send($invoice->id);
            }

            // 4. Keep a copy of the PDF
            Storage::put(
                "invoices/{$this->order->invoice_number}.pdf",
                Billingo::documents()->download($this->order->billingo_document_id),
            );
        } catch (DocumentNotReadyException) {
            $this->release(10); // the PDF is generated asynchronously, try again shortly
        } catch (RateLimitException $exception) {
            $this->release($exception->retryAfter() ?? 60);
        }
    }
}
```

`ValidationException` and other `BillingoException`s are not caught here, so the job fails and the error is reported. Billingo e-mails a public link to the invoice as well; use `Billingo::documents()->publicUrl($id)` to show the same link in your application.

### Cancelling and correcting invoices

Issued invoices cannot be edited or deleted (only drafts can be deleted). Cancel them with a cancellation invoice (*sztornó*), or issue a modification invoice (*módosító számla*) that refers to the original:

```php
use Szabrob\LaravelBillingo\Data\Documents\CancelDocumentData;
use Szabrob\LaravelBillingo\Data\Documents\CreateModificationDocumentData;

// Cancellation
$cancellation = Billingo::documents()->cancel($invoice->id, new CancelDocumentData(
    cancellationReason: 'The order was cancelled.',
    cancellationRecipients: 'billing@example.com',
));

// Modification: the items describe the correction, e.g. a negative quantity for a returned item
$modification = Billingo::documents()->createModification($invoice->id, new CreateModificationDocumentData(
    comment: 'One item was returned.',
    items: [
        new CustomItemData(name: 'Consulting', unitPrice: 10000, unitPriceType: UnitPriceType::Net, quantity: -1, unit: 'hour', vat: Vat::Percent27),
    ],
));
```

### Proforma invoices

Issue a proforma (*díjbekérő*) and turn it into an invoice after the customer paid:

```php
use Szabrob\LaravelBillingo\Data\Documents\CreateFromProformaData;

$proforma = Billingo::documents()->create(new CreateDocumentData(
    type: DocumentInsertType::Proforma,
    // ... the same fields as for an invoice
));

$invoice = Billingo::documents()->createFromProforma($proforma->id, new CreateFromProformaData(
    fulfillmentDate: CarbonImmutable::today(),
));
```

Use `DocumentInsertType::Draft` to save a draft in Billingo and `createFromDraft($draftId, $document)` to issue it later.

### Receipts

Receipts (*nyugta*) need no partner. The name and e-mail addresses of the buyer are optional:

```php
use Szabrob\LaravelBillingo\Data\Documents\CreateReceiptData;
use Szabrob\LaravelBillingo\Data\Documents\ReceiptCustomItemData;
use Szabrob\LaravelBillingo\Enums\DocumentType;
use Szabrob\LaravelBillingo\Enums\ReceiptVat;

$receipt = Billingo::documents()->createReceipt(new CreateReceiptData(
    blockId: config('services.billingo.receipt_block_id'),
    type: DocumentType::Receipt,
    paymentMethod: PaymentMethod::Cash,
    currency: Currency::HUF,
    emails: ['customer@example.com'],
    items: [
        new ReceiptCustomItemData(unitPrice: 1270, vat: ReceiptVat::Percent27, name: 'Coffee', quantity: 2, unit: 'db'),
    ],
));

$print = Billingo::documents()->posPrint($receipt->id, size: 58); // formatted for 58 or 80 mm wide POS printer paper
```

### Recording payments

Mark an invoice as paid, for example from a bank transfer or payment provider webhook. `updatePayments()` replaces the whole payment history of the document:

```php
use Szabrob\LaravelBillingo\Data\Documents\PaymentData;

Billingo::documents()->updatePayments($invoice->id, [
    new PaymentData(date: CarbonImmutable::today(), price: 12700, paymentMethod: PaymentMethod::WireTransfer),
]);

Billingo::documents()->payments($invoice->id);       // Collection<int, PaymentData>
Billingo::documents()->deletePayments($invoice->id); // mark as unpaid again
```

List the overdue invoices, for example to send your own reminders:

```php
use Szabrob\LaravelBillingo\Data\Documents\DocumentFilterData;
use Szabrob\LaravelBillingo\Enums\PaymentStatus;

Billingo::documents()
    ->lazy(new DocumentFilterData(paymentStatus: PaymentStatus::Expired))
    ->each(fn ($invoice) => /* ... */);
```

### Checking a Hungarian tax number

Validate a tax number against the NAV database and prefill the partner's details. This needs a live NAV connection in the Billingo account (it is not available in sandbox accounts):

```php
use Szabrob\LaravelBillingo\Enums\TaxNumberCheckResult;

$check = Billingo::utils()->checkTaxNumber('12345678-2-42');

if ($check->result === TaxNumberCheckResult::ValidationOk) {
    $check->taxpayerName; // "EXAMPLE KORLÁTOLT FELELŐSSÉGŰ TÁRSASÁG"
    $check->addresses;    // list<TaxpayerAddressData>
}
```

### NAV (Online Számla) status

Billingo reports invoices to NAV automatically. Check the result for a document:

```php
$status = Billingo::documents()->onlineSzamlaStatus($invoice->id);

$status->transactionId;
$status->status;
$status->messages; // list<OnlineSzamlaMessageData>
```

### Exporting documents for accounting

Exports are generated asynchronously: create one, poll until it is ready, then download the file:

```php
use Szabrob\LaravelBillingo\Data\DocumentExports\CreateDocumentExportData;
use Szabrob\LaravelBillingo\Enums\DocumentExportQueryType;
use Szabrob\LaravelBillingo\Enums\DocumentExportState;
use Szabrob\LaravelBillingo\Enums\DocumentExportType;

$exportId = Billingo::documentExports()->create(new CreateDocumentExportData(
    queryType: DocumentExportQueryType::FulfillmentDate,
    startDate: CarbonImmutable::parse('first day of last month'),
    endDate: CarbonImmutable::parse('last day of last month'),
    exportType: DocumentExportType::SimpleExcel,
));

// Later, e.g. from a delayed job:
if (Billingo::documentExports()->poll($exportId)->state === DocumentExportState::Success) {
    Storage::put('exports/last-month.xlsx', Billingo::documentExports()->download($exportId));
}
```

## Backward compatibility

Releases follow [Semantic Versioning](https://semver.org/): within a major version, e.g. `1.x`, minor and patch releases do not break code that uses the public API, so `"szabrob/laravel-billingo": "^1.0"` is safe to update. Breaking changes only come in a new major version, with an entry in [UPGRADE](UPGRADE.md).

### Public API

The promise covers:

- the `Billingo` facade and the `Szabrob\LaravelBillingo\Billingo` client: its constructor (use named arguments), `withApiKey()`, `withRequest()`, `handleUnknownEnumValuesUsing()` and the resource methods (`documents()`, `partners()`, …)
- the public methods of the resources, the `PaginatedResponse` properties and methods, and the `Billingo::fake()` testing API
- the Data classes in `Szabrob\LaravelBillingo\Data` (constructor parameters, properties and `toPayload()`), the enums in `Szabrob\LaravelBillingo\Enums`, and the exception classes in `Szabrob\LaravelBillingo\Exceptions` with their codes and public methods
- the configuration keys and their default values, the `laravel-billingo` and `laravel-billingo-config` publish tags, and the `billingo:check` command and its options

Not covered:

- anything marked `@internal`, such as `Connector`, the casts, the resource and `PaginatedResponse` constructors and the exception factory methods
- extending the classes: Data classes, resources and exception subclasses are `final`, and subclasses of `Billingo` may break in minor releases
- the order of optional parameters: use named arguments for everything after the first parameter
- the wording of exception messages and of the `billingo:check` output: check the exception class, `getCode()` or `errors()` instead

### Changes of the Billingo API

The Data classes and enums follow the [Billingo API](https://app.swaggerhub.com/apis/Billingo/Billingo/):

- **Additions** come in minor releases: new enum cases, new optional Data properties and new resource methods. Code that matches enums exhaustively, e.g. with `match` without a `default` arm, must handle new cases. Until the package knows a new value, nullable enum properties are `null`, see [Unknown enum values](#unknown-enum-values).
- **Removals and renames** by Billingo are marked `@deprecated` in a minor release and removed in the next major release. Until then, a removed field stays `null` and a removed endpoint throws the `BillingoException` that Billingo returns.
- **Fixes** that make a Data class match what the Billingo API really sends or accepts, e.g. a property that the API returns as a different type, come in minor or patch releases when the old behavior could not work. They are listed under **Breaking** in the [CHANGELOG](CHANGELOG.md).

### Supported versions

| Version | PHP | Laravel | Bug fixes | Security fixes |
| --- | --- | --- | --- | --- |
| 1.x | 8.3+ | 12, 13 | ✅ | ✅ |
| 0.x | 8.3+ | 12, 13 | ❌ | ❌ |

- New Laravel and PHP versions are supported in minor releases, usually soon after their release.
- A Laravel or PHP version may be dropped in a minor release once it no longer receives security fixes from Laravel or PHP, see the [Laravel support policy](https://laravel.com/docs/releases#support-policy) and [PHP supported versions](https://www.php.net/supported-versions.php). Composer keeps installing the last release that supports your versions, so dropping a version never breaks an existing installation.
- Bug and security fixes are released for the latest minor version of the latest major version.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently, and [UPGRADE](UPGRADE.md) for upgrading from an earlier version.

## Contributing

Thank you for considering contributing to Laravel Billingo! Please review our [contributing guide](.github/CONTRIBUTING.md) to get started.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## Credits

- [Szabó Róbert](https://github.com/szabrob)
- [All Contributors](../../contributors)

## License

Laravel Billingo is open-sourced software licensed under the [MIT license](LICENSE.md).
