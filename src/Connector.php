<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use LogicException;
use SensitiveParameter;
use Szabrob\LaravelBillingo\Exceptions\BillingoException;
use Szabrob\LaravelBillingo\Exceptions\ConnectionFailedException;
use Throwable;

/**
 * Sends authenticated requests to the Billingo API v3.
 *
 * @internal
 */
final class Connector
{
    public function __construct(
        #[SensitiveParameter]
        private readonly ?string $apiKey,
        private readonly string $baseUrl,
        private readonly int $timeout,
        private readonly int $retries = 0,
        private readonly int $maxRetryDelay = 10,
        private readonly int $transientErrorRetries = 0,
        private readonly int $transientErrorDelay = 500,
        /** @var list<Closure(PendingRequest): mixed> */
        private readonly array $requestCallbacks = [],
    ) {}

    /**
     * Mask an API key for debug output.
     */
    public static function mask(?string $apiKey): ?string
    {
        return $apiKey === null || $apiKey === '' ? $apiKey : '********';
    }

    public static function cannotSerialize(string $class): LogicException
    {
        return new LogicException(sprintf(
            'The %s cannot be serialized, because it holds the Billingo API key. Resolve the client where you use it, e.g. in the handle() method of a queued job, instead of storing it in a property.',
            $class,
        ));
    }

    /**
     * Show the connector in dump(), dd(), var_dump() and print_r() without revealing the API key.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [...(array) $this, "\0".self::class."\0apiKey" => self::mask($this->apiKey)];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw self::cannotSerialize(self::class);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(string $uri, array $query = []): Response
    {
        return $this->send('GET', $uri, ['query' => $query]);
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    public function post(string $uri, array $body = []): Response
    {
        return $this->send('POST', $uri, ['json' => $body]);
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    public function put(string $uri, array $body = []): Response
    {
        return $this->send('PUT', $uri, ['json' => $body]);
    }

    public function delete(string $uri): Response
    {
        return $this->send('DELETE', $uri);
    }

    /**
     * @param  array<string, mixed>  $options
     *
     * @throws BillingoException
     */
    private function send(string $method, string $uri, array $options = []): Response
    {
        $request = $this->request($method);

        try {
            $response = $request->send($method, ltrim($uri, '/'), $options);
        } catch (ConnectionException $exception) {
            throw ConnectionFailedException::fromConnectionException($exception);
        }

        if ($response->failed()) {
            throw BillingoException::fromResponse($response);
        }

        return $response;
    }

    private function request(string $method): PendingRequest
    {
        if ($this->apiKey === null || $this->apiKey === '') {
            throw BillingoException::missingApiKey();
        }

        // The retries of this request, counted separately for rate limits and transient errors.
        $rateLimited = 0;
        $transient = 0;

        $request = Http::baseUrl(rtrim($this->baseUrl, '/').'/')
            ->withHeaders(['X-API-KEY' => $this->apiKey])
            ->acceptJson()
            ->timeout($this->timeout)
            ->retry(
                $this->retries + $this->transientErrorRetries + 1,
                function (int $attempt, Throwable $exception) use (&$transient): int {
                    $retryAfter = $this->retryAfter($exception);

                    if ($this->isRateLimited($exception) || $retryAfter !== null) {
                        return ($retryAfter ?? 1) * 1000;
                    }

                    return $this->transientErrorDelay * 2 ** max(0, $transient - 1);
                },
                function (Throwable $exception) use ($method, &$rateLimited, &$transient): bool {
                    if ($this->isRateLimited($exception)) {
                        return $rateLimited++ < $this->retries && ($this->retryAfter($exception) ?? 1) <= $this->maxRetryDelay;
                    }

                    if ($method === 'GET' && $this->isTransient($exception)) {
                        return $transient++ < $this->transientErrorRetries && ($this->retryAfter($exception) ?? 0) <= $this->maxRetryDelay;
                    }

                    return false;
                },
                throw: false,
            );

        foreach ($this->requestCallbacks as $callback) {
            $result = $callback($request);

            if ($result instanceof PendingRequest) {
                $request = $result;
            }
        }

        return $request;
    }

    private function isRateLimited(Throwable $exception): bool
    {
        return $exception instanceof RequestException && $exception->response->status() === 429;
    }

    /**
     * Connection errors (DNS failure, connection refused, timeout) and server errors may succeed when sent again.
     */
    private function isTransient(Throwable $exception): bool
    {
        return $exception instanceof ConnectionException
            || ($exception instanceof RequestException && $exception->response->serverError());
    }

    /**
     * The number of seconds to wait, taken from the Retry-After header.
     */
    private function retryAfter(Throwable $exception): ?int
    {
        $retryAfter = $exception instanceof RequestException
            ? $exception->response->header('Retry-After')
            : '';

        return is_numeric($retryAfter) ? max(0, (int) $retryAfter) : null;
    }
}
