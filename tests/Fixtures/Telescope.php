<?php

declare(strict_types=1);

namespace Laravel\Telescope;

/**
 * A stand-in for laravel/telescope, which is not installed in the package tests.
 * hideRequestHeaders() merges the headers like the real one.
 */
class Telescope
{
    /**
     * @var list<string>
     */
    public static array $hiddenRequestHeaders = ['authorization', 'php-auth-pw'];

    /**
     * @param  list<string>  $headers
     */
    public static function hideRequestHeaders(array $headers): static
    {
        static::$hiddenRequestHeaders = array_values(array_unique(array_merge(static::$hiddenRequestHeaders, $headers)));

        return new static;
    }
}
