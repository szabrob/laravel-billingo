<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Szabrob\LaravelBillingo\Billingo;
use Szabrob\LaravelBillingo\Data\Partners\PartnerData;
use Szabrob\LaravelBillingo\Exceptions\BillingoException;
use Szabrob\LaravelBillingo\Exceptions\ConnectionFailedException;
use Szabrob\LaravelBillingo\Facades\Billingo as BillingoFacade;

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();
});

/**
 * Configure the transient error retries and resolve a fresh client.
 */
function retryTransientErrors(int $retries, int $delay = 500): void
{
    config()->set('laravel-billingo.transient_errors', ['retries' => $retries, 'delay' => $delay]);
    app()->forgetInstance(Billingo::class);
    BillingoFacade::clearResolvedInstances();
}

function serverError(int $status = 503, array $headers = []): mixed
{
    return Http::response(['error' => ['message' => 'Service unavailable.']], $status, $headers);
}

it('does not retry transient errors by default', function () {
    expect(config('laravel-billingo.transient_errors'))->toBe(['retries' => 0, 'delay' => 500]);

    Http::fake(['*' => serverError()]);

    expect(fn () => BillingoFacade::utils()->serverTime())->toThrow(BillingoException::class, 'Service unavailable.');

    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

it('retries get requests that fail with a server error, doubling the delay', function () {
    retryTransientErrors(retries: 2, delay: 200);
    Http::fake(['*' => Http::sequence()
        ->pushResponse(serverError(503))
        ->pushResponse(serverError(500))
        ->push(['epoch' => 1]),
    ]);

    expect(BillingoFacade::utils()->serverTime()->epoch)->toBe(1);

    Http::assertSentCount(3);
    Sleep::assertSequence([Sleep::for(200)->milliseconds(), Sleep::for(400)->milliseconds()]);
});

it('retries get requests that fail with a connection error', function () {
    retryTransientErrors(retries: 1);
    $attempts = 0;
    Http::fake(function () use (&$attempts) {
        if (++$attempts === 1) {
            throw new ConnectionException('Connection refused.');
        }

        return Http::response(['epoch' => 1]);
    });

    expect(BillingoFacade::utils()->serverTime()->epoch)->toBe(1)
        ->and($attempts)->toBe(2);
    Sleep::assertSequence([Sleep::for(500)->milliseconds()]);
});

it('throws once the transient error retries are exhausted', function () {
    retryTransientErrors(retries: 2);
    $attempts = 0;
    Http::fake(function () use (&$attempts) {
        $attempts++;

        throw new ConnectionException('Connection timed out.');
    });

    expect(fn () => BillingoFacade::utils()->serverTime())->toThrow(ConnectionFailedException::class, 'Connection timed out.')
        ->and($attempts)->toBe(3);
});

it('never retries requests that create or change data', function (string $method) {
    retryTransientErrors(retries: 2);
    $attempts = 0;
    Http::fake(function () use (&$attempts) {
        $attempts++;

        return serverError(502);
    });

    $partners = BillingoFacade::partners();
    $call = match ($method) {
        'POST' => fn () => $partners->create(new PartnerData(name: 'Teszt Kft.')),
        'PUT' => fn () => $partners->update(1, new PartnerData(name: 'Teszt Kft.')),
        'DELETE' => fn () => $partners->delete(1),
    };

    expect($call)->toThrow(BillingoException::class)
        ->and($attempts)->toBe(1);
    Sleep::assertNeverSlept();
})->with(['POST', 'PUT', 'DELETE']);

it('does not retry client errors', function () {
    retryTransientErrors(retries: 2);
    Http::fake(['*' => Http::response(['error' => ['message' => 'Not found.']], 404)]);

    expect(fn () => BillingoFacade::partners()->get(1))->toThrow(BillingoException::class, 'Not found.');

    Http::assertSentCount(1);
});

it('honors the retry-after header of server errors up to the maximum delay', function () {
    retryTransientErrors(retries: 1);
    Http::fake(['*' => Http::sequence()
        ->pushResponse(serverError(503, ['Retry-After' => '3']))
        ->push(['epoch' => 1])
        ->pushResponse(serverError(503, ['Retry-After' => '60'])),
    ]);

    expect(BillingoFacade::utils()->serverTime()->epoch)->toBe(1)
        ->and(fn () => BillingoFacade::utils()->serverTime())->toThrow(BillingoException::class);

    Http::assertSentCount(3);
    Sleep::assertSequence([Sleep::for(3)->seconds()]);
});

it('counts rate limit and transient error retries separately', function () {
    config()->set('laravel-billingo.rate_limit.retries', 1);
    retryTransientErrors(retries: 1);
    Http::fake(['*' => Http::sequence()
        ->push(['error' => ['message' => 'Too many requests.']], 429, ['Retry-After' => '1'])
        ->pushResponse(serverError(503))
        ->push(['epoch' => 1]),
    ]);

    expect(BillingoFacade::utils()->serverTime()->epoch)->toBe(1);

    Http::assertSentCount(3);
});

it('retries server errors that ask to wait exactly the maximum delay', function () {
    retryTransientErrors(retries: 1);
    Http::fake(['*' => Http::sequence()
        ->pushResponse(serverError(503, ['Retry-After' => '10']))
        ->push(['epoch' => 1]),
    ]);

    expect(BillingoFacade::utils()->serverTime()->epoch)->toBe(1);

    Sleep::assertSequence([Sleep::for(10)->seconds()]);
});

it('retries server errors without a retry-after header when the maximum delay is zero', function () {
    retryTransientErrors(retries: 1, delay: 100);
    config()->set('laravel-billingo.rate_limit.max_delay', 0);
    Http::fake(['*' => Http::sequence()
        ->pushResponse(serverError())
        ->push(['epoch' => 1]),
    ]);

    expect(BillingoFacade::utils()->serverTime()->epoch)->toBe(1);

    Sleep::assertSequence([Sleep::for(100)->milliseconds()]);
});
