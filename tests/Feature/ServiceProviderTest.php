<?php

declare(strict_types=1);

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Szabrob\LaravelBillingo\Billingo;
use Szabrob\LaravelBillingo\BillingoServiceProvider;
use Szabrob\LaravelBillingo\Exceptions\BillingoException;
use Szabrob\LaravelBillingo\Exceptions\RateLimitException;
use Szabrob\LaravelBillingo\Facades\Billingo as BillingoFacade;

it('merges the package config', function () {
    expect(config('laravel-billingo.base_url'))->toBe('https://api.billingo.hu/v3')
        ->and(config('laravel-billingo.timeout'))->toBe(30);
});

it('registers the client as a singleton', function () {
    expect(app(Billingo::class))
        ->toBeInstanceOf(Billingo::class)
        ->toBe(app(Billingo::class));
});

it('resolves the client through the facade', function () {
    expect(BillingoFacade::getFacadeRoot())->toBe(app(Billingo::class));
});

it('publishes the config file', function (string $tag) {
    // Publish into a per-test directory: writing to the shared Testbench skeleton config
    // directory races with parallel test processes that load the configuration files.
    $configPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-billingo-'.bin2hex(random_bytes(8));
    File::ensureDirectoryExists($configPath);
    $this->app->useConfigPath($configPath);
    (new BillingoServiceProvider($this->app))->boot();

    try {
        $this->artisan('vendor:publish', ['--tag' => $tag])->assertSuccessful();

        expect($configPath.DIRECTORY_SEPARATOR.'laravel-billingo.php')->toBeFile()
            ->and(File::get($configPath.DIRECTORY_SEPARATOR.'laravel-billingo.php'))
            ->toBe(File::get(__DIR__.'/../../config/laravel-billingo.php'));
    } finally {
        File::deleteDirectory($configPath);
    }
})->with(['laravel-billingo-config', 'laravel-billingo']);

it('uses the documented defaults when the config file leaves options out', function () {
    Sleep::fake();
    config()->set('laravel-billingo', ['api_key' => 'test-api-key', 'transient_errors' => ['retries' => 1]]);
    app()->forgetInstance(Billingo::class);
    Http::preventStrayRequests();
    Http::fake([
        '*/utils/time' => Http::response(['error' => ['message' => 'Too many requests.']], 429, ['Retry-After' => '10']),
        '*/organization' => Http::response(['error' => ['message' => 'Too many requests.']], 429, ['Retry-After' => '11']),
        '*/partners/1' => Http::sequence()
            ->push(['error' => ['message' => 'Service unavailable.']], 503)
            ->push(['id' => 1]),
    ]);
    $options = [];
    $client = app(Billingo::class)->withRequest(function (PendingRequest $request) use (&$options): void {
        $options = $request->getOptions();
    });

    expect(fn () => $client->utils()->serverTime())->toThrow(RateLimitException::class)
        ->and(fn () => $client->organization()->get())->toThrow(RateLimitException::class)
        ->and($client->partners()->get(1)->id)->toBe(1)
        ->and($options['timeout'] ?? null)->toBe(30);

    // Two rate limit retries waiting up to 10 seconds, and one transient error retry after 500 milliseconds.
    Http::assertSentCount(6);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.billingo.hu/v3/utils/time');
    Sleep::assertSequence([
        Sleep::for(10)->seconds(),
        Sleep::for(10)->seconds(),
        Sleep::for(500)->milliseconds(),
    ]);
});

it('does not retry transient errors when the config file leaves the retries out', function () {
    config()->set('laravel-billingo', ['api_key' => 'test-api-key']);
    app()->forgetInstance(Billingo::class);
    Http::preventStrayRequests();
    Sleep::fake();
    Http::fake([
        '*/partners/1' => Http::response(['error' => ['message' => 'Service unavailable.']], 503),
        '*/utils/time' => Http::response(['error' => ['message' => 'Too many requests.']], 429, ['Retry-After' => '1']),
    ]);

    expect(fn () => app(Billingo::class)->partners()->get(1))->toThrow(BillingoException::class, 'Service unavailable.');
    Http::assertSentCount(1);

    // The rate limit retries are not reduced by the missing transient error retries.
    expect(fn () => app(Billingo::class)->utils()->serverTime())->toThrow(RateLimitException::class);
    Http::assertSentCount(4);
});
