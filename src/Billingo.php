<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo;

use BackedEnum;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use SensitiveParameter;
use Szabrob\LaravelBillingo\Resources\BankAccounts;
use Szabrob\LaravelBillingo\Resources\Currencies;
use Szabrob\LaravelBillingo\Resources\DocumentBlocks;
use Szabrob\LaravelBillingo\Resources\DocumentExports;
use Szabrob\LaravelBillingo\Resources\Documents;
use Szabrob\LaravelBillingo\Resources\Inventory;
use Szabrob\LaravelBillingo\Resources\Organization;
use Szabrob\LaravelBillingo\Resources\Partners;
use Szabrob\LaravelBillingo\Resources\Products;
use Szabrob\LaravelBillingo\Resources\Spendings;
use Szabrob\LaravelBillingo\Resources\Utils;
use Szabrob\LaravelBillingo\Support\UnknownEnumValues;

/**
 * The Billingo API v3 client.
 *
 * Resolve it from the container (or use the Billingo facade) to get the configured client, or create one
 * with the constructor for different settings. Extending this class is not covered by the backward
 * compatibility promise.
 */
class Billingo
{
    /**
     * Callbacks that customize every HTTP request of this client, in the order they were added.
     *
     * @var list<Closure(PendingRequest): mixed>
     */
    protected array $requestCallbacks = [];

    /**
     * @param  string|null  $apiKey  The Billingo API v3 key.
     * @param  string  $baseUrl  The Billingo API base URL.
     * @param  int  $timeout  The request timeout in seconds.
     * @param  int  $retries  The number of retries of rate limited (HTTP 429) requests.
     * @param  int  $maxRetryDelay  The longest Retry-After delay in seconds that is still retried.
     * @param  int  $transientErrorRetries  The number of retries of GET requests that fail with a connection or server (5xx) error.
     * @param  int  $transientErrorDelay  The delay in milliseconds before the first retry of a transient error; doubled for every further retry.
     */
    public function __construct(
        #[SensitiveParameter]
        protected ?string $apiKey,
        protected string $baseUrl = 'https://api.billingo.hu/v3',
        protected int $timeout = 30,
        protected int $retries = 2,
        protected int $maxRetryDelay = 10,
        protected int $transientErrorRetries = 0,
        protected int $transientErrorDelay = 500,
    ) {}

    /**
     * Register a callback that is called when a Billingo response contains an enum value the package does not know.
     *
     * Unknown values of nullable enum properties become null (and are left out of enum lists), so new values
     * introduced by Billingo do not break reading responses. Throw an exception from the callback to fail
     * instead, or pass null to remove the callback.
     *
     * @param  (Closure(string $dataClass, string $property, class-string<BackedEnum> $enum, mixed $value): mixed)|null  $callback
     */
    public static function handleUnknownEnumValuesUsing(?Closure $callback): void
    {
        UnknownEnumValues::handleUsing($callback);
    }

    /**
     * Get a client instance that uses the given API key instead of the configured one.
     */
    public function withApiKey(#[SensitiveParameter] string $apiKey): static
    {
        $client = clone $this;
        $client->apiKey = $apiKey;

        return $client;
    }

    /**
     * Get a client instance that customizes every Billingo HTTP request with the callback, e.g. to use a proxy,
     * add headers or Guzzle middleware. The configured client is not modified; callbacks of earlier calls are kept.
     *
     * The callback runs after the package configured the request (base URL, API key, timeout and retries), so it
     * may change the timeout as well. Return nothing, or the request when calling methods that return a new one.
     *
     * @param  Closure(PendingRequest): mixed  $callback
     */
    public function withRequest(Closure $callback): static
    {
        $client = clone $this;
        $client->requestCallbacks[] = $callback;

        return $client;
    }

    public function bankAccounts(): BankAccounts
    {
        return new BankAccounts($this->connector());
    }

    public function currencies(): Currencies
    {
        return new Currencies($this->connector());
    }

    public function documentBlocks(): DocumentBlocks
    {
        return new DocumentBlocks($this->connector());
    }

    public function documentExports(): DocumentExports
    {
        return new DocumentExports($this->connector());
    }

    public function documents(): Documents
    {
        return new Documents($this->connector());
    }

    public function inventory(): Inventory
    {
        return new Inventory($this->connector());
    }

    public function organization(): Organization
    {
        return new Organization($this->connector());
    }

    public function partners(): Partners
    {
        return new Partners($this->connector());
    }

    public function products(): Products
    {
        return new Products($this->connector());
    }

    public function spendings(): Spendings
    {
        return new Spendings($this->connector());
    }

    public function utils(): Utils
    {
        return new Utils($this->connector());
    }

    /**
     * Show the client in dump(), dd(), var_dump() and print_r() without revealing the API key.
     *
     * The keys are the mangled property names of (array) casting, so dumpers replace the real
     * property instead of adding a virtual one next to it.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [...(array) $this, "\0*\0apiKey" => Connector::mask($this->apiKey)];
    }

    /**
     * The client holds the API key, so it is not serialized into queue payloads or caches.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw Connector::cannotSerialize(static::class);
    }

    /**
     * @internal
     */
    protected function connector(): Connector
    {
        return new Connector(
            $this->apiKey,
            $this->baseUrl,
            $this->timeout,
            $this->retries,
            $this->maxRetryDelay,
            $this->transientErrorRetries,
            $this->transientErrorDelay,
            $this->requestCallbacks,
        );
    }
}
