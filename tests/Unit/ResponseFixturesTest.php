<?php

declare(strict_types=1);

use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Szabrob\LaravelBillingo\Billingo;
use Szabrob\LaravelBillingo\Facades\Billingo as BillingoFacade;
use Szabrob\LaravelBillingo\Tests\Support\ResponseFixtures;

/*
 * Checks the responses recorded from a Billingo test account with
 * `BILLINGO_RECORD_FIXTURES=true composer test:integration` (see .github/CONTRIBUTING.md).
 */

it('maps the recorded billingo responses without unknown enum values or unmodeled fields', function (string $name) {
    $fixtures = ResponseFixtures::recorded();

    if ($fixtures === []) {
        $this->markTestSkipped('No recorded Billingo responses yet; record them with BILLINGO_RECORD_FIXTURES=true composer test:integration.');
    }

    [$class, $payload] = $fixtures[$name];

    Billingo::handleUnknownEnumValuesUsing(function (string $dataClass, string $property, string $enum, mixed $value): never {
        throw new UnexpectedValueException(sprintf('Unknown %s value %s in %s::$%s.', $enum, json_encode($value), $dataClass, $property));
    });

    $data = $class::from($payload);

    expect(ResponseFixtures::unmodeledKeys($payload, $data->toArray()))->toBe([], "The {$class} class does not model these fields of the recorded {$name} response.");
})->with(fn (): array => array_keys(ResponseFixtures::recorded()) ?: ['none']);

it('finds the fields the data classes do not model', function () {
    expect(ResponseFixtures::unmodeledKeys(
        ['id' => 1, 'partner' => ['name' => 'A', 'new_field' => 1], 'items' => [['name' => 'B', 'extra' => true]], 'tags' => ['x']],
        ['id' => 1, 'partner' => ['name' => 'A'], 'items' => [['name' => 'B']], 'tags' => ['x']],
    ))->toBe(['partner.new_field', 'items.0.extra']);
});

it('records anonymized samples of billingo responses', function () {
    $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'billingo-fixtures-'.bin2hex(random_bytes(4));
    mkdir($directory);
    Http::preventStrayRequests();
    Http::fake([
        'api.billingo.hu/v3/documents?*' => Http::response(['data' => [billingoFixture('document')], 'total' => 1, 'per_page' => 25, 'current_page' => 1, 'last_page' => 1]),
        'api.billingo.hu/v3/partners/*' => Http::response(billingoFixture('partner')),
        'api.billingo.hu/v3/documents/*/payments' => Http::response([]),
        '*' => Http::response(['error' => ['message' => 'Not found.']], 404),
    ]);
    Event::listen(fn (ResponseReceived $event) => ResponseFixtures::record($event->request, $event->response, 'https://api.billingo.hu/v3', $directory));

    try {
        BillingoFacade::documents()->list();
        BillingoFacade::partners()->get(42);
        BillingoFacade::documents()->payments(1);
        rescue(fn () => BillingoFacade::products()->get(1), report: false);

        $recorded = ResponseFixtures::recorded($directory);
        $document = $recorded['document-list'][1];

        expect(array_keys($recorded))->toBe(['document-list', 'partner'])
            ->and($document['id'])->toBe(1000)
            ->and($document['invoice_number'])->toBe('anonymized')
            ->and($document['type'])->toBe('invoice')
            ->and($document['invoice_date'])->toBe('2026-01-01')
            ->and($document['paid_date'])->toBe('')
            ->and($document['gross_total'])->toBe(12700)
            ->and($document['organization']['name'])->toBe('anonymized')
            ->and($recorded['partner'][1]['emails'])->each->toBe('anonymized@example.com')
            ->and($recorded['partner'][1]['address'])->toMatchArray(['country_code' => 'HU', 'city' => 'anonymized', 'address' => 'anonymized'])
            ->and(json_encode($recorded))->not->toContain('Budapest', 'Teszt', '@teszt.hu', '12345678');

        foreach ($recorded as [$class, $payload]) {
            expect(ResponseFixtures::unmodeledKeys($payload, $class::from($payload)->toArray()))->toBe([]);
        }
    } finally {
        File::deleteDirectory($directory);
    }
});
