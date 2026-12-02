<?php

namespace App\Doctrine\Filter;

use ApiPlatform\Doctrine\Common\Filter\OpenApiFilterTrait;
use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\OpenApiParameterFilterInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\ParameterProviderFilterInterface;
use ApiPlatform\State\ParameterProvider\IriConverterParameterProvider;
use Doctrine\ORM\QueryBuilder;

/**
 * Filters profiles by the IRI of their user. IriFilter does not support the inverse side of a one-to-one association.
 */
final class ProfileUserFilter implements FilterInterface, OpenApiParameterFilterInterface, ParameterProviderFilterInterface {
    use BackwardCompatibleFilterDescriptionTrait;
    use OpenApiFilterTrait;

    public static function getParameterProvider(): string {
        return IriConverterParameterProvider::class;
    }

    public function apply(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $rootAlias = $queryBuilder->getRootAliases()[0];
        $userAlias = $queryNameGenerator->generateJoinAlias('user');
        $parameterName = $queryNameGenerator->generateParameterName('user');

        $queryBuilder->join("{$rootAlias}.user", $userAlias);
        $queryBuilder->andWhere($queryBuilder->expr()->in($userAlias, ":{$parameterName}"));
        $queryBuilder->setParameter($parameterName, $context['parameter']->getValue());
    }
}
