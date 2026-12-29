<?php

declare(strict_types=1);

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\State\LinksHandlerInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use App\Entity\User;
use App\HttpCache\CacheTag;
use App\HttpCache\ResponseTagger;
use Doctrine\ORM\QueryBuilder;

/**
 * Limits camps to those in which the user of the uri variable "userId" is an established collaborator.
 */
final readonly class UserCampsLinksHandler implements LinksHandlerInterface {
    use FiltersByEstablishedCollaborator;

    public function __construct(private ResponseTagger $responseTagger) {}

    public function handleLinks(QueryBuilder $queryBuilder, array $uriVariables, QueryNameGeneratorInterface $queryNameGenerator, array $context): void {
        $collaborator = $queryBuilder->getEntityManager()->getReference(User::class, $uriVariables['userId']);

        $this->filterByEstablishedCollaborator($queryBuilder, $collaborator, $queryBuilder->getRootAliases()[0]);

        $this->responseTagger->addTags([CacheTag::forCustomTag($collaborator, User::CAMPS_CACHE_TAG)]);
    }
}
