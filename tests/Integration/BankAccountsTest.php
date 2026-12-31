<?php

declare(strict_types=1);

use Szabrob\LaravelBillingo\Data\BankAccounts\BankAccountData;
use Szabrob\LaravelBillingo\Enums\Currency;
use Szabrob\LaravelBillingo\Exceptions\BillingoException;
use Szabrob\LaravelBillingo\Facades\Billingo;

beforeEach(fn () => sandbox());

/**
 * A random Hungarian bank account number with valid check digits (weights 9, 7, 3, 1 per 8-digit group).
 */
function sandboxAccountNumber(): string
{
    $group = function (string $digits): string {
        $sum = 0;

        foreach (str_split($digits) as $index => $digit) {
            $sum += (int) $digit * [9, 7, 3, 1][$index % 4];
        }

        return $digits.((10 - $sum % 10) % 10);
    };

    return $group('1177301').'-'.$group((string) random_int(1000000, 9999999));
}

it('creates, reads, updates, lists and deletes a bank account', function () {
    $name = sandboxName('bank');
    $accountNumber = sandboxAccountNumber();

    $bankAccount = Billingo::bankAccounts()->create(new BankAccountData(name: $name, accountNumber: $accountNumber, currency: Currency::HUF));
    $id = (int) $bankAccount->id;

    try {
        $fetched = Billingo::bankAccounts()->get($id);

        expect($fetched->name)->toBe($name)
            ->and($fetched->accountNumber)->toBe($accountNumber)
            ->and($fetched->currency)->toBe(Currency::HUF);

        $fetched->name = $name.' updated';
        $updated = Billingo::bankAccounts()->update($id, $fetched);

        expect($updated->name)->toBe($name.' updated')
            ->and(Billingo::bankAccounts()->list(perPage: 100)->data->pluck('id')->all())->toContain($id);
    } finally {
        Billingo::bankAccounts()->delete($id);
    }

    expect(fn () => Billingo::bankAccounts()->get($id))->toThrow(BillingoException::class);
});
