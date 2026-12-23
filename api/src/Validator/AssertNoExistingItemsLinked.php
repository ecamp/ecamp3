<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Validates that a writable to-many relation contains only newly created entries,
 * and rejects entries that reference an already existing resource by IRI.
 */
#[\Attribute]
class AssertNoExistingItemsLinked extends Constraint {
    public const EXISTING_ITEM_LINKED_ERROR = 'EXISTING_ITEM_LINKED_ERROR';

    public function __construct(
        public readonly string $message = 'Linking an existing entry is not allowed here; only new entries may be created.',
        ?array $groups = null,
        mixed $payload = null
    ) {
        parent::__construct(null, $groups, $payload);
    }
}
