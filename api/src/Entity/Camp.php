<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\State\Options;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Doctrine\Filter\CampCollaboratorFilter;
use App\Doctrine\Filter\IsTrueFilter;
use App\Doctrine\UserCampsLinksHandler;
use App\InputFilter;
use App\Repository\CampRepository;
use App\Serializer\Normalizer\RelatedCollectionLink;
use App\Service\Hitobito\HitobitoProvider;
use App\State\CampCreateProcessor;
use App\State\CampRemoveProcessor;
use App\State\CampUpdateProcessor;
use App\Util\EntityMap;
use App\Validator\AssertContainsAtLeastOneManager;
use App\Validator\AssertNoExistingItemsLinked;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The main entity that eCamp is designed to manage. Contains programme which may be
 * distributed across multiple time periods.
 */
#[ApiResource(
    operations: [
        new Get(
            normalizationContext: self::ITEM_NORMALIZATION_CONTEXT,
            security: 'is_granted("CAMP_COLLABORATOR", object) or
                       is_granted("CAMP_IS_PUBLIC", object)',
        ),
        new Patch(
            normalizationContext: self::ITEM_NORMALIZATION_CONTEXT,
            denormalizationContext: ['groups' => ['write', 'update']],
            security: 'is_granted("CAMP_MEMBER", object) or is_granted("CAMP_MANAGER", object)',
            processor: CampUpdateProcessor::class,
        ),
        new Delete(
            security: 'is_granted("CAMP_MANAGER", object)',
            processor: CampRemoveProcessor::class,
        ),
        new GetCollection(
            security: 'is_authenticated()',
            parameters: [
                'campCollaborator' => new QueryParameter(filter: CampCollaboratorFilter::class),
                'isPrototype' => new QueryParameter(filter: new IsTrueFilter()),
            ],
            extraProperties: [
                'scoping_filters' => ['campCollaborator', 'isPrototype'],
            ]
        ),
        new GetCollection(
            uriTemplate: self::USER_SUBRESOURCE_URI_TEMPLATE,
            uriVariables: [
                'userId' => new Link(
                    fromClass: User::class,
                    security: 'collaborator === user',
                    securityObjectName: 'collaborator',
                ),
            ],
            stateOptions: new Options(handleLinks: UserCampsLinksHandler::class),
            extraProperties: [
                'http_cache' => ['mode' => 'user'],
            ],
        ),
        new Post(
            normalizationContext: self::ITEM_NORMALIZATION_CONTEXT,
            denormalizationContext: ['groups' => ['write', 'create']],
            security: 'is_authenticated()',
            validationContext: ['groups' => ['Default', 'create', 'Camp:create']],
            processor: CampCreateProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['read']],
    denormalizationContext: ['groups' => ['write']],
    forceEager: false,
)]
#[ORM\Entity(repositoryClass: CampRepository::class)]
#[ORM\UniqueConstraint(name: 'hitobitoprovider_hitobitoeventid_unique', columns: ['hitobitoProvider', 'hitobitoEventId'])]
#[ORM\Index(columns: ['isPrototype'])]
#[ORM\Index(columns: ['isShared'])]
#[ORM\Index(columns: ['isPublic'])]
#[ORM\Index(columns: ['randomlyGenerated'])]
#[ORM\Index(columns: ['updateTime'])] // TODO unclear why this is necessary, but doctrine forgot about this index from BaseEntity...
class Camp extends BaseEntity implements BelongsToCampInterface, CopyFromPrototypeInterface {
    /** Custom cache tag on a camp for the numbers of all of its days. */
    public const string DAY_NUMBERS_CACHE_TAG = 'dayNumbers';

    public const USER_SUBRESOURCE_URI_TEMPLATE = '/users/{userId}/camps{._format}';

    public const ITEM_NORMALIZATION_CONTEXT = [
        'groups' => ['read', 'Camp:Periods', 'Period:Days', 'Camp:CampCollaborations', 'CampCollaboration:User'],
        'swagger_definition_name' => 'read',
    ];

    /**
     * The people working on planning and carrying out the camp. Only collaborators have access
     * to the camp's contents.
     */
    #[AssertContainsAtLeastOneManager(groups: ['update'])]
    #[ApiProperty(
        writable: false,
        example: '"/camps/1a2b3c4d/camp_collaborations"',
        uriTemplate: CampCollaboration::CAMP_SUBRESOURCE_URI_TEMPLATE
    )]
    #[SerializedName('campCollaborations')]
    #[Groups(['read'])]
    #[ORM\OneToMany(targetEntity: CampCollaboration::class, mappedBy: 'camp', orphanRemoval: true)]
    #[ORM\OrderBy(['status' => \SortDirection::Ascending, 'role' => \SortDirection::Ascending, 'createTime' => \SortDirection::Ascending])]
    public Collection $collaborations;

    /**
     * UserCamp Collections
     * Based von view_user_camps; lists all user who can see this camp.
     */
    #[ORM\OneToMany(targetEntity: UserCamp::class, mappedBy: 'camp')]
    public Collection $userCamps;

    /**
     * The time periods of the camp, there must be at least one. Periods in a camp may not
     * overlap. When creating a camp, the initial periods may be specified as nested payload,
     * but updating, adding or removing periods later should be done through the period
     * endpoints.
     */
    #[Assert\Valid]
    #[Assert\Count(min: 1, groups: ['create'])]
    #[Assert\Count(min: 2, minMessage: 'A camp must have at least one period.', groups: ['Period:delete'])]
    #[AssertNoExistingItemsLinked(groups: ['Camp:create'])]
    #[ApiProperty(
        writableLink: true,
        example: [['description' => 'Hauptlager', 'start' => '2022-01-01', 'end' => '2022-01-08']]
    )]
    #[Groups(['read', 'create'])]
    #[ORM\OneToMany(targetEntity: Period::class, mappedBy: 'camp', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['start' => \SortDirection::Ascending])]
    public Collection $periods;

    /**
     * Types of programme, such as sports activities or meal times.
     */
    #[ApiProperty(
        writable: false,
        example: '"/camp/1a2b3c4d/categories"',
        uriTemplate: Category::CAMP_SUBRESOURCE_URI_TEMPLATE
    )]
    #[Groups(['read'])]
    #[ORM\OneToMany(targetEntity: Category::class, mappedBy: 'camp', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['short' => \SortDirection::Ascending, 'createTime' => \SortDirection::Ascending])]
    public Collection $categories;

    /**
     * All the progress labels within this camp.
     */
    #[ApiProperty(
        writable: false,
        example: '"/camps/1a2b3c4d/activity_progress_labels"',
        uriTemplate: ActivityProgressLabel::CAMP_SUBRESOURCE_URI_TEMPLATE
    )]
    #[Groups(['read'])]
    #[ORM\OneToMany(targetEntity: ActivityProgressLabel::class, mappedBy: 'camp', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    public Collection $progressLabels;

    /**
     * All the programme that will be carried out during the camp. An activity may be carried out
     * multiple times in the same camp.
     */
    #[ApiProperty(
        writable: false,
        example: '/camps/1a2b3c4d/activities',
        uriTemplate: Activity::CAMP_SUBRESOURCE_URI_TEMPLATE
    )]
    #[Groups(['read'])]
    #[ORM\OneToMany(targetEntity: Activity::class, mappedBy: 'camp', orphanRemoval: true)]
    #[ORM\OrderBy(['title' => \SortDirection::Ascending, 'createTime' => \SortDirection::Ascending])]
    public Collection $activities;

    /**
     * Lists for collecting the required materials needed for carrying out the programme. Each collaborator
     * has a material list, and there may be more, such as shopping lists.
     */
    #[ApiProperty(writable: false, example: '["/material_lists/1a2b3c4d"]')]
    #[Groups(['read'])]
    #[ORM\OneToMany(targetEntity: MaterialList::class, mappedBy: 'camp', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['name' => \SortDirection::Ascending, 'createTime' => \SortDirection::Ascending])]
    public Collection $materialLists;

    /**
     * List of MaterialItems that belong to this Camp.
     */
    #[ORM\OneToMany(targetEntity: MaterialItem::class, mappedBy: 'camp', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['article' => \SortDirection::Ascending, 'createTime' => \SortDirection::Ascending])]
    public Collection $materialItems;

    /**
     * List of all Checklists of this Camp. Each Checklist is a List of ChecklistItems.
     */
    #[ApiProperty(writable: false, uriTemplate: Checklist::CAMP_SUBRESOURCE_URI_TEMPLATE)]
    #[Groups(['read'])]
    #[ORM\OneToMany(targetEntity: Checklist::class, mappedBy: 'camp', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['name' => \SortDirection::Ascending, 'createTime' => \SortDirection::Ascending])]
    public Collection $checklists;

    /**
     * List all CampRootContentNodes of this Camp;
     * Calculated by the View view_camp_root_content_node.
     */
    #[ORM\OneToMany(targetEntity: CampRootContentNode::class, mappedBy: 'camp')]
    public Collection $campRootContentNodes;

    /**
     * The id of the camp that was used as a template for creating this camp. Internal for now, is
     * not published through the API.
     */
    #[ORM\Column(type: 'string', length: 16, nullable: true)]
    public ?string $campPrototypeId = null;

    /**
     * The prototype camp that will be used as a template to create this camp. Only the ID
     * will be persisted.
     */
    #[ApiProperty(readable: false, example: '/camps/1a2b3c4d')]
    #[Groups(['create'])]
    public ?Camp $campPrototype = null;

    /**
     * Whether the programme of this camp is publicly available to anyone (including
     * personal data such as camp collaborations, personal material lists,
     * responsibilities and comments).
     */
    #[Assert\Type('bool')]
    #[ApiProperty(example: true)]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'boolean', nullable: false, options: ['default' => false])]
    public bool $isShared = false;

    /**
     * Date and time when the camp was last set to be shared publicly.
     */
    #[ApiProperty(example: '2025-10-01T00:00:00+00:00', openapiContext: ['format' => 'date-time'])]
    #[Groups(['read'])]
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $sharedSince = null;

    /**
     * The person who last set the camp to be shared publicly.
     */
    #[Assert\DisableAutoMapping]
    #[ApiProperty(writable: false)]
    #[Groups(['read'])]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    public ?User $sharedBy = null;

    /**
     * Whether this camp may serve as a template for creating other camps.
     */
    #[Assert\Type('bool')]
    #[Assert\DisableAutoMapping]
    #[ApiProperty(writable: false, example: true)]
    #[Groups(['read'])]
    #[ORM\Column(type: 'boolean')]
    public bool $isPrototype = false;

    /**
     * Automatically set to the value (isShared || isPrototype). Used for more efficient
     * database filtering operations, since OR queries are very expensive to compute.
     * This is only used in the database, and therefore not available on the API.
     */
    #[ORM\Column(type: 'boolean', nullable: false, options: ['default' => false])]
    public bool $isPublic = false;

    /**
     * Whether this camp was created by the data generator command. Internal flag,
     * not published through the API. Used to easily identify and clean generated camps.
     */
    #[ApiProperty(readable: false, writable: false)]
    #[ORM\Column(type: 'boolean', nullable: false, options: ['default' => false])]
    public bool $randomlyGenerated = false;

    /**
     * An optional short title for the camp. Can be used in the UI where space is tight. If
     * not present, frontends may auto-shorten the title if the shortTitle is not set.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 32)]
    #[ApiProperty(example: 'SoLa 2022')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $shortTitle = null;

    /**
     * The full title of the camp. Used for identifying the camp in lists of camps, so
     * this should include all necessary information to distinguish this camp from
     * other camps that the collaborators are part of.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\NotBlank]
    #[Assert\Length(max: 32)]
    #[ApiProperty(example: 'Abteilungs-Sommerlager 2022')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text')]
    public string $title;

    /**
     * The thematic topic (if any) of the camp's programme and storyline.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 128)]
    #[ApiProperty(example: 'Piraten')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $motto = null;

    /**
     * A textual description of the location of the camp.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 128)]
    #[ApiProperty(example: 'Wiese hinter der alten Mühle')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $addressName = null;

    /**
     * The street name and number (if any) of the location of the camp.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 128)]
    #[ApiProperty(example: 'Schönriedweg 23')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $addressStreet = null;

    /**
     * The zipcode of the location of the camp.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 128)]
    #[ApiProperty(example: '1234')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $addressZipcode = null;

    /**
     * The name of the town where the camp will take place.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 128)]
    #[ApiProperty(example: 'Hintertüpfingen')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $addressCity = null;

    /**
     * The name of the organization which plans and carries out the camp, required on
     * picassos of Y+S camps: Organisator (Name der Jugendorganisation) / Organisateur (nom
     * de l’organisation de jeunesse) / Organizzatore (nome dell’organizzazione giovanile).
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 64)]
    #[ApiProperty(example: 'Pfadi Luftig')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $organizer = null;

    /**
     * Rough categorization of the camp (house, tent, traveling, summer, autumn), required
     * on picassos of Y+S camps: Lagerart (Haus-, Zelt-, Unterwegslager, Sommer-,
     * Herbstlager) / Forme de camp (camp sous toit, camp sous tente, camp itinérant, camp
     * d’été, camp d’automne) / Tipo di campo (campo sotto tetto, in tenda, itinerante,
     * estivo, autunnale).
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 64)]
    #[ApiProperty(example: 'Zeltlager')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $kind = null;

    /**
     * The name of the Y+S coach who is in charge of the camp, required on picassos of Y+S
     * camps: Name des J+S-Coachs / Nom du coach J+S / Nome del coach G+S.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 64)]
    #[ApiProperty(example: 'Albert Anderegg')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $coachName = null;

    /**
     * The official course number, identifying this course, required on picassos of youth
     * organization courses: Kursnummer / Le numéro du cours / Numero di corso.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 64)]
    #[ApiProperty(example: 'PBS AG 123-23')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $courseNumber = null;

    /**
     * The official name for the type of this course, required on picassos of youth
     * organization courses: Kursbezeichnung (bei J+S Kurs: J+S Bezeichnung) / Description
     * (cours de base, d’animation, etc.) / Nome del corso (in caso di corso G+S: tipo di
     * corso G+S).
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 64)]
    #[ApiProperty(example: 'PBS AG 123-23')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $courseKind = null;

    /**
     * The name of the training advisor who is in charge of the course, required on picassos
     * of youth organization courses: Bürgerlicher Name von LKB / Le nom d’origine du CàF /
     * Cognome e nome (non totem) del CaF.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 64)]
    #[ApiProperty(example: 'Albert Anderegg')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $trainingAdvisorName = null;

    /**
     * Whether the Y+S logo should be printed on the picasso of this camp, required for Y+S
     * courses: J+S-Logo (bei J+S-Kurs) / Le logo J+S (pour des cours J+S) / Logo G+S
     * (solamente per corsi G+S).
     */
    #[ApiProperty(default: null, example: true)]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    public bool $printYSLogoOnPicasso = false;

    /**
     * The Hitobito provider (such as MiData) this camp was created from, if any.
     * May only be set when creating a camp, and only together with hitobitoEventId.
     */
    #[Assert\Expression(
        '(this.hitobitoProvider == null) == (this.hitobitoEventId == null)',
        message: 'hitobitoProvider and hitobitoEventId must be set together.',
        groups: ['create']
    )]
    #[Assert\Expression(
        'value == null or value.isSupported()',
        message: 'This Hitobito provider is not supported.',
        groups: ['create']
    )]
    #[ApiProperty(example: HitobitoProvider::PBSMIDATA->value)]
    #[Groups(['read', 'create'])]
    #[ORM\Column(type: 'string', length: 16, nullable: true, enumType: HitobitoProvider::class)]
    public ?HitobitoProvider $hitobitoProvider = null;

    /**
     * The id of the corresponding event in Hitobito, if this camp was created from one.
     * May only be set when creating a camp, and only together with hitobitoProvider.
     */
    #[InputFilter\Trim]
    #[Assert\Length(max: 255)]
    #[ApiProperty(example: '1234')]
    #[Groups(['read', 'create'])]
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    public ?string $hitobitoEventId = null;

    /**
     * The person that created the camp. This value never changes, even when the person
     * leaves the camp.
     */
    #[Assert\DisableAutoMapping]
    #[ApiProperty(writable: false)]
    #[Groups(['read'])]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    public ?User $creator = null;

    /**
     * The single person currently in charge of managing the camp. If this person leaves
     * the camp, another collaborator must be appointed as owner.
     */
    #[Assert\DisableAutoMapping]
    #[ApiProperty(readable: false, writable: false)]
    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'ownedCamps')]
    #[ORM\JoinColumn(nullable: false)]
    public ?User $owner = null;

    /**
     * All comments of the camp.
     */
    #[ApiProperty(readable: false, writable: false)]
    #[ORM\OneToMany(targetEntity: Comment::class, mappedBy: 'camp', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createTime' => \SortDirection::Ascending])]
    public Collection $comments;

    public function __construct() {
        parent::__construct();
        $this->collaborations = new ArrayCollection();
        $this->userCamps = new ArrayCollection();
        $this->periods = new ArrayCollection();
        $this->categories = new ArrayCollection();
        $this->progressLabels = new ArrayCollection();
        $this->activities = new ArrayCollection();
        $this->materialLists = new ArrayCollection();
        $this->materialItems = new ArrayCollection();
        $this->checklists = new ArrayCollection();
        $this->campRootContentNodes = new ArrayCollection();
        $this->comments = new ArrayCollection();
    }

    /**
     * @return Period[]
     */
    #[ApiProperty(readableLink: true)]
    #[SerializedName('periods')]
    #[Groups(['Camp:Periods'])]
    public function getEmbeddedPeriods(): array {
        return $this->periods->getValues();
    }

    #[ApiProperty(readable: false)]
    public function getCamp(): ?Camp {
        return $this;
    }

    /**
     * @return CampCollaboration[]
     */
    public function getCampCollaborations(): array {
        return [];
    }

    /**
     * The people working on planning and carrying out the camp. Only collaborators have access
     * to the camp's contents.
     *
     * @return CampCollaboration[]
     */
    #[ApiProperty(writable: false, readableLink: true, uriTemplate: CampCollaboration::CAMP_SUBRESOURCE_URI_TEMPLATE)]
    #[SerializedName('campCollaborations')]
    #[Groups('Camp:CampCollaborations')]
    public function getEmbeddedCampCollaborations(): array {
        return $this->collaborations->getValues();
    }

    public function addCampCollaboration(CampCollaboration $collaboration): self {
        if (!$this->collaborations->contains($collaboration)) {
            $this->collaborations[] = $collaboration;
            $collaboration->camp = $this;
        }

        return $this;
    }

    public function removeCampCollaboration(CampCollaboration $collaboration): self {
        if ($this->collaborations->removeElement($collaboration)) {
            if ($collaboration->camp === $this) {
                $collaboration->camp = null;
            }
        }

        return $this;
    }

    /**
     * All profiles of the users collaborating in this camp.
     *
     * @return Profile[]
     */
    #[ApiProperty(example: '/profiles?user.collaborations.camp=%2Fcamps%2F1a2b3c4d')]
    #[RelatedCollectionLink(Profile::class, ['user.collaborations.camp' => '$this'])]
    #[Groups(['read'])]
    public function getProfiles(): array {
        $accessibleCampCollaborations = array_filter(
            $this->getCampCollaborations(),
            function (CampCollaboration $campCollaboration) {
                return CampCollaboration::STATUS_ESTABLISHED === $campCollaboration->status
                    && $campCollaboration->getEmbeddedUser();
            }
        );

        return array_map(function (CampCollaboration $campCollaboration) {
            return $campCollaboration->getEmbeddedUser()->getProfile();
        }, $accessibleCampCollaborations);
    }

    /**
     * @return Period[]
     */
    public function getPeriods(): array {
        return $this->periods->getValues();
    }

    public function addPeriod(Period $period): self {
        if (!$this->periods->contains($period)) {
            $this->periods[] = $period;
            $period->camp = $this;
        }

        return $this;
    }

    public function removePeriod(Period $period): self {
        if ($this->periods->removeElement($period)) {
            if ($period->camp === $this) {
                $period->camp = null;
            }
        }

        return $this;
    }

    /**
     * @return Category[]
     */
    public function getCategories(): array {
        return $this->categories->getValues();
    }

    public function addCategory(Category $category): self {
        if (!$this->categories->contains($category)) {
            $this->categories[] = $category;
            $category->camp = $this;
        }

        return $this;
    }

    public function removeCategory(Category $category): self {
        if ($this->categories->removeElement($category)) {
            if ($category->camp === $this) {
                $category->camp = null;
            }
        }

        return $this;
    }

    /**
     * @return ActivityProgressLabel[]
     */
    public function getProgressLabels(): array {
        return $this->progressLabels->getValues();
    }

    public function addProgressLabel(ActivityProgressLabel $progressLabel) {
        if (!$this->progressLabels->contains($progressLabel)) {
            $this->progressLabels[] = $progressLabel;
            $progressLabel->camp = $this;
        }

        return $this;
    }

    public function removeProgressLabel(ActivityProgressLabel $progressLabel) {
        if ($this->progressLabels->removeElement($progressLabel)) {
            if ($progressLabel->camp === $this) {
                $progressLabel->camp = null;
            }
        }

        return $this;
    }

    /**
     * @return Activity[]
     */
    public function getActivities(): array {
        return $this->activities->getValues();
    }

    public function addActivity(Activity $activity): self {
        if (!$this->activities->contains($activity)) {
            $this->activities[] = $activity;
            $activity->camp = $this;
        }

        return $this;
    }

    public function removeActivity(Activity $activity): self {
        if ($this->activities->removeElement($activity)) {
            if ($activity->camp === $this) {
                $activity->camp = null;
            }
        }

        return $this;
    }

    /**
     * @return MaterialList[]
     */
    public function getMaterialLists(): array {
        return $this->materialLists->getValues();
    }

    public function addMaterialList(MaterialList $materialList): self {
        if (!$this->materialLists->contains($materialList)) {
            $this->materialLists[] = $materialList;
            $materialList->camp = $this;
        }

        return $this;
    }

    public function removeMaterialList(MaterialList $materialList): self {
        if ($this->materialLists->removeElement($materialList)) {
            if ($materialList->camp === $this) {
                $materialList->camp = null;
            }
        }

        return $this;
    }

    /**
     * @return MaterialItem[]
     */
    public function getMaterialItems(): array {
        return $this->materialItems->getValues();
    }

    public function addMaterialItem(MaterialItem $materialItem): self {
        if (!$this->materialItems->contains($materialItem)) {
            $this->materialItems[] = $materialItem;
            $materialItem->camp = $this;
        }

        return $this;
    }

    public function removeMaterialItem(MaterialItem $materialItem): self {
        if ($this->materialItems->removeElement($materialItem)) {
            if ($materialItem->camp === $this) {
                $materialItem->camp = null;
            }
        }

        return $this;
    }

    /**
     * @return Checklist[]
     */
    public function getChecklists(): array {
        return $this->checklists->getValues();
    }

    public function addChecklist(Checklist $checklist): self {
        if (!$this->checklists->contains($checklist)) {
            $this->checklists[] = $checklist;
            $checklist->camp = $this;
        }

        return $this;
    }

    public function removeChecklist(Checklist $checklist): self {
        if ($this->checklists->removeElement($checklist)) {
            if ($checklist->camp === $this) {
                $checklist->camp = null;
            }
        }

        return $this;
    }

    /**
     * @param Camp      $prototype
     * @param EntityMap $entityMap
     */
    public function copyFromPrototype($prototype, $entityMap): void {
        $entityMap->add($prototype, $this);

        $this->campPrototypeId = $prototype->getId();

        // copy MaterialLists
        foreach ($prototype->getMaterialLists() as $materialListPrototype) {
            // Do not copy personal material lists, because the collaborations might not be
            // the same in the new camp
            if (null !== $materialListPrototype->campCollaboration) {
                continue;
            }

            $materialList = new MaterialList();
            $this->addMaterialList($materialList);

            $materialList->copyFromPrototype($materialListPrototype, $entityMap);
        }

        // copy Checklists
        foreach ($prototype->getChecklists() as $checklistPrototype) {
            $checklist = new Checklist();
            $this->addChecklist($checklist);

            $checklist->copyFromPrototype($checklistPrototype, $entityMap);
        }

        // copy Categories
        foreach ($prototype->getCategories() as $categoryPrototype) {
            $category = new Category();
            $this->addCategory($category);

            $category->copyFromPrototype($categoryPrototype, $entityMap);
        }

        // copy ActivityProgressLabels
        foreach ($prototype->getProgressLabels() as $progressLabelPrototype) {
            $progressLabel = new ActivityProgressLabel();
            $this->addProgressLabel($progressLabel);

            $progressLabel->copyFromPrototype($progressLabelPrototype, $entityMap);
        }
    }
}
