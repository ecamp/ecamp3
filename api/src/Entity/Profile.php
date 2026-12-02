<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\IriFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\QueryParameter;
use App\Doctrine\Filter\ProfileSearchFilter;
use App\Doctrine\Filter\ProfileUserFilter;
use App\InputFilter;
use App\Repository\ProfileRepository;
use App\State\ProfileUpdateProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The profile of a person using eCamp.
 * The properties available to related eCamp users are here.
 * Related means that they were or are collaborators in the same camp.
 */
#[ApiResource(
    operations: [
        new Get(
            security: 'is_authenticated()'
        ),
        new Patch(
            denormalizationContext: ['groups' => ['write', 'update']],
            security: 'object.user === user',
            processor: ProfileUpdateProcessor::class
        ),
        new GetCollection(
            security: 'is_authenticated()',
            parameters: [
                'user' => new QueryParameter(filter: new ProfileUserFilter()),
                'user.collaborations.camp' => new QueryParameter(filter: new IriFilter(), property: 'user.collaborations.camp'),
                'search' => new QueryParameter(filter: new ProfileSearchFilter()),
            ],
            extraProperties: [
                'scoping_filters' => ['user', 'user.collaborations.camp', 'search'],
            ]
        ),
    ],
    normalizationContext: ['groups' => ['read']],
    denormalizationContext: ['groups' => ['write']],
)]
#[ORM\Entity(repositoryClass: ProfileRepository::class)]
#[ORM\Table(name: '`profile`')]
class Profile extends BaseEntity {
    public const EXAMPLE_EMAIL = 'bi-pi@example.com';
    public const EXAMPLE_FIRSTNAME = 'Robert';
    public const EXAMPLE_SURNAME = 'Baden-Powell';
    public const EXAMPLE_NICKNAME = 'Bi-Pi';
    public const EXAMPLE_LANGUAGE = 'en';

    /**
     * Unique email of the user. Can only be changed by setting the newEmail field, which
     * triggers an email verification flow.
     */
    #[InputFilter\Trim]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[ApiProperty(example: self::EXAMPLE_EMAIL)]
    #[Groups(['read', 'create'])]
    #[ORM\Column(type: 'string', length: 64, unique: true, nullable: false)]
    public ?string $email = null;

    /**
     * New email. If set, a verification email is sent to this email address.
     */
    #[InputFilter\Trim]
    #[Assert\Email]
    #[ApiProperty(example: self::EXAMPLE_EMAIL)]
    #[Groups(['write'])]
    public ?string $newEmail = null;

    /**
     * Untrusted email.
     * Will become the email when it is verified by a link sent to the address.
     */
    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    public ?string $untrustedEmail = null;

    /**
     * User input for email verification.
     */
    #[ApiProperty(readable: false, writable: true)]
    #[Groups(['update'])]
    public ?string $untrustedEmailKey = null;

    /**
     * The hashed untrusted-email-key. Of course not exposed through the API.
     */
    #[ApiProperty(readable: false, writable: false)]
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    public ?string $untrustedEmailKeyHash = null;

    // ========================= start trusted Oauth provider ids =========================
    // Note: as of https://github.com/ecamp/ecamp3/pull/4779 we are assuming that email
    // addresses received from Oauth providers are trusted in the sense that email ownership has
    // previously been verified by the corresponding service. When adding more providers, either
    // - validate this assumption for the new provider, or
    // - remove the logic setting the user state to active and claiming personal camp invitations
    //   for existing non-activated user profiles in the new authenticator implementation
    //   (api/src/Security/OAuth/*Authenticator.php)

    /**
     * Google id of the user.
     */
    #[ApiProperty(readable: false, writable: false)]
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    public ?string $googleId = null;

    /**
     * PBS MiData id of the user.
     */
    #[ApiProperty(readable: false, writable: false)]
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    public ?string $pbsmidataId = null;

    /**
     * CeviDB id of the user.
     */
    #[ApiProperty(readable: false, writable: false)]
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    public ?string $cevidbId = null;

    /**
     * JublaDB id of the user.
     */
    #[ApiProperty(readable: false, writable: false)]
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    public ?string $jubladbId = null;

    // ========================= end trusted Oauth provider ids =========================

    /**
     * The user's (optional) first name.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 64)]
    #[ApiProperty(example: self::EXAMPLE_FIRSTNAME)]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $firstname = null;

    /**
     * The user's (optional) last name.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 64)]
    #[ApiProperty(example: self::EXAMPLE_SURNAME)]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $surname = null;

    /**
     * The user's (optional) nickname or scout name.
     */
    #[InputFilter\Trim]
    #[InputFilter\CleanText]
    #[Assert\Length(max: 32)]
    #[ApiProperty(example: self::EXAMPLE_NICKNAME)]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $nickname = null;

    /**
     * The optional preferred language of the user, as an ICU language code.
     */
    #[InputFilter\Trim]
    #[ApiProperty(example: self::EXAMPLE_LANGUAGE)]
    #[Assert\Choice(choices: Languages::SUPPORTED_LANGUAGES)]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    public ?string $language = null;

    /**
     * The default color of the avatar as a hex color string.
     */
    #[InputFilter\Trim]
    #[Assert\Regex(pattern: '/^#[0-9a-zA-Z]{6}$/')]
    #[ApiProperty(example: '#4DBB52')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'string', length: 8, nullable: true)]
    public ?string $color = null;

    /**
     * The default abbreviation in the avatar.
     */
    #[InputFilter\Trim]
    #[Assert\Length(max: 2, countUnit: Assert\Length::COUNT_GRAPHEMES)]
    #[ApiProperty(example: 'AB')]
    #[Groups(['read', 'write'])]
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $abbreviation = null;

    /**
     * The technical roles that this person has in the eCamp application.
     */
    #[ApiProperty(writable: false)]
    #[ORM\Column(type: 'json')]
    public array $roles = ['ROLE_USER'];

    #[ApiProperty(writable: false, readableLink: true, example: '/users/1a2b3c4d')]
    #[Groups(['read'])]
    #[ORM\OneToOne(targetEntity: User::class, mappedBy: 'profile')]
    public User $user;

    public function getDisplayName(): ?string {
        if (!empty($this->nickname)) {
            return $this->nickname;
        }
        if (!empty($this->firstname)) {
            if (!empty($this->surname)) {
                return $this->firstname.' '.$this->surname;
            }

            return $this->firstname;
        }

        return 'Noname-'.substr(md5($this->email), 0, 4);
    }

    /**
     * The legal name of the user, for printing on legally relevant
     * documents. Falls back to the nickname if not complete.
     */
    #[ApiProperty(example: 'Robert Baden-Powell')]
    #[Groups(['read'])]
    public function getLegalName(): ?string {
        if (!empty($this->firstname) && !empty($this->surname)) {
            return $this->firstname.' '.$this->surname;
        }

        if (!empty($this->nickname)) {
            return $this->nickname;
        }

        return 'Noname-'.substr(md5($this->email), 0, 4);
    }
}
