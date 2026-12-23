<?php

namespace App\Doctrine\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Operation;
use App\Doctrine\FiltersByEstablishedCollaborator;
use App\Entity\BelongsToCampInterface;
use App\Entity\Camp;
use App\Util\QueryBuilderHelper;
use Doctrine\ORM\QueryBuilder;

final class CampCollaboratorFilter implements FilterInterface {
    use BackwardCompatibleFilterDescriptionTrait;
    use FiltersByEstablishedCollaborator;

    public function __construct(private readonly IriConverterInterface $iriConverter) {}

    public function apply(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $parameter = $context['parameter'];
        $value = $parameter->getValue();

        if (!is_a($resourceClass, BelongsToCampInterface::class, true)) {
            throw new \Exception("CampCollaboratorFilter can only be applied to entities which implement BelongsToCampInterface (received: {$resourceClass}).");
        }

        $campAlias = Camp::class === $resourceClass
            ? $queryBuilder->getRootAliases()[0]
            : QueryBuilderHelper::findOrAddInnerRootJoinAlias($queryBuilder, $queryNameGenerator, 'camp');

        // load user from query parameter value
        $collaborator = $this->iriConverter->getResourceFromIri($value);

        $this->filterByEstablishedCollaborator($queryBuilder, $collaborator, $campAlias);
    }
}
