<?php

/*
 * This file was originally copied from api-platform/core, but modified to implement our own cache tag logic.
 *
 * For original author and license information see upstream file.
 *
 * Upstream file (main branch):               https://github.com/api-platform/core/blob/main/src/Symfony/Doctrine/EventListener/PurgeHttpCacheListener.php
 * Upstream file (last synchronized version): https://github.com/api-platform/core/blob/db299e9a170bbcf9fd1629641c63512265670563/src/Symfony/Doctrine/EventListener/PurgeHttpCacheListener.php
 * Last synchronized commit:                  2026-10-19 / db299e9a170bbcf9fd1629641c63512265670563
 */

declare(strict_types=1);

namespace App\HttpCache;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Exception\RuntimeException;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use App\Entity\BaseEntity;
use App\Entity\HasId;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Mapping\AssociationMapping;
use Doctrine\ORM\Mapping\InverseSideMapping;
use Doctrine\ORM\Mapping\OwningSideMapping;
use Doctrine\ORM\PersistentCollection;
use FOS\HttpCacheBundle\CacheManager;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Purges responses containing modified entities from the proxy cache.
 */
final readonly class PurgeHttpCacheListener {
    public function __construct(
        private IriConverterInterface $iriConverter,
        private ResourceClassResolverInterface $resourceClassResolver,
        private PropertyAccessorInterface $propertyAccessor,
        private ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory,
        private CacheManager $cacheManager,
        private EntityManagerInterface $em,
        private RelationTagResolver $relationTagResolver,
        private DatabaseCascadeResolver $databaseCascadeResolver,
    ) {}

    /**
     * Collects tags from the previous and the current version of the updated entities to purge related documents.
     */
    public function preUpdate(PreUpdateEventArgs $eventArgs): void {
        $changeSet = $eventArgs->getEntityChangeSet();
        $objectManager = $eventArgs->getObjectManager();
        $associationMappings = $objectManager->getClassMetadata($eventArgs->getObject()::class)->getAssociationMappings();

        foreach ($changeSet as $key => $value) {
            if (!isset($associationMappings[$key])) {
                continue;
            }
            $relatedProperty = $this->getRelatedProperty($associationMappings[$key]);
            if (!$relatedProperty) {
                continue;
            }

            $this->addTagsFor($value[0], $relatedProperty);
            $this->addTagsFor($value[1], $relatedProperty);
        }
    }

    /**
     * Collects tags from inserted, updated and deleted entities, including relations.
     */
    public function onFlush(): void {
        $uow = $this->em->getUnitOfWork();

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $this->gatherResourceTags($entity);
            $this->gatherRelationTags($entity);
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $originalEntity = $this->getOriginalEntity($entity);
            $this->addTagForItem($entity);
            $this->gatherResourceTags($entity, $originalEntity);
        }

        $deletions = $uow->getScheduledEntityDeletions();
        foreach ($deletions as $entity) {
            $originalEntity = $this->getOriginalEntity($entity);
            $this->addTagForItem($originalEntity);
            $this->gatherResourceTags($originalEntity);
            $this->gatherRelationTags($originalEntity);
        }

        $affectedByDatabase = $this->databaseCascadeResolver->findAffectedEntities($deletions);
        foreach ($affectedByDatabase['deleted'] as $entity) {
            $this->addTagForItem($entity);
            $this->gatherResourceTags($entity);
            $this->gatherRelationTags($entity);
        }
        foreach ($affectedByDatabase['unlinked'] as $entity) {
            $this->addTagForItem($entity);
            $this->gatherResourceTags($entity);
        }

        // trigger cache purges for changes on many-to-many relations
        // for some reason, changes to Many-To-Many relations are not included in the preUpdate changeSet
        foreach ($uow->getScheduledCollectionUpdates() as $collection) {
            $this->addTagsForManyToManyRelations($collection, $collection->getInsertDiff());
            $this->addTagsForManyToManyRelations($collection, $collection->getDeleteDiff());
        }
        foreach ($uow->getScheduledCollectionDeletions() as $collection) {
            $this->addTagsForManyToManyRelations($collection, $collection->getDeleteDiff());
        }
    }

    /**
     * Purges tags collected during this request, and clears the tag list.
     */
    public function postFlush(): void {
        $this->cacheManager->flush();
    }

    private function addTagsForManyToManyRelations($collection, $entities) {
        $associationMapping = $collection->getMapping();

        if (!$associationMapping->isManyToMany()) {
            return;
        }

        foreach ($entities as $entity) {
            $relatedProperty = $this->getRelatedProperty($associationMapping);
            if (!$relatedProperty) {
                continue;
            }

            $this->addTagForItem($entity, $relatedProperty);
        }
    }

    /**
     * Name of the property on the other side of the association, if the association is bidirectional.
     */
    private function getRelatedProperty(AssociationMapping $associationMapping): ?string {
        if ($associationMapping instanceof InverseSideMapping) {
            return $associationMapping->mappedBy;
        }

        return $associationMapping instanceof OwningSideMapping ? $associationMapping->inversedBy : null;
    }

    /**
     * Computes the original state of the entity based on the current entity and on the changeset.
     */
    private function getOriginalEntity($entity) {
        $uow = $this->em->getUnitOfWork();
        $changeSet = $uow->getEntityChangeSet($entity);
        $classMetadata = $this->em->getClassMetadata($entity::class);

        $originalEntity = clone $entity;
        $this->em->detach($originalEntity);
        foreach ($changeSet as $key => $value) {
            $classMetadata->setFieldValue($originalEntity, $key, $value[0]);
        }

        return $originalEntity;
    }

    /**
     * Purges all collections (GetCollection operations), in which entity is listed on top level.
     *
     * If oldEntity is provided, purge is only done if the IRI of the collection has changed
     * (e.g. for updating period on a ScheduleEntry and the IRI changes from /periods/1/schedule_entries to /periods/2/schedule_entries)
     */
    private function gatherResourceTags(object $entity, ?object $oldEntity = null): void {
        $entityClass = $entity::class;
        if (!$this->resourceClassResolver->isResourceClass($entityClass)) {
            return;
        }

        $resourceClass = $this->resourceClassResolver->getResourceClass($entity);
        $this->gatherResourceTagsForClass($resourceClass, $entity, $oldEntity);

        // also purge parent classes (e.g. /content_nodes)
        $classMetadata = $this->em->getClassMetadata($entity::class);
        foreach ($classMetadata->parentClasses as $parentClass) {
            $this->gatherResourceTagsForClass($parentClass, $entity, $oldEntity);
        }
    }

    private function gatherResourceTagsForClass(string $resourceClass, object $entity, ?object $oldEntity = null): void {
        $resourceMetadataCollection = $this->resourceMetadataCollectionFactory->create($resourceClass);
        $resourceIterator = $resourceMetadataCollection->getIterator();
        while ($resourceIterator->valid()) {
            /** @var ApiResource $metadata */
            $metadata = $resourceIterator->current();

            foreach ($metadata->getOperations() ?? [] as $operation) {
                if ($operation instanceof GetCollection) {
                    $this->invalidateCollection($operation, $entity, $oldEntity);
                }
            }
            $resourceIterator->next();
        }
    }

    /**
     * Purges a single collection (GetCollection operation).
     *
     * If oldEntity is provided, purge is only done if the IRI of the collection has changed
     * (e.g. for updating period on a ScheduleEntry and the IRI changes from /periods/1/schedule_entries to /periods/2/schedule_entries)
     */
    private function invalidateCollection(GetCollection $operation, object $entity, ?object $oldEntity = null): void {
        $iri = '';
        $oldIri = '';

        if ($this->canGenerateIri($operation, $entity)) {
            try {
                $iri = $this->iriConverter->getIriFromResource($entity, UrlGeneratorInterface::ABS_PATH, $operation);
            } catch (InvalidArgumentException $e) {
                // InvalidArgumentException is thrown for cases where uri parameters cannot determined automatically
                // (for example for the folowing route '/content_node/checklist_nodes/{checklistNodeId}/checklist_items{._format}')
                // if such routes should be cached, custom logic is needed to purge the correct IRIs
            }
        }
        if ($oldEntity && $this->canGenerateIri($operation, $oldEntity)) {
            try {
                $oldIri = $this->iriConverter->getIriFromResource($oldEntity, UrlGeneratorInterface::ABS_PATH, $operation);
            } catch (InvalidArgumentException $e) {
                // InvalidArgumentException is thrown for cases where uri parameters cannot determined automatically
                // (for example for the folowing route '/content_node/checklist_nodes/{checklistNodeId}/checklist_items{._format}')
                // if such routes should be cached, custom logic is needed to purge the correct IRIs
            }
        }
        if ($iri !== $oldIri) {
            if ($iri) {
                $this->cacheManager->invalidateTags([$iri]);
            }
            if ($oldIri) {
                $this->cacheManager->invalidateTags([$oldIri]);
            }
        }
    }

    /**
     * Invalidate all relation tags of foreign objects ($relatedObject), in which $entity appears.
     */
    private function gatherRelationTags(object $entity): void {
        $associationMappings = $this->em->getClassMetadata($entity::class)->getAssociationMappings();

        foreach ($associationMappings as $property => $associationMapping) {
            if (!$this->resourceClassResolver->isResourceClass($associationMapping->targetEntity)) {
                continue;
            }

            $relatedProperty = $this->getRelatedProperty($associationMapping);
            if (!$relatedProperty) {
                continue;
            }

            if (!$this->relationTagResolver->shouldTagProperty($associationMapping->targetEntity, $relatedProperty)) {
                continue;
            }

            if (!$this->propertyAccessor->isReadable($entity, $property)) {
                continue;
            }
            $relatedObject = $this->propertyAccessor->getValue($entity, $property);
            if ($relatedObject === $entity) {
                continue;
            }

            $this->addTagsFor(
                $relatedObject,
                $relatedProperty
            );
        }
    }

    private function addTagsFor(mixed $value, ?string $property = null): void {
        if (!$value || \is_scalar($value)) {
            return;
        }

        if (!is_iterable($value)) {
            $this->addTagForItem($value, $property);

            return;
        }

        if ($value instanceof PersistentCollection) {
            $value = clone $value;
        }

        foreach ($value as $v) {
            $this->addTagForItem($v, $property);
        }
    }

    private function addTagForItem(mixed $value, ?string $property = null): void {
        if (!$this->resourceClassResolver->isResourceClass($value::class)) {
            return;
        }

        try {
            if ($value instanceof BaseEntity) {
                $iri = $value->getId();
            } else {
                $iri = $this->iriConverter->getIriFromResource($value);
            }
            if ($iri && $property) {
                $iri = $this->relationTagResolver->createRelationTag($iri, $value::class, $property);
            }
            if ($iri) {
                $this->cacheManager->invalidateTags([$iri]);
            }
        } catch (InvalidArgumentException|RuntimeException) {
        }
    }

    private function canGenerateIri(GetCollection $operation, object $entity) {
        if (is_iterable($operation->getUriVariables())) {
            // UriVariable is Link, toProperty is set, fromClass is a entity
            foreach ($operation->getUriVariables() as $uriVariable) {
                if (is_a($uriVariable, Link::class)
                    && is_string($uriVariable->getToProperty())
                    && is_a($uriVariable->getFromClass(), HasId::class, true)
                ) {
                    // value of toProperty is NULL; Read of its ID will throw Exception
                    // -> invalid
                    if (null == $entity->{$uriVariable->getToProperty()}) {
                        return false;
                    }
                }
            }
        }

        return true;
    }
}
