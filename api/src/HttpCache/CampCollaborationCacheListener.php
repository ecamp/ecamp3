<?php

declare(strict_types=1);

namespace App\HttpCache;

use App\Entity\CampCollaboration;
use App\Entity\User;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use FOS\HttpCacheBundle\CacheManager;

/**
 * Purges the camps of a user when the user's collaboration becomes or stops being established.
 */
final readonly class CampCollaborationCacheListener {
    public function __construct(
        private CacheManager $cacheManager,
    ) {}

    public function postPersist(CampCollaboration $collaboration): void {
        if (CampCollaboration::STATUS_ESTABLISHED === $collaboration->status) {
            $this->invalidateCampsOf($collaboration->user);
        }
    }

    public function preUpdate(CampCollaboration $collaboration, PreUpdateEventArgs $event): void {
        if (!$event->hasChangedField('status')) {
            return;
        }

        $wasEstablished = CampCollaboration::STATUS_ESTABLISHED === $event->getOldValue('status');
        $isEstablished = CampCollaboration::STATUS_ESTABLISHED === $event->getNewValue('status');

        if ($wasEstablished !== $isEstablished) {
            $this->invalidateCampsOf($collaboration->user);
        }
    }

    public function preRemove(CampCollaboration $collaboration): void {
        if (CampCollaboration::STATUS_ESTABLISHED === $collaboration->status) {
            $this->invalidateCampsOf($collaboration->user);
        }
    }

    private function invalidateCampsOf(?User $user): void {
        if (null === $user) {
            return;
        }

        $this->cacheManager->invalidateTags([CacheTag::forCustomTag($user, User::CAMPS_CACHE_TAG)]);
    }
}
