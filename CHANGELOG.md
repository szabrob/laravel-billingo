# Release Notes

All notable changes to `szabrob/laravel-billingo` are documented in this file. Releases follow [Semantic Versioning](https://semver.org/): from `1.0`, breaking changes only come in major releases, see the [backward compatibility promise](README.md#backward-compatibility) and [UPGRADE](UPGRADE.md). In the `0.x` releases below, minor releases could contain breaking changes.

## [Unreleased](https://github.com/szabrob/laravel-billingo/compare/v0.3.0...HEAD)

### Added

- `Billingo::handleUnknownEnumValuesUsing()` registers a callback that is called with the data class, property, enum class and raw value when a Billingo response contains an enum value the package does not know; throw from it to fail on unknown values
- Opt-in retries of `GET` requests that fail with a connection error or a server error (HTTP 5xx), with an exponential delay and `Retry-After` support: configure `transient_errors.retries` (`BILLINGO_TRANSIENT_ERROR_RETRIES`, default `0`) and `transient_errors.delay` (`BILLINGO_TRANSIENT_ERROR_DELAY`, default `500` ms), or the new `transientErrorRetries` and `transientErrorDelay` constructor parameters of `Billingo`. Requests that create or change data are never retried
- `Billingo::withRequest()` returns a client that customizes every HTTP request with a callback (proxy, headers, Guzzle middleware, timeout); extend the container binding to apply it to the configured client. The callbacks are kept by `withApiKey()` and `Billingo::fake()`
- When Telescope is installed, the `x-api-key` header is added to `Telescope::hideRequestHeaders()`, so Telescope no longer stores the API key of Billingo requests in plain text
- `EmailType::BusinessExtra` and `SpendingItemData::$category`, added to the Billingo API spec 3.0.15

### Changed

- **Breaking:** enum values that are not part of the Billingo API spec no longer throw `CannotCastEnum` when building response objects: nullable enum properties become `null` and unknown items of enum lists (e.g. `SubscriptionData::$features`) are left out, so new values introduced by Billingo do not break reading responses. Required enum properties still throw
- **Breaking:** the optional filter is now the first parameter of every `list()` method, matching `documents()` and `spendings()` and the `lazy()` methods: `partners()->list(?string $query, int $page, int $perPage)`, `products()->list(?string $query, int $page, int $perPage)` and `documentBlocks()->list(?DocumentBlockType $type, int $page, int $perPage)`
- **Breaking:** `SpendingFilterData` filters by several values, as the Billingo API allows: `$category`, `$currency` and `$paymentMethod` are replaced by the lists `$categories`, `$currencies` and `$paymentMethods`, sent comma-separated
- **Breaking:** the `Billingo` client and the resources throw a `LogicException` when they are serialized, e.g. as a property of a queued job, because the serialized value held the API key in plain text
- **Breaking:** the Data classes, the specific exceptions (`ValidationException`, `RateLimitException`, `DocumentNotReadyException`, `ConnectionFailedException`) and the `CheckCommand` class are now `final`
- The public API, the handling of Billingo API changes and the supported PHP and Laravel versions are defined in the "Backward compatibility" README section; `Connector`, the casts, the resource and `PaginatedResponse` constructors, `BillingoFake::__construct()` and the exception factory methods are marked `@internal`

### Fixed

- The `id` of a fetched `PartnerData`, `ProductData` or `BankAccountData` is no longer sent in the payload when the object is passed to `update()`, `create()` or `guess()`, because it is read-only in the Billingo API
- The API key was shown by `dump()`, `dd()`, `var_dump()` and `print_r()` of the client and the resources; it is masked now, and marked `#[\SensitiveParameter]` to keep it out of stack traces
- The response of a `BillingoException` held the sent request with the `X-API-KEY` header in its transfer stats; they are removed, so `$exception->response->effectiveUri()` and `handlerStats()` are empty
- `stub()` on a client created from a fake with `withApiKey()` or `withRequest()` had no effect; the responses are now shared by the fake and the clients created from it
- `documents()->publicUrl()` throws a `BillingoException` instead of returning an empty string when Billingo returns no link

### Documentation

- New "Logging and monitoring" README section: logging Billingo requests with the HTTP client events, Telescope, grouping requests in Pulse
- New "Keeping the API key secret" README section
- README examples for products, `partners()->guess()`, spendings, bank accounts, creating document blocks, product stock and converting legacy IDs
- The bank sync endpoints of the Billingo API are a preview and not supported yet
- New "Amounts" README section: amounts stay `float`s as in the Billingo API; how to do arithmetic on them and pass Eloquent `decimal` values
- Partners, products and bank accounts use the same Data class for requests and responses; a fetched object can be modified and passed to `update()`
- Creating a `Billingo` client with the constructor for other settings, e.g. a longer timeout

### Maintenance

- `composer test:mutate` runs mutation testing with a minimum score of 85% (86.8% now, up from 75.4%), see `.github/CONTRIBUTING.md`
- Response fixtures can be recorded from a Billingo test account with `BILLINGO_RECORD_FIXTURES=true composer test:integration`; `tests/Unit/ResponseFixturesTest.php` checks that the Data classes model every recorded field, see `.github/CONTRIBUTING.md`

### Upgrading from v0.3.0

See [UPGRADE.md](UPGRADE.md) for examples and commands that find the affected code.

- A published configuration file keeps working: the new `transient_errors` section is merged from the package config, and the `BILLINGO_TRANSIENT_ERROR_*` variables work without changing it. Copy the section into your file only to edit the values there

- Code that caught `Spatie\LaravelData\Exceptions\CannotCastEnum` to detect unknown values should register `Billingo::handleUnknownEnumValuesUsing()` instead
- Calls of `partners()->list()`, `products()->list()` or `documentBlocks()->list()` with positional arguments (e.g. `list(2, 50)`) must pass the filter first or use named arguments: `list(page: 2, perPage: 50)`
- Replace `new SpendingFilterData(category: $category, currency: $currency, paymentMethod: $method)` with `new SpendingFilterData(categories: [$category], currencies: [$currency], paymentMethods: [$method])`
- Resolve the Billingo client in the `handle()` method of queued jobs instead of storing it in a job property
- Classes extending a package Data class or exception must use composition instead, e.g. wrap or map the Data object in your own class

## [v0.3.0](https://github.com/szabrob/laravel-billingo/compare/v0.2.0...v0.3.0) - 2026-11-10

### Fixed

- Creating receipts failed with "The electronic field must be present": `CreateReceiptData::$electronic` now defaults to `false` and is always sent
- Saving spendings failed with validation errors: `SaveSpendingData` now always sends `conversionRate` (defaults to `1.0`)

### Changed

- **Breaking:** `SaveSpendingData` requires `invoiceNumber`, `invoiceDate` and `dueDate`, because the Billingo API rejects spendings without them (the API spec marks them optional)
- `ValidationException` messages now list the failed fields (e.g. `Validation Failed (items.0.vat: The selected vat is invalid.)`); when Billingo's error format cannot be parsed, the start of the response body is included instead

### Maintenance

- Opt-in integration test suite against a real Billingo account (`composer test:integration`), see `.github/CONTRIBUTING.md`
- Type coverage runs in a single process to avoid cache file corruption in older `pest-plugin-type-coverage` versions

### Upgrading from v0.2.0

- Pass `invoiceNumber`, `invoiceDate` and `dueDate` when creating `SaveSpendingData`; the constructor parameter order changed, so use named arguments
- `CreateReceiptData::$electronic` is now a non-nullable `bool`; pass `true` or `false` instead of `null`

### Requirements

- PHP 8.3+
- Laravel 12 or 13

## [v0.2.0](https://github.com/szabrob/laravel-billingo/compare/v0.1.0...v0.2.0) - 2026-11-09

### Added

- `Billingo::fake()` testing helper: fake Billingo API responses by endpoint (Data objects, arrays, raw bodies, `Http::response()`, `Http::sequence()` or closures) and assert requests with `assertSent()`, `assertNotSent()`, `assertSentCount()` and `assertNothingSent()`

### Changed

- **Breaking:** network errors (DNS failure, connection refused, timeout) now throw `Szabrob\LaravelBillingo\Exceptions\ConnectionFailedException`, a `BillingoException` subclass, instead of Laravel's `ConnectionException`; the original exception is available via `getPrevious()`
- **Breaking:** the `ReceiptVat::none` enum case is renamed to `ReceiptVat::None` to match the naming of the other enum cases (the value is still `none`)

### Documentation

- New "Common workflows" README section: queued invoicing of webshop orders, cancellation and modification invoices, proforma invoices, receipts, payments, tax number checks, NAV status and accounting exports
- README section on testing with `Billingo::fake()`

### Upgrading from v0.1.0

- Replace `catch (\Illuminate\Http\Client\ConnectionException $e)` around Billingo calls with `catch (\Szabrob\LaravelBillingo\Exceptions\ConnectionFailedException $e)`, or catch `BillingoException` to handle every Billingo error
- Replace `ReceiptVat::none` with `ReceiptVat::None`

### Requirements

- PHP 8.3+
- Laravel 12 or 13

## [v0.1.0](https://github.com/szabrob/laravel-billingo/releases/tag/v0.1.0) - 2026-11-08

First pre-release of the Laravel integration for the [Billingo API v3](https://app.swaggerhub.com/apis/Billingo/Billingo/3.0.15).

### Features

- Coverage of the Billingo API v3 (spec 3.0.15) through the `Billingo` facade: `bankAccounts()`, `currencies()`, `documentBlocks()`, `documentExports()`, `documents()`, `inventory()`, `organization()`, `partners()`, `products()`, `spendings()` and `utils()`
- Request and response objects built on `spatie/laravel-data` with camelCase properties, `CarbonImmutable` dates and PHP enums (`Currency`, `Vat`, `PaymentMethod`, `DocumentType`, …); unset optional fields are omitted from request payloads
- Invoice, receipt, proforma, modification and cancellation documents, sending, PDF and POS downloads, payments, NAV (Online Számla) status and reminders
- Paginated `list()` methods returning `PaginatedResponse`, and `lazy()` methods iterating over every page as a `LazyCollection`
- Runtime API key switching with `Billingo::withApiKey()` for multiple Billingo accounts
- Automatic retry of `429 Too Many Requests` responses using the `Retry-After` header (configurable via `rate_limit.retries` and `rate_limit.max_delay`)
- Typed exceptions: `BillingoException`, `ValidationException` (`errors()`), `RateLimitException` (`retryAfter()`) and `DocumentNotReadyException`
- `php artisan billingo:check` command to verify the API key and connection
- Laravel Boost skill for AI-assisted integration

### Requirements

- PHP 8.3+
- Laravel 12 or 13

### Notes

- The `GET`/`PUT`/`DELETE /partners/{id}` endpoints are missing from the 3.0.15 spec; they are implemented according to spec 3.0.14.
- Enum values not present in the Billingo spec cause a `CannotCastEnum` exception when building response objects.
