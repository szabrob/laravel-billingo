<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Laravel\Telescope\Telescope;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;
use Szabrob\LaravelBillingo\Billingo;
use Szabrob\LaravelBillingo\BillingoServiceProvider;
use Szabrob\LaravelBillingo\Exceptions\BillingoException;
use Szabrob\LaravelBillingo\Facades\Billingo as BillingoFacade;

const LEAK_TEST_API_KEY = 'secret-billingo-api-key';

beforeEach(fn () => Http::preventStrayRequests());

/**
 * What an exception reveals when it is logged or dumped: the messages and stack traces of the exception chain,
 * and the response. Dumping the trace arguments of the HTTP client in depth reveals the sent request headers of
 * any Laravel HTTP request, so it is not covered.
 */
function describeException(BillingoException $exception): string
{
    $description = dumpToString($exception->response);

    for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
        $description .= $current->getMessage()."\n".$current->getTraceAsString()."\n".$current;
    }

    return $description;
}

function dumpToString(mixed $value): string
{
    $output = fopen('php://memory', 'r+b');
    (new CliDumper($output))->dump((new VarCloner)->cloneVar($value));
    rewind($output);

    return (string) stream_get_contents($output);
}

it('does not reveal the api key in exceptions of failed responses', function () {
    Http::fake(['*' => Http::response(['error' => ['message' => 'Server error.']], 500)]);

    try {
        BillingoFacade::withApiKey(LEAK_TEST_API_KEY)->documents()->get(1);
    } catch (BillingoException $exception) {
        expect(describeException($exception))->not->toContain(LEAK_TEST_API_KEY);

        return;
    }

    $this->fail('No exception was thrown.');
});

it('does not reveal the api key in exceptions of connection errors', function () {
    Http::fake(['*' => Http::failedConnection()]);

    try {
        (new Billingo(apiKey: LEAK_TEST_API_KEY))->utils()->serverTime();
    } catch (BillingoException $exception) {
        expect(describeException($exception))->not->toContain(LEAK_TEST_API_KEY);

        return;
    }

    $this->fail('No exception was thrown.');
});

it('does not reveal the api key when the client is dumped', function () {
    $client = BillingoFacade::withApiKey(LEAK_TEST_API_KEY);

    expect(dumpToString($client))->not->toContain(LEAK_TEST_API_KEY)
        ->and(dumpToString($client->documents()))->not->toContain(LEAK_TEST_API_KEY)
        ->and(print_r($client, true))->not->toContain(LEAK_TEST_API_KEY)
        ->and(print_r($client->documents(), true))->not->toContain(LEAK_TEST_API_KEY)
        ->and(dumpToString($client))->toContain('********', 'https://api.billingo.hu/v3');
});

it('keeps the other properties in the print_r output', function () {
    $client = new Billingo(apiKey: LEAK_TEST_API_KEY, baseUrl: 'https://billingo.example.test/v3');

    expect(print_r($client, true))->toContain('https://billingo.example.test/v3', '********')
        ->and(print_r($client->documents(), true))->toContain('https://billingo.example.test/v3', '********');
});

it('shows a missing api key in the debug output', function (?string $apiKey) {
    $client = new Billingo(apiKey: $apiKey);

    expect(print_r($client, true))->not->toContain('********')
        ->and(print_r($client->documents(), true))->not->toContain('********');
})->with(['null' => [null], 'empty string' => ['']]);

it('refuses to serialize the client and its resources', function (string $value) {
    $client = BillingoFacade::withApiKey(LEAK_TEST_API_KEY);

    serialize(match ($value) {
        'client' => $client,
        'resource' => $client->documents(),
        'fake' => BillingoFacade::fake(),
    });
})->with(['client', 'resource', 'fake'])->throws(LogicException::class, 'because it holds the Billingo API key');

it('hides the api key header from telescope', function () {
    require_once __DIR__.'/../Fixtures/Telescope.php';

    (new BillingoServiceProvider(app()))->boot();

    expect(Telescope::$hiddenRequestHeaders)->toBe(['authorization', 'php-auth-pw', 'x-api-key']);
});

it('does not reveal the api key in the check command output', function () {
    Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid API key.']], 401)]);

    $this->artisan('billingo:check', ['--key' => LEAK_TEST_API_KEY])
        ->doesntExpectOutputToContain(LEAK_TEST_API_KEY)
        ->assertFailed();
});
