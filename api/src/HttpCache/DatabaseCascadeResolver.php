<?php

declare(strict_types=1);

namespace App\HttpCache;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;

/**
 * Finds the entities which the database deletes or updates on its own (onDelete: CASCADE or SET NULL)
 * when Doctrine deletes entities, as Doctrine does not know about them.
 *
 * @phpstan-type DatabaseCascade array{parentClass: class-string, childClass: class-string, property: string, deletes: bool, ormCascade: bool}
 */
class DatabaseCascadeResolver {
    /** @var null|list<DatabaseCascade> */
    private ?array $cascades = null;

    public function __construct(private readonly EntityManagerInterface $em) {}

    /**
     * @param object[] $deletedEntities the entities Doctrine deletes in the current flush
     *
     * @return array{deleted: list<object>, nulled: list<object>} the entities the database deletes,
     *                                                            and those whose foreign key it sets to null
     */
    public function resolve(array $deletedEntities): array {
        $uow = $this->em->getUnitOfWork();
        $deleted = [];
        $nulled = [];

        $level = array_values($deletedEntities);
        $isDeletedByDatabase = false;
        while ([] !== $level) {
            $nextLevel = [];
            foreach ($this->getCascades() as $cascade) {
                // Doctrine deletes these children itself, unless their parent is deleted by the database
                if ($cascade['ormCascade'] && !$isDeletedByDatabase) {
                    continue;
                }

                $parents = array_values(array_filter($level, fn (object $entity) => $entity instanceof $cascade['parentClass']));
                if ([] === $parents) {
                    continue;
                }

                foreach ($this->findChildren($cascade, $parents) as $child) {
                    $id = spl_object_id($child);
                    if (isset($deleted[$id]) || $uow->isScheduledForDelete($child)) {
                        continue;
                    }
                    if ($cascade['deletes']) {
                        $deleted[$id] = $child;
                        $nextLevel[] = $child;
                    } else {
                        $nulled[$id] = $child;
                    }
                }
            }
            $level = $nextLevel;
            $isDeletedByDatabase = true;
        }

        return [
            'deleted' => array_values($deleted),
            'nulled' => array_values(array_diff_key($nulled, $deleted)),
        ];
    }

    /**
     * @param DatabaseCascade $cascade
     * @param list<object>    $parents
     *
     * @return list<object>
     */
    private function findChildren(array $cascade, array $parents): array {
        return $this->em->createQueryBuilder()
            ->select('child')
            ->from($cascade['childClass'], 'child')
            ->where("child.{$cascade['property']} IN (:parents)")
            ->setParameter('parents', $parents)
            ->getQuery()
            ->getResult()
        ;
    }

    /**
     * @return list<DatabaseCascade>
     */
    private function getCascades(): array {
        if (null !== $this->cascades) {
            return $this->cascades;
        }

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

                $cascades[] = [
                    'parentClass' => $mapping->targetEntity,
                    'childClass' => $metadata->getName(),
                    'property' => $property,
                    'deletes' => 'cascade' === $onDelete,
                    'ormCascade' => null !== $mapping->inversedBy
                        && $this->em->getClassMetadata($mapping->targetEntity)->getAssociationMapping($mapping->inversedBy)->isCascadeRemove(),
                ];
            }
        }

        return $this->cascades = $cascades;
    }
}
