<?php

namespace App\Tests\Api\CampCollaborations;

use App\Entity\CampCollaboration;
use App\Entity\Comment;
use App\Tests\Api\ECampApiTestCase;

/**
 * @internal
 */
class DeleteCampCollaborationTest extends ECampApiTestCase {
    public function testDeleteCampCollaborationIsDeniedForAnonymousUser() {
        $campCollaboration = static::getFixture('campCollaboration5inactive');
        static::createBasicClient()->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId());
        $this->assertResponseStatusCodeSame(401);
        $this->assertJsonContains([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function testDeleteCampCollaborationIsDeniedForUnrelatedUser() {
        $campCollaboration = static::getFixture('campCollaboration5inactive');
        static::createClientWithCredentials(['email' => static::$fixtures['user4unrelated']->getEmail()])
            ->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId())
        ;

        $this->assertResponseStatusCodeSame(404);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Not Found',
        ]);
    }

    public function testDeleteCampCollaborationIsDeniedForInactiveCollaborator() {
        $campCollaboration = static::getFixture('campCollaboration5inactive');
        static::createClientWithCredentials(['email' => static::$fixtures['user5inactive']->getEmail()])
            ->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId())
        ;

        $this->assertResponseStatusCodeSame(404);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Not Found',
        ]);
    }

    public function testDeleteCampCollaborationIsDeniedForGuest() {
        $campCollaboration = static::getFixture('campCollaboration5inactive');
        static::createClientWithCredentials(['email' => static::$fixtures['user3guest']->getEmail()])
            ->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId())
        ;

        $this->assertResponseStatusCodeSame(403);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Access Denied.',
        ]);
    }

    public function testDeleteCampCollaborationIsAllowedForMember() {
        $campCollaboration = static::getFixture('campCollaboration5inactive');
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId())
        ;
        $this->assertResponseStatusCodeSame(204);
        $this->assertNull($this->getEntityManager()->getRepository(CampCollaboration::class)->find($campCollaboration->getId()));
    }

    public function testDeleteCampCollaborationIsAllowedForManager() {
        $campCollaboration = static::getFixture('campCollaboration5inactive');
        static::createClientWithCredentials()->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId());
        $this->assertResponseStatusCodeSame(204);
        $this->assertNull($this->getEntityManager()->getRepository(CampCollaboration::class)->find($campCollaboration->getId()));
    }

    public function testDeleteCampCollaborationPurgesCacheTags() {
        $client = static::createClientWithCredentials();
        $cacheManager = $this->mockCacheManager();

        $campCollaboration = static::getFixture('campCollaboration5inactive');
        $client->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId());

        $this->assertResponseStatusCodeSame(204);

        $camp = static::getFixture('camp1');
        $user = static::getFixture('user5inactive');
        $authoredComment = static::getFixture('comment2');
        self::assertEqualsCanonicalizing([
            '/camp_collaborations',
            '/camps/'.$camp->getId().'/camp_collaborations',
            $campCollaboration->getId(),
            $camp->getId().'#campCollaborations',
            $user->getId().'#collaborations',
            $authoredComment->getId(),
            '/comments',
            '/activities/'.$authoredComment->activity->getId().'/comments',
        ], $cacheManager->getInvalidatedTags());
    }

    public function testDeleteCampCollaborationKeepsTheNameOnItsComments() {
        $campCollaboration = static::getFixture('campCollaboration5inactive');
        $displayName = static::getFixture('user5inactive')->getDisplayName();
        $authored = static::getFixture('comment2');

        static::createClientWithCredentials()->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId());
        $this->assertResponseStatusCodeSame(204);

        $this->getEntityManager()->clear();
        $authored = $this->getEntityManager()->getRepository(Comment::class)->find($authored->getId());
        $this->assertNull($authored->author);
        $this->assertEquals($displayName, $authored->authorDisplayName);
    }

    public function testDeleteCampCollaborationIsDeniedIfStatusNotInactive() {
        $campCollaboration = static::getFixture('campCollaboration1manager');
        static::createClientWithCredentials()->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId());
        $this->assertResponseStatusCodeSame(422);
    }

    public function testDeleteCampCollaborationFromCampPrototypeIsDeniedForUnrelatedUser() {
        $campCollaboration = static::getFixture('campCollaboration1campPrototype');
        static::createClientWithCredentials()->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId());

        $this->assertResponseStatusCodeSame(403);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Access Denied.',
        ]);
    }

    public function testDeleteCampCollaborationFromSharedCampIsDeniedForUnrelatedUser() {
        $campCollaboration = static::getFixture('campCollaboration1campShared');
        static::createClientWithCredentials()->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId());

        $this->assertResponseStatusCodeSame(403);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Access Denied.',
        ]);
    }

    public function testDeleteCampCollaborationFromSharedCampIsDeniedForInactiveUser() {
        $campCollaboration = static::getFixture('campCollaboration1campShared');
        static::createClientWithCredentials(['email' => static::$fixtures['user5inactive']->getEmail()])->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId());

        $this->assertResponseStatusCodeSame(403);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Access Denied.',
        ]);
    }

    public function testDeleteCampCollaborationFromSharedCampIsDeniedForInvitedUser() {
        $campCollaboration = static::getFixture('campCollaboration1campShared');
        static::createClientWithCredentials(['email' => static::$fixtures['user6invited']->getEmail()])->request('DELETE', '/camp_collaborations/'.$campCollaboration->getId());

        $this->assertResponseStatusCodeSame(403);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Access Denied.',
        ]);
    }
}
