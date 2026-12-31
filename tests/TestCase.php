<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Szabrob\LaravelBillingo\Billingo;
use Szabrob\LaravelBillingo\BillingoServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            LaravelDataServiceProvider::class,
            BillingoServiceProvider::class,
        ];
    }

    protected function tearDown(): void
    {
        Billingo::handleUnknownEnumValuesUsing(null);

        parent::tearDown();
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('laravel-billingo.api_key', 'test-api-key');
    }
}
