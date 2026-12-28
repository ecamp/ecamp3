<?php

declare(strict_types=1);

namespace App\Doctrine;

use App\Entity\CampCollaboration;
use Doctrine\ORM\QueryBuilder;

trait FiltersByEstablishedCollaborator {
    /**
     * Limits the query to camps in which the collaborator has an established collaboration.
     */
    private function filterByEstablishedCollaborator(QueryBuilder $queryBuilder, object $collaborator, string $campAlias): void {
        $campsQry = $queryBuilder->getEntityManager()->createQueryBuilder();
        $campsQry->select('identity(cc.camp)');
        $campsQry->from(CampCollaboration::class, 'cc');
        $campsQry->andWhere('cc.user = :collaborator');
        $campsQry->andWhere('cc.status = :status_established');

        $queryBuilder->andWhere($queryBuilder->expr()->in($campAlias, $campsQry->getDQL()));
        $queryBuilder->setParameter('collaborator', $collaborator);
        $queryBuilder->setParameter('status_established', CampCollaboration::STATUS_ESTABLISHED);
    }
}
