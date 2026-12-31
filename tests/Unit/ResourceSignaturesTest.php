<?php

declare(strict_types=1);

use Szabrob\LaravelBillingo\Billingo;
use Szabrob\LaravelBillingo\Resources\Resource;

/**
 * The resources returned by the client that have paginated list endpoints.
 *
 * @return array<string, array{class-string}>
 */
function paginatedResources(): array
{
    $resources = [];

    foreach ((new ReflectionClass(Billingo::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        $class = (string) $method->getReturnType();

        if (is_subclass_of($class, Resource::class) && method_exists($class, 'list')) {
            $resources[$method->getName()] = [$class];
        }
    }

    return $resources;
}

/**
 * @return list<array{string, string, mixed}>
 */
function describeParameters(ReflectionMethod $method): array
{
    return array_map(
        fn (ReflectionParameter $parameter): array => [$parameter->getName(), (string) $parameter->getType(), $parameter->getDefaultValue()],
        $method->getParameters(),
    );
}

it('finds the paginated resources', function () {
    expect(array_keys(paginatedResources()))->toEqualCanonicalizing(['bankAccounts', 'documentBlocks', 'documents', 'partners', 'products', 'spendings']);
});

it('takes the optional filter first and the page parameters last in list()', function (string $resource) {
    $parameters = describeParameters(new ReflectionMethod($resource, 'list'));

    expect(array_slice($parameters, -2))->toBe([['page', 'int', 1], ['perPage', 'int', 25]])
        ->and(count($parameters))->toBeLessThanOrEqual(3);

    if (count($parameters) === 3) {
        expect($parameters[0][1])->toStartWith('?')
            ->and($parameters[0][2])->toBeNull();
    }
})->with(paginatedResources(...));

it('takes the same filter as list() in lazy()', function (string $resource) {
    $list = describeParameters(new ReflectionMethod($resource, 'list'));

    expect(describeParameters(new ReflectionMethod($resource, 'lazy')))->toBe([
        ...array_slice($list, 0, -2),
        ['perPage', 'int', 100],
    ]);
})->with(paginatedResources(...));
