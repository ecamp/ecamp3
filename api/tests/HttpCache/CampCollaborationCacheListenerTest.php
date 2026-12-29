<?php

declare(strict_types=1);

namespace App\Tests\HttpCache;

use App\Entity\CampCollaboration;
use App\Entity\User;
use App\HttpCache\CampCollaborationCacheListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class CampCollaborationCacheListenerTest extends TestCase {
    private CacheManagerMock $cacheManager;
    private CampCollaborationCacheListener $listener;
    private CampCollaboration $collaboration;

    protected function setUp(): void {
        $this->cacheManager = new CacheManagerMock();
        $this->listener = new CampCollaborationCacheListener($this->cacheManager);

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn('user1');
        $this->collaboration = new CampCollaboration();
        $this->collaboration->user = $user;
    }

    #[DataProvider('statuses')]
    public function testPostPersistPurgesCampsOfUserIfEstablished(string $status, array $expectedTags) {
        $this->collaboration->status = $status;

        $this->listener->postPersist($this->collaboration);

        $this->assertSame($expectedTags, $this->cacheManager->getInvalidatedTags());
    }

    #[DataProvider('statuses')]
    public function testPreRemovePurgesCampsOfUserIfEstablished(string $status, array $expectedTags) {
        $this->collaboration->status = $status;

        $this->listener->preRemove($this->collaboration);

        $this->assertSame($expectedTags, $this->cacheManager->getInvalidatedTags());
    }

    public static function statuses(): array {
        return [
            'established' => [CampCollaboration::STATUS_ESTABLISHED, ['user1^camps']],
            'invited' => [CampCollaboration::STATUS_INVITED, []],
            'inactive' => [CampCollaboration::STATUS_INACTIVE, []],
        ];
    }

    #[DataProvider('statusChanges')]
    public function testPreUpdatePurgesCampsOfUserIfEstablishedChanges(string $oldStatus, string $newStatus, array $expectedTags) {
        $changeSet = ['status' => [$oldStatus, $newStatus]];

        $this->listener->preUpdate($this->collaboration, $this->createEventArgs($changeSet));

        $this->assertSame($expectedTags, $this->cacheManager->getInvalidatedTags());
    }

    public static function statusChanges(): array {
        return [
            'invited to established' => [CampCollaboration::STATUS_INVITED, CampCollaboration::STATUS_ESTABLISHED, ['user1^camps']],
            'established to inactive' => [CampCollaboration::STATUS_ESTABLISHED, CampCollaboration::STATUS_INACTIVE, ['user1^camps']],
            'invited to inactive' => [CampCollaboration::STATUS_INVITED, CampCollaboration::STATUS_INACTIVE, []],
            'inactive to invited' => [CampCollaboration::STATUS_INACTIVE, CampCollaboration::STATUS_INVITED, []],
        ];
    }

    public function testPreUpdateDoesNotPurgeIfStatusIsUnchanged() {
        $this->collaboration->status = CampCollaboration::STATUS_ESTABLISHED;
        $changeSet = ['role' => [CampCollaboration::ROLE_MEMBER, CampCollaboration::ROLE_MANAGER]];

        $this->listener->preUpdate($this->collaboration, $this->createEventArgs($changeSet));

        $this->assertSame([], $this->cacheManager->getInvalidatedTags());
    }

    public function testDoesNotPurgeWithoutUser() {
        $this->collaboration->user = null;
        $this->collaboration->status = CampCollaboration::STATUS_ESTABLISHED;

        $this->listener->postPersist($this->collaboration);

        $this->assertSame([], $this->cacheManager->getInvalidatedTags());
    }

    private function createEventArgs(array $changeSet): PreUpdateEventArgs {
        return new PreUpdateEventArgs($this->collaboration, $this->createStub(EntityManagerInterface::class), $changeSet);
    }
}
