<?php

declare(strict_types=1);

namespace Szabrob\LaravelBillingo\Attributes;

use Attribute;

/**
 * Marks a property that Billingo only returns (readOnly in the API spec), such as the ID.
 * It is read from responses but left out of request payloads.
 *
 * @internal
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class ResponseOnly {}
