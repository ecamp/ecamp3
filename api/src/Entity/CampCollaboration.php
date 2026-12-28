<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\IriFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\InputFilter;
use App\Repository\CampCollaborationRepository;
use App\State\CampCollaborationCreateProcessor;
use App\State\CampCollaborationRemoveProcessor;
use App\State\CampCollaborationResendInvitationProcessor;
use App\State\CampCollaborationUpdateProcessor;
use App\Validator\AllowTransition\AssertAllowTransitions;
use App\Validator\AssertEitherIsNull;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A user participating in some way in the planning or realization of a camp.
 */
#[ApiResource(
    operations: [
        new Get(
            normalizationContext: self::ITEM_NORMALIZATION_CONTEXT,
            security: 'is_granted("CAMP_COLLABORATOR", object) or is_granted("CAMP_IS_PUBLIC", object)',
            extraProperties: [
                'http_cache' => ['mode' => 'shared', 'security_delegate' => 'object.getCamp()'],
            ]
        ),
        new Patch(
            normalizationContext: self::ITEM_NORMALIZATION_CONTEXT,
            denormalizationContext: ['groups' => ['write', 'update']],
            security: '(is_authenticated() && user === object.user) or is_granted("CAMP_MEMBER", object) or is_granted("CAMP_MANAGER", object)',
            validationContext: ['groups' => ['Default', 'update']],
            processor: CampCollaborationUpdateProcessor::class
        ),
        new Delete(
            security: 'is_granted("CAMP_MEMBER", object) or is_granted("CAMP_MANAGER", object)',
            validationContext: ['groups' => ['delete']],
            validate: true,
            processor: CampCollaborationRemoveProcessor::class
        ),
        new Patch(
            uriTemplate: 'camp_collaborations/{id}/'.self::RESEND_INVITATION,
            openapi: new OpenApiOperation(summary: 'Send the invitation email for this CampCollaboration again. Only possible, if the status is already invited.'),
            denormalizationContext: ['groups' => ['resend_invitation']],
            security: '(is_authenticated() && user === object.user) or is_granted("CAMP_MEMBER", object) or is_granted("CAMP_MANAGER", object)',
            validationContext: ['groups' => ['Default', 'resend_invitation']],
            processor: CampCollaborationResendInvitationProcessor::class
        ),
        new GetCollection(
            normalizationContext: self::COLLECTION_NORMALIZATION_CONTEXT,
            security: 'is_fully_authenticated()',
            parameters: [
                'camp' => new QueryParameter(filter: new IriFilter()),
                'activityResponsibles.activity' => new QueryParameter(filter: new IriFilter(), property: 'activityResponsibles.activity'),
            ],
            extraProperties: [
                'scoping_filters' => ['camp', 'activityResponsibles.activity'],
            ]
        ),
        new GetCollection(
            uriTemplate: self::CAMP_SUBRESOURCE_URI_TEMPLATE,
            uriVariables: [
                'campId' => new Link(
                    toProperty: 'camp',
                    fromClass: Camp::class,
                    security: 'is_granted("CAMP_COLLABORATOR", camp) or
                               is_granted("CAMP_IS_PUBLIC", camp)'
                ),
            ],
            normalizationContext: self::COLLECTION_NORMALIZATION_CONTEXT,
            security: 'is_fully_authenticated()',
            extraProperties: [
                'filter_by_current_user' => false,
                'http_cache' => ['mode' => 'shared', 'security_delegate' => 'camp'],
            ]
        ),
        new Post(
            openapi: new OpenApiOperation(description: 'Also sends an invitation email to the inviteEmail address, if specified.'),
            normalizationContext: self::ITEM_NORMALIZATION_CONTEXT,
            denormalizationContext: ['groups' => ['write', 'create']],
            securityPostDenormalize: 'is_granted("CAMP_MEMBER", object) or is_granted("CAMP_MANAGER", object) or object.camp === null',
            processor: CampCollaborationCreateProcessor::class
        ),
    ],
    normalizationContext: ['groups' => ['read']],
    denormalizationContext: ['groups' => ['write']],
)]
#[UniqueEntity(
    fields: ['user', 'camp'],
    message: 'This user is already present in the camp.',
    ignoreNull: true
)]
#[UniqueEntity(
    fields: ['inviteEmail', 'camp'],
    message: 'This inviteEmail is already present in the camp.',
    ignoreNull: true
)]
#[ORM\Entity(repositoryClass: CampCollaborationRepository::class)]
#[ORM\UniqueConstraint(name: 'inviteKeyHash_unique', columns: ['inviteKeyHash'])]
#[ORM\UniqueConstraint(name: 'user_camp_unique', fields: ['user', 'camp'])]
#[ORM\UniqueConstraint(name: 'inviteEmail_camp_unique', fields: ['inviteEmail', 'camp'])]
#[ORM\Index(columns: ['status'])]
class CampCollaboration extends BaseEntity implements BelongsToCampInterface {
    public const CAMP_SUBRESOURCE_URI_TEMPLATE = '/camps/{campId}/camp_collaborations{._format}';

    public const ITEM_NORMALIZATION_CONTEXT = [
        'groups' => ['read', 'CampCollaboration:User'],
        'swagger_definition_name' => 'read',
    ];
    public const COLLECTION_NORMALIZATION_CONTEXT = [
        'groups' => ['read', 'CampCollaboration:User'],
    ];
    public const RESEND_INVITATION = 'resend_invitation';

    public const ROLE_GUEST = 'guest';
    public const ROLE_MEMBER = 'member';
    public const ROLE_MANAGER = 'manager';

    public const VALID_ROLES = [
        self::ROLE_GUEST,
        self::ROLE_MEMBER,
        self::ROLE_MANAGER,
    ];

    public const STATUS_INVITED = 'invited';
    public const STATUS_ESTABLISHED = 'established';
    public const STATUS_INACTIVE = 'inactive';

    public const VALID_STATUS = [
        self::STATUS_INVITED,
        self::STATUS_ESTABLISHED,
        self::STATUS_INACTIVE,
    ];

    /**
     * List of whole-day responsibilities that the collaborator has in the camp.
     */
    #[ApiProperty(writable: false, example: '["/day_responsibles/1a2b3c4d"]')]
    #[ORM\OneToMany(targetEntity: DayResponsible::class, mappedBy: 'campCollaboration', orphanRemoval: true)]
    public Collection $dayResponsibles;

    /**
     * List of activities in the camp that the collaborator is responsible for planning or carrying out.
     */
    #[ApiProperty(writable: false, example: '["/activity_responsibles/1a2b3c4d"]')]
    #[ORM\OneToMany(targetEntity: ActivityResponsible::class, mappedBy: 'campCollaboration', orphanRemoval: true)]
    public Collection $activityResponsibles;

    /**
     * The receiver email address of the invitation email, in case the collaboration does not yet have
     * a user account. Either this field or the user field should be null.
     */
    #[InputFilter\Trim]
    #[Assert\Email]
    #[Assert\Length(min: 1, max: 128)]
    #[AssertEitherIsNull(other: 'user')]
    #[ApiProperty(example: 'some-email@example.com')]
    #[Groups(['read', 'create'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $inviteEmail = null;

    #[ApiProperty(readable: false, writable: false)]
    public ?string $inviteKey = null;

    #[ApiProperty(readable: false, writable: false)]
    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    public ?string $inviteKeyHash = null;

    /**
     * The person that is collaborating in the camp. Cannot be changed once the
     * campCollaboration is established. Either this field or the inviteEmail field should
     * be null.
     */
    #[AssertEitherIsNull(other: 'inviteEmail')]
    #[ApiProperty(example: '/users/1a2b3c4d')]
    #[Groups(['read', 'create'])]
    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'collaborations')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'cascade')]
    public ?User $user = null;

    /**
     * The camp that the collaborator is part of. Cannot be changed once the campCollaboration is created.
     */
    #[Assert\Valid]
    #[ApiProperty(example: '/camps/1a2b3c4d')]
    #[Groups(['read', 'create'])]
    #[ORM\ManyToOne(targetEntity: Camp::class, inversedBy: 'collaborations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'cascade')]
    public ?Camp $camp = null;

    /**
     * Indicates whether the collaborator is still invited, has left the camp, or is
     * participating normally. Cannot be set when creating a campCollaboration, but can be
     * updated depending on the current status and the updater's access rights. The status
     * ESTABLISHED can only be reached via the /invitations endpoint.
     */
    #[Assert\Choice(choices: self::VALID_STATUS)]
    #[Assert\EqualTo(value: self::STATUS_INVITED, groups: ['resend_invitation'])]
    #[Assert\EqualTo(value: self::STATUS_INACTIVE, groups: ['delete'])]
    #[AssertAllowTransitions(
        [
            ['from' => self::STATUS_INVITED, 'to' => [self::STATUS_INACTIVE]],
            ['from' => self::STATUS_INACTIVE, 'to' => [self::STATUS_INVITED]],
            ['from' => self::STATUS_ESTABLISHED, 'to' => [self::STATUS_INACTIVE]],
        ],
        groups: ['update']
    )]
    #[ApiProperty(example: self::STATUS_INACTIVE)]
    #[Groups(['read', 'update'])]
    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    public string $status = self::STATUS_INVITED;

    /**
     * The role that this person has in the camp. Depending on the role, the collaborator might have
     * different access rights. There must always be at least one manager in a camp.
     */
    #[Assert\Choice(choices: self::VALID_ROLES)]
    #[ApiProperty(example: self::ROLE_MEMBER)]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'string', length: 16, nullable: false)]
    public string $role;

    /**
     * The color of the avatar as a hex color string.
     */
    #[InputFilter\Trim]
    #[Assert\Regex(pattern: '/^#[0-9a-zA-Z]{6}$/')]
    #[ApiProperty(example: '#4DBB52')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'string', length: 8, nullable: true)]
    public ?string $color = null;

    /**
     * The abbreviation in the avatar.
     */
    #[InputFilter\Trim]
    #[Assert\Length(max: 2, countUnit: Assert\Length::COUNT_GRAPHEMES)]
    #[ApiProperty(example: 'AB')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $abbreviation = null;

    public function __construct() {
        parent::__construct();
        $this->dayResponsibles = new ArrayCollection();
        $this->activityResponsibles = new ArrayCollection();
    }

    public function getCamp(): ?Camp {
        return $this->camp;
    }

    #[ApiProperty(readableLink: true)]
    #[SerializedName('user')]
    #[Groups('CampCollaboration:User')]
    public function getEmbeddedUser(): ?User {
        return $this->user;
    }

    #[ApiProperty(readable: false, writable: false)]
    public function isGuest(): bool {
        return self::ROLE_GUEST === $this->role;
    }

    #[ApiProperty(readable: false, writable: false)]
    public function isMember(): bool {
        return self::ROLE_MEMBER === $this->role;
    }

    #[ApiProperty(readable: false, writable: false)]
    public function isManager(): bool {
        return self::ROLE_MANAGER === $this->role;
    }

    /**
     * @return ActivityResponsible[]
     */
    public function getActivityResponsibles(): array {
        return $this->activityResponsibles->getValues();
    }

    public function addActivityResponsible(ActivityResponsible $activityResponsible): self {
        if (!$this->activityResponsibles->contains($activityResponsible)) {
            $this->activityResponsibles[] = $activityResponsible;
            $activityResponsible->campCollaboration = $this;
        }

        return $this;
    }

    public function removeActivityResponsible(ActivityResponsible $activityResponsible): self {
        if ($this->activityResponsibles->removeElement($activityResponsible)) {
            if ($activityResponsible->campCollaboration === $this) {
                $activityResponsible->campCollaboration = null;
            }
        }

        return $this;
    }

    /**
     * @return DayResponsible[]
     */
    public function getDayResponsibles(): array {
        return $this->dayResponsibles->getValues();
    }

    public function addDayResponsible(DayResponsible $dayResponsible): self {
        if (!$this->dayResponsibles->contains($dayResponsible)) {
            $this->dayResponsibles[] = $dayResponsible;
            $dayResponsible->campCollaboration = $this;
        }

        return $this;
    }

    public function removeDayResponsible(DayResponsible $dayResponsible): self {
        if ($this->dayResponsibles->removeElement($dayResponsible)) {
            if ($dayResponsible->campCollaboration === $this) {
                $dayResponsible->campCollaboration = null;
            }
        }

        return $this;
    }

    /**
     * Returns user's email, fallback to inviteEmail if user not yet known (pending email invitation).
     */
    public function getEmail(): ?string {
        return $this->user?->getEmail() ?? $this->inviteEmail;
    }
}
