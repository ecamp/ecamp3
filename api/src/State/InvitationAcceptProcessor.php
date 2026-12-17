<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\DTO\Invitation;
use App\Entity\CampCollaboration;
use App\Entity\User;
use App\HttpCache\CacheTag;
use App\Repository\CampCollaborationRepository;
use Doctrine\ORM\EntityManagerInterface;
use FOS\HttpCacheBundle\CacheManager;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * @implements ProcessorInterface<Invitation,Invitation>
 */
class InvitationAcceptProcessor implements ProcessorInterface {
    public function __construct(
        private readonly PasswordHasherFactoryInterface $passwordHasherFactory,
        private readonly CampCollaborationRepository $campCollaborationRepository,
        private readonly Security $security,
        private readonly EntityManagerInterface $em,
        private readonly CacheManager $cacheManager,
    ) {}

    /**
     * @param Invitation $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Invitation {
        $inviteKeyHash = $this->passwordHasherFactory->getPasswordHasher('MailToken')->hash($data->inviteKey);

        /** @var User $user */
        $user = $this->security->getUser();

        $campCollaboration = $this->campCollaborationRepository->findByInviteKeyHash($inviteKeyHash);
        $campCollaboration->user = $user;
        $campCollaboration->status = CampCollaboration::STATUS_ESTABLISHED;
        $campCollaboration->inviteKey = null;
        $campCollaboration->inviteKeyHash = null;
        $campCollaboration->inviteEmail = null;

        $this->em->flush();

        $this->cacheManager->invalidateTags([CacheTag::forCustomTag($user, User::CAMPS_CACHE_TAG)]);

        return $data;
    }
}
