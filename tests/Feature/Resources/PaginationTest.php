<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Szabrob\LaravelBillingo\Facades\Billingo;

beforeEach(fn () => Http::preventStrayRequests());

dataset('paginated resources', [
    'bank accounts' => ['bankAccounts', 'bank-accounts'],
    'document blocks' => ['documentBlocks', 'document-blocks'],
    'documents' => ['documents', 'documents'],
    'partners' => ['partners', 'partners'],
    'products' => ['products', 'products'],
    'spendings' => ['spendings', 'spendings'],
]);

function emptyPage(int $perPage): mixed
{
    return Http::response(['data' => [], 'total' => 0, 'per_page' => $perPage, 'current_page' => 1, 'last_page' => 1]);
}

it('lists the first page of 25 items by default', function (string $resource, string $uri) {
    Http::fake(['*' => emptyPage(25)]);

    Billingo::{$resource}()->list();

    assertBillingoRequest('GET', "{$uri}?page=1&per_page=25");
})->with('paginated resources');

it('lists lazily in pages of 100 items by default', function (string $resource, string $uri) {
    Http::fake(['*' => emptyPage(100)]);

    Billingo::{$resource}()->lazy()->all();

    assertBillingoRequest('GET', "{$uri}?page=1&per_page=100");
    Http::assertSentCount(1);
})->with('paginated resources');

it('leaves an empty search query out of the request', function (string $resource, string $uri) {
    Http::fake(['*' => emptyPage(25)]);

    Billingo::{$resource}()->list(query: '');

    assertBillingoRequest('GET', "{$uri}?page=1&per_page=25");
})->with([
    'partners' => ['partners', 'partners'],
    'products' => ['products', 'products'],
]);
