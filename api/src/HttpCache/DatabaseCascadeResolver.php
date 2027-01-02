<?php

declare(strict_types=1);

namespace App\HttpCache;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Finds the entities which the database deletes or updates on its own (onDelete: CASCADE or SET NULL)
 * when Doctrine deletes entities, as Doctrine does not know about them.
 */
class DatabaseCascadeResolver {
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DatabaseCascadeMetadata $databaseCascadeMetadata,
    ) {}

    /**
     * @param object[] $deletedByDoctrine the entities Doctrine deletes in the current flush
     *
     * @return array{deleted: list<object>, unlinked: list<object>} the entities the database deletes,
     *                                                              and those whose foreign key it sets to null
     */
    public function findAffectedEntities(array $deletedByDoctrine): array {
        if ([] === $deletedByDoctrine) {
            return ['deleted' => [], 'unlinked' => []];
        }

        $cascades = $this->databaseCascadeMetadata->getCascades();
        $cascadesNotHandledByDoctrine = array_filter($cascades, fn (DatabaseCascade $cascade) => !$cascade->handledByDoctrine);

        ['deleted' => $deleted, 'unlinked' => $unlinked] = $this->findDirectlyAffectedEntities($deletedByDoctrine, $cascadesNotHandledByDoctrine);

        $parentsToCheck = $deleted;
        while ([] !== $parentsToCheck) {
            $affected = $this->findDirectlyAffectedEntities($parentsToCheck, $cascades);
            $parentsToCheck = array_diff_key($affected['deleted'], $deleted);
            $deleted += $affected['deleted'];
            $unlinked += $affected['unlinked'];
        }

        return [
            'deleted' => array_values($deleted),
            'unlinked' => array_values(array_diff_key($unlinked, $deleted)),
        ];
    }

    /**
     * @param object[]          $parents
     * @param DatabaseCascade[] $cascades
     *
     * @return array{deleted: array<int, object>, unlinked: array<int, object>} direct children of the parents, by object id
     */
    private function findDirectlyAffectedEntities(array $parents, array $cascades): array {
        $uow = $this->em->getUnitOfWork();
        $deleted = [];
        $unlinked = [];

        foreach ($cascades as $cascade) {
            $matchingParents = array_values(array_filter($parents, fn (object $entity) => $entity instanceof $cascade->parentClass));
            if ([] === $matchingParents) {
                continue;
            }

            foreach ($this->findChildren($cascade, $matchingParents) as $child) {
                if ($uow->isScheduledForDelete($child)) {
                    continue;
                }
                if ($cascade->deletesChild) {
                    $deleted[spl_object_id($child)] = $child;
                } else {
                    $unlinked[spl_object_id($child)] = $child;
                }
            }
        }

        return ['deleted' => $deleted, 'unlinked' => $unlinked];
    }

    /**
     * @param list<object> $parents
     *
     * @return list<object>
     */
    private function findChildren(DatabaseCascade $cascade, array $parents): array {
        return $this->em->createQueryBuilder()
            ->select('child')
            ->from($cascade->childClass, 'child')
            ->where("child.{$cascade->parentProperty} IN (:parents)")
            ->setParameter('parents', $parents)
            ->getQuery()
            ->getResult()
        ;
    }
}
