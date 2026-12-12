<?php

namespace App\Entity\ContentNode;

use ApiPlatform\Doctrine\Orm\Filter\IriFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Doctrine\Filter\ContentNodeCampFilter;
use App\Doctrine\Filter\ContentNodeIsRootFilter;
use App\Doctrine\Filter\ContentNodePeriodFilter;
use App\Entity\ContentNode;
use App\Entity\MaterialItem;
use App\Repository\MaterialNodeRepository;
use App\State\ContentNode\ContentNodePersistProcessor;
use App\Util\EntityMap;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    operations: [
        new Get(
            security: 'is_granted("CAMP_COLLABORATOR", object) or
                       is_granted("CAMP_IS_PUBLIC", object)'
        ),
        new Patch(
            denormalizationContext: ['groups' => ['write', 'update']],
            security: 'is_granted("CAMP_MEMBER", object) or is_granted("CAMP_MANAGER", object)',
            validationContext: ['groups' => ['Default', 'update']],
            processor: ContentNodePersistProcessor::class
        ),
        new Delete(
            security: '(is_granted("CAMP_MEMBER", object) or is_granted("CAMP_MANAGER", object)) and object.parent !== null'
        ),
        new GetCollection(
            security: 'is_authenticated()',
            parameters: [
                'contentType' => new QueryParameter(filter: new IriFilter()),
                'root' => new QueryParameter(filter: new IriFilter()),
                'camp' => new QueryParameter(filter: ContentNodeCampFilter::class),
                'period' => new QueryParameter(filter: ContentNodePeriodFilter::class),
                'isRoot' => new QueryParameter(filter: new ContentNodeIsRootFilter()),
            ],
            extraProperties: [
                'scoping_filters' => ['root', 'camp', 'period'],
            ]
        ),
        new Post(
            denormalizationContext: ['groups' => ['write', 'create']],
            securityPostDenormalize: 'is_granted("CAMP_MEMBER", object) or is_granted("CAMP_MANAGER", object) or object.parent === null',
            validationContext: ['groups' => ['Default', 'create']],
            processor: ContentNodePersistProcessor::class
        ),
    ],
    routePrefix: '/content_node',
    normalizationContext: ['groups' => ['read']],
    denormalizationContext: ['groups' => ['write']],
)]
#[ORM\Entity(repositoryClass: MaterialNodeRepository::class)]
class MaterialNode extends ContentNode {
    #[ApiProperty(readableLink: true, writableLink: false, uriTemplate: MaterialItem::MATERIALNODE_SUBRESOURCE_URI_TEMPLATE)]
    #[Groups(['read'])]
    #[ORM\OneToMany(targetEntity: MaterialItem::class, mappedBy: 'materialNode', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['article' => \SortDirection::Ascending, 'createTime' => \SortDirection::Ascending])]
    public Collection $materialItems;

    public function __construct() {
        parent::__construct();
        $this->materialItems = new ArrayCollection();
    }

    /**
     * Holds the actual data of the content node
     * (overridden from abstract class in order to add specific validation).
     */
    #[ApiProperty(example: null)]
    #[Groups(['read', 'write'])]
    #[Assert\IsNull]
    #[\Override]
    public function getData(): ?array {
        return $this->data;
    }

    /**
     * @return MaterialItem[]
     */
    public function getMaterialItems(): array {
        return $this->materialItems->getValues();
    }

    public function addMaterialItem(MaterialItem $materialItem): self {
        if (!$this->materialItems->contains($materialItem)) {
            $this->materialItems->add($materialItem);
            $materialItem->materialNode = $this;
        }

        return $this;
    }

    public function removeMaterialItem(MaterialItem $materialItem): self {
        if ($this->materialItems->removeElement($materialItem)) {
            if ($materialItem->materialNode === $this) {
                $materialItem->materialNode = null;
            }
        }

        return $this;
    }

    /**
     * @param MaterialNode $prototype
     * @param EntityMap    $entityMap
     */
    #[\Override]
    public function copyFromPrototype($prototype, $entityMap): void {
        parent::copyFromPrototype($prototype, $entityMap);

        // copy all material items
        foreach ($prototype->materialItems as $itemPrototype) {
            $materialItem = new MaterialItem();
            $this->addMaterialItem($materialItem);

            $materialItem->copyFromPrototype($itemPrototype, $entityMap);
        }
    }
}
