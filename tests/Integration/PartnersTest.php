<?php

declare(strict_types=1);

use PHPUnit\Framework\AssertionFailedError;
use Szabrob\LaravelBillingo\Data\Partners\PartnerData;
use Szabrob\LaravelBillingo\Data\Shared\AddressData;
use Szabrob\LaravelBillingo\Enums\Country;
use Szabrob\LaravelBillingo\Enums\PartnerTaxType;
use Szabrob\LaravelBillingo\Exceptions\BillingoException;
use Szabrob\LaravelBillingo\Exceptions\ValidationException;
use Szabrob\LaravelBillingo\Facades\Billingo;

beforeEach(fn () => sandbox());

it('creates, reads, updates, lists and deletes a partner', function () {
    $partner = sandboxPartner();
    $id = (int) $partner->id;

    try {
        // Search right after creating, before the rename below: Billingo indexes partners for searching
        // with a delay, and a renamed partner may not be found by its old name until it is reindexed.
        sandboxEventually(function () use ($partner, $id): void {
            $query = (string) $partner->name;
            $found = Billingo::partners()->lazy(query: $query)
                ->mapWithKeys(fn (PartnerData $result): array => [(int) $result->id => $result->name])
                ->all();

            if (! array_key_exists($id, $found)) {
                // Describe the first page, so a failure shows whether the query filters and whether pagination continues.
                $page = Billingo::partners()->list(page: 1, perPage: 100, query: $query);

                $this->fail(sprintf(
                    'Searching for "%s" did not return partner %d. lazy() returned %d partners. First page: total=%d, per_page=%d, current_page=%d, last_page=%d, count=%d, first names: %s',
                    $query,
                    $id,
                    count($found),
                    $page->total,
                    $page->perPage,
                    $page->currentPage,
                    $page->lastPage,
                    $page->count(),
                    json_encode($page->data->take(5)->pluck('name')->all(), JSON_UNESCAPED_UNICODE),
                ));
            }
        }, AssertionFailedError::class, 60);

        $fetched = Billingo::partners()->get($id);

        expect($fetched->name)->toBe($partner->name)
            ->and($fetched->address?->countryCode)->toBe(Country::HU)
            ->and($fetched->address?->city)->toBe('Budapest')
            ->and($fetched->taxType)->toBe(PartnerTaxType::NoTaxNumber);

        $updated = Billingo::partners()->update($id, new PartnerData(
            name: $partner->name.' updated',
            address: new AddressData(countryCode: Country::HU, postCode: '1111', city: 'Budapest', address: 'Teszt utca 2.'),
            emails: [],
            taxType: PartnerTaxType::NoTaxNumber,
        ));

        expect($updated->name)->toBe($partner->name.' updated')
            ->and($updated->address?->address)->toBe('Teszt utca 2.');
    } finally {
        Billingo::partners()->delete($id);
    }

    expect(fn () => Billingo::partners()->get($id))->toThrow(BillingoException::class);
});

it('guesses a partner, creating it when it is not found', function () {
    $partner = new PartnerData(
        name: sandboxName('guessed'),
        address: new AddressData(countryCode: Country::HU, postCode: '1111', city: 'Budapest', address: 'Teszt utca 1.'),
        emails: [],
        taxType: PartnerTaxType::NoTaxNumber,
    );
    $id = null;

    try {
        $id = Billingo::partners()->guess($partner)->id;

        expect($id)->toBeInt()
            ->and(Billingo::partners()->get((int) $id)->name)->toBe($partner->name)
            ->and(Billingo::partners()->guess($partner)->id)->toBe($id);
    } finally {
        if ($id !== null) {
            Billingo::partners()->delete($id);
        }
    }
});

it('updates a fetched and modified partner', function () {
    $id = (int) sandboxPartner()->id;

    try {
        $partner = Billingo::partners()->get($id);
        $partner->name .= ' renamed';

        $updated = Billingo::partners()->update($id, $partner);

        expect($updated->id)->toBe($id)
            ->and($updated->name)->toBe($partner->name)
            ->and($updated->address?->city)->toBe('Budapest');
    } finally {
        Billingo::partners()->delete($id);
    }
});

/*
 * Probe: the API spec marks no partner field as required, so PartnerData has no required constructor
 * parameters. This reports what Billingo actually requires; once known, make those fields required in
 * PartnerData (see docs/roadmap-v1.md) and turn this probe into a regular test.
 */
it('reports which partner fields billingo requires', function () {
    try {
        $partner = Billingo::partners()->create(new PartnerData);
    } catch (ValidationException $exception) {
        $this->markTestIncomplete('Billingo requires these partner fields: '.implode(', ', array_keys($exception->errors())).'. '.$exception->getMessage());
    }

    Billingo::partners()->delete((int) $partner->id);

    $this->markTestIncomplete('Billingo accepted a partner without any field.');
});
