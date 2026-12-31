<?php

declare(strict_types=1);

use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Szabrob\LaravelBillingo\Exceptions\ConnectionFailedException;
use Szabrob\LaravelBillingo\Facades\Billingo;

beforeEach(function () {
    Event::fake([RequestSending::class, ResponseReceived::class, ConnectionFailed::class]);
    Http::preventStrayRequests();
    Sleep::fake();
});

it('dispatches the http client events for billingo requests', function () {
    Http::fake(['*' => Http::response(['epoch' => 1])]);

    Billingo::utils()->serverTime();

    Event::assertDispatched(RequestSending::class, fn (RequestSending $event): bool => $event->request->url() === 'https://api.billingo.hu/v3/utils/time');
    Event::assertDispatched(ResponseReceived::class, fn (ResponseReceived $event): bool => $event->request->method() === 'GET'
        && str_starts_with($event->request->url(), config('laravel-billingo.base_url'))
        && $event->response->status() === 200);
});

it('dispatches the events for every attempt of a retried request', function () {
    Http::fake(['*' => Http::sequence()
        ->push(['error' => ['message' => 'Too many requests.']], 429, ['Retry-After' => '1'])
        ->push(['epoch' => 1]),
    ]);

    Billingo::utils()->serverTime();

    Event::assertDispatchedTimes(RequestSending::class, 2);
    Event::assertDispatchedTimes(ResponseReceived::class, 2);
});

it('dispatches the connection failed event when billingo cannot be reached', function () {
    Http::fake(['*' => Http::failedConnection()]);

    expect(fn () => Billingo::utils()->serverTime())->toThrow(ConnectionFailedException::class);

    Event::assertDispatched(ConnectionFailed::class, fn (ConnectionFailed $event): bool => $event->request->url() === 'https://api.billingo.hu/v3/utils/time');
});
