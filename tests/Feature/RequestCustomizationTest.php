<?php

declare(strict_types=1);

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Szabrob\LaravelBillingo\Billingo;
use Szabrob\LaravelBillingo\Facades\Billingo as BillingoFacade;

beforeEach(fn () => Http::preventStrayRequests());

it('customizes the requests of a client', function () {
    Http::fake(['*' => Http::response(['epoch' => 1])]);

    BillingoFacade::withRequest(fn (PendingRequest $request) => $request->withHeaders(['X-Request-Id' => 'abc']))
        ->utils()->serverTime();
    BillingoFacade::utils()->serverTime();

    Http::assertSentInOrder([
        fn (Request $request): bool => $request->hasHeader('X-Request-Id', 'abc'),
        fn (Request $request): bool => ! $request->hasHeader('X-Request-Id'),
    ]);
});

it('runs the callbacks in order after the package configured the request', function () {
    Http::fake(['*' => Http::response(['epoch' => 1])]);
    $seen = [];

    BillingoFacade::withRequest(function (PendingRequest $request) use (&$seen): void {
        $seen[] = $request->getOptions()['timeout'] ?? null;
        $seen[] = $request->getOptions()['headers']['X-API-KEY'] ?? null;
        $request->withHeaders(['X-Step' => 'first']);
    })
        ->withRequest(fn (PendingRequest $request) => $request->withHeaders(['X-Step' => 'second']))
        ->withApiKey('other-key')
        ->utils()->serverTime();

    expect($seen)->toBe([30, 'other-key']);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Step', 'second'));
});

it('uses the request returned by the callback', function () {
    Http::fake(['*' => Http::response(['epoch' => 1])]);

    BillingoFacade::withRequest(fn (PendingRequest $request) => (clone $request)->withHeaders(['X-Cloned' => 'yes']))
        ->utils()->serverTime();

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Cloned', 'yes'));
});

it('customizes every request of the configured client when extending the container binding', function () {
    app()->extend(Billingo::class, fn (Billingo $billingo) => $billingo->withRequest(
        fn (PendingRequest $request) => $request->withUserAgent('my-app'),
    ));
    BillingoFacade::clearResolvedInstances();

    BillingoFacade::fake(['utils/time' => ['epoch' => 9]]);

    expect(BillingoFacade::utils()->serverTime()->epoch)->toBe(9);

    BillingoFacade::assertSent('GET utils/time', fn (Request $request): bool => $request->hasHeader('User-Agent', 'my-app'));
});
