<?php

declare(strict_types=1);

namespace App\HttpCache;

/**
 * A foreign key with which the database deletes or unlinks the child on its own, when the parent is deleted.
 */
final readonly class DatabaseCascade {
    /**
     * @param class-string $parentClass
     * @param class-string $childClass
     * @param string       $parentProperty    property of the child which refers to the parent
     * @param bool         $deletesChild      false if only the foreign key is set to null
     * @param bool         $handledByDoctrine whether Doctrine also deletes the child when it deletes the parent
     */
    public function __construct(
        public string $parentClass,
        public string $childClass,
        public string $parentProperty,
        public bool $deletesChild,
        public bool $handledByDoctrine,
    ) {}
}
