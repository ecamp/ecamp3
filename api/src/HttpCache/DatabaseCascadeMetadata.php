<?php

declare(strict_types=1);

namespace App\HttpCache;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;

/**
 * Reads the database cascades (onDelete: CASCADE or SET NULL) from the Doctrine mapping.
 */
class DatabaseCascadeMetadata {
    /** @var null|list<DatabaseCascade> */
    private ?array $cascades = null;

    public function __construct(private readonly EntityManagerInterface $em) {}

    /**
     * @return list<DatabaseCascade>
     */
    public function getCascades(): array {
        return $this->cascades ??= $this->readCascades();
    }

    /**
     * @return list<DatabaseCascade>
     */
    private function readCascades(): array {
        $cascades = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->getAssociationMappings() as $property => $mapping) {
                if (!$mapping instanceof ToOneOwningSideMapping || null !== $mapping->inherited) {
                    continue;
                }

                $onDelete = strtolower($mapping->joinColumns[0]->onDelete ?? '');
                if (!in_array($onDelete, ['cascade', 'set null'], true)) {
                    continue;
                }

                $cascades[] = new DatabaseCascade(
                    parentClass: $mapping->targetEntity,
                    childClass: $metadata->getName(),
                    parentProperty: $property,
                    deletesChild: 'cascade' === $onDelete,
                    handledByDoctrine: $this->isCascadeRemove($mapping),
                );
            }
        }

        return $cascades;
    }

    private function isCascadeRemove(ToOneOwningSideMapping $mapping): bool {
        return null !== $mapping->inversedBy
            && $this->em->getClassMetadata($mapping->targetEntity)->getAssociationMapping($mapping->inversedBy)->isCascadeRemove();
    }
}
