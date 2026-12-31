# Upgrade Guide

- [Upgrading to 1.0 from 0.3](#upgrading-to-10-from-03)
- [Upgrading to 0.3 from 0.2](#upgrading-to-03-from-02)
- [Upgrading to 0.2 from 0.1](#upgrading-to-02-from-01)

Upgrading from an older version? Follow the sections from your version upwards. The [CHANGELOG](CHANGELOG.md) lists every change, including the ones that need no code change.

## Upgrading to 1.0 from 0.3

Update the version constraint in your `composer.json` and run `composer update szabrob/laravel-billingo`:

```json
"szabrob/laravel-billingo": "^1.0"
```

The requirements are unchanged: PHP 8.3+ and Laravel 12 or 13. A published configuration file keeps working, see [Configuration](#configuration).

The changes are ordered by how likely they affect your application. Each one has a command that finds the affected code; run it in your project root.

### High impact

#### The client cannot be serialized

The `Billingo` client and its resources throw a `LogicException` when they are serialized, because the serialized value held the API key in plain text, e.g. in the `jobs` table or in Redis. This affects queued jobs, listeners and notifications that receive the client in their constructor, and closures dispatched to the queue that capture it.

Resolve the client in the `handle()` method instead:

```php
// Before
class IssueInvoice implements ShouldQueue
{
    public function __construct(private Order $order, private Billingo $billingo) {}

    public function handle(): void
    {
        $this->billingo->documents()->create(/* ... */);
    }
}

// After
class IssueInvoice implements ShouldQueue
{
    public function __construct(private Order $order) {}

    public function handle(Billingo $billingo): void
    {
        $billingo->documents()->create(/* ... */);
    }
}
```

For several Billingo accounts, store the account (e.g. the `Company` model) in the job and call `Billingo::withApiKey($company->billingo_api_key)` in `handle()`.

```bash
grep -rnE "Billingo \\$|withApiKey\(" app --include='*.php'
```

Check every match in a class that implements `ShouldQueue` or in a closure passed to `dispatch()`.

#### The filter is the first parameter of `list()`

`partners()->list()`, `products()->list()` and `documentBlocks()->list()` take the optional filter first, like `documents()->list()`, `spendings()->list()` and every `lazy()` method:

```php
// Before
Billingo::partners()->list(2, 50, 'Example');
Billingo::documentBlocks()->list(1, 25, DocumentBlockType::Invoice);

// After
Billingo::partners()->list('Example', 2, 50);
Billingo::documentBlocks()->list(DocumentBlockType::Invoice);

// Or with named arguments, which work with both versions
Billingo::partners()->list(query: 'Example', page: 2, perPage: 50);
```

Calls that pass no arguments or only named arguments need no change. **Check positional calls carefully:** without `declare(strict_types=1)`, PHP turns the page number into the search query, so `partners()->list(2, 50)` silently searches for "2" on page 50 instead of failing. `documentBlocks()->list(1, 25)` fails with a `TypeError`.

```bash
grep -rnE "(partners|products|documentBlocks)\(\)->list\([^)]" app --include='*.php'
```

### Medium impact

#### Spending filters take lists

`SpendingFilterData` filters by several values, as the Billingo API allows. The `$category`, `$currency` and `$paymentMethod` properties are replaced by `$categories`, `$currencies` and `$paymentMethods`:

```php
// Before
new SpendingFilterData(category: SpendingCategory::Other, currency: Currency::HUF, paymentMethod: PaymentMethod::Cash);

// After
new SpendingFilterData(categories: [SpendingCategory::Other], currencies: [Currency::HUF], paymentMethods: [PaymentMethod::Cash]);
```

```bash
grep -rn "SpendingFilterData" app --include='*.php'
```

#### Unknown enum values no longer throw

When a Billingo response contained an enum value the package did not know, building the response object threw `Spatie\LaravelData\Exceptions\CannotCastEnum`. Now nullable enum properties become `null`, and unknown items of enum lists, such as `SubscriptionData::$features`, are left out. Required enum properties still throw.

If you caught `CannotCastEnum` to notice new Billingo values, register a callback instead, e.g. in the `boot()` method of your `AppServiceProvider`:

```php
use Szabrob\LaravelBillingo\Billingo;

Billingo::handleUnknownEnumValuesUsing(function (string $dataClass, string $property, string $enum, mixed $value): void {
    Log::warning("Unknown Billingo value for {$dataClass}::\${$property}.", ['enum' => $enum, 'value' => $value]);
});
```

Throw from the callback to keep failing on unknown values. Code that compares an enum property with a case, e.g. `$document->paymentMethod === PaymentMethod::Cash`, should expect `null` for values it does not know.

```bash
grep -rn "CannotCastEnum" app tests --include='*.php'
```

### Low impact

#### Package classes are final

The Data classes, `ValidationException`, `RateLimitException`, `DocumentNotReadyException`, `ConnectionFailedException` and `CheckCommand` are `final`.

- Classes that extend them must use composition instead, e.g. map the Data object to your own class.
- Tests cannot mock them with Mockery. Use real instances, which every Data class allows through its constructor, and fake the API with `Billingo::fake()`.

```bash
grep -rnE "extends [A-Za-z]+(Data|Exception)\b|mock\([A-Za-z]+(Data|Exception)::class" app tests --include='*.php'
```

#### Internal classes and methods

The [Backward compatibility](README.md#backward-compatibility) section of the README defines the public API. `Connector`, the casts, the constructors of the resources and of `PaginatedResponse`, `BillingoFake::__construct()` and the exception factory methods, such as `BillingoException::fromResponse()`, are marked `@internal`: they may change in any release.

Get a resource from the client, e.g. `Billingo::documents()`, and the fake from `Billingo::fake()`, instead of creating them yourself.

```bash
grep -rnE "new (Connector|BillingoFake|PaginatedResponse)\b|new [A-Za-z]+\(\\$connector|BillingoException::(fromResponse|missingApiKey)|fromConnectionException" app tests --include='*.php'
```

#### `$exception->response` has no transfer stats

The response of a `BillingoException` held the sent request with the `X-API-KEY` header in its transfer stats. They are removed, so `$exception->response->effectiveUri()` returns `null` and `handlerStats()` an empty array. The status, headers and body are unchanged. To log the timing of failed requests, listen to the HTTP client events, see [Logging and monitoring](README.md#logging-and-monitoring).

```bash
grep -rnE "(effectiveUri|handlerStats|transferStats)" app --include='*.php'
```

### Behavior changes that need no code change

- The `id` of a fetched `PartnerData`, `ProductData` or `BankAccountData` is no longer sent when the object is passed to `create()`, `update()` or `guess()`. It is read-only in the Billingo API.
- `documents()->publicUrl()` throws a `BillingoException` instead of returning an empty string when Billingo returns no link.
- The API key is masked in `dump()`, `dd()`, `var_dump()` and `print_r()` output.
- When Telescope is installed, the package adds the `x-api-key` header to the hidden request headers. If you added `Telescope::hideRequestHeaders(['x-api-key'])` yourself, it can stay or go.
- `stub()` on a client created from a fake with `withApiKey()` or `withRequest()` works now. Tests that relied on it having no effect may need their expectations updated.

### Configuration

A published `config/laravel-billingo.php` keeps working. The new `transient_errors` section is merged from the package config, and the `BILLINGO_TRANSIENT_ERROR_RETRIES` and `BILLINGO_TRANSIENT_ERROR_DELAY` variables work without changing the file. Copy the section from the [package config](config/laravel-billingo.php) only to edit the values there. Retrying transient errors is off by default, see [Retrying transient errors](README.md#retrying-transient-errors).

## Upgrading to 0.3 from 0.2

- `SaveSpendingData` requires `invoiceNumber`, `invoiceDate` and `dueDate`, because the Billingo API rejects spendings without them. The constructor parameter order changed, so pass named arguments.
- `CreateReceiptData::$electronic` is a non-nullable `bool` that defaults to `false`. Pass `true` or `false` instead of `null`.

## Upgrading to 0.2 from 0.1

- Network errors throw `Szabrob\LaravelBillingo\Exceptions\ConnectionFailedException` instead of Laravel's `ConnectionException`. Replace `catch (\Illuminate\Http\Client\ConnectionException $e)` around Billingo calls with `catch (ConnectionFailedException $e)`, or catch `BillingoException` to handle every Billingo error. The original exception is available via `getPrevious()`.
- `ReceiptVat::none` is renamed to `ReceiptVat::None`. The value is still `none`.
