<?php

namespace App\Tests\Api\MaterialItems;

use App\Tests\Api\ECampApiTestCase;

/**
 * @internal
 */
class ListMaterialItemsTest extends ECampApiTestCase {
    public function testListMaterialItemsIsDeniedForAnonymousUser() {
        static::createBasicClient()->request('GET', '/material_items');
        $this->assertResponseStatusCodeSame(401);
        $this->assertJsonContains([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function testListMaterialItemsWithoutFilterIsNotAllowedForLoggedInUser() {
        // precondition: There is a material item that the user doesn't have access to
        $this->assertNotEmpty(static::$fixtures['materialItem1period1campUnrelated']);

        static::createClientWithCredentials()->request('GET', '/material_items');
        $this->assertResponseStatusCodeSame(400);
    }

    public function testListMaterialItemsFilteredByMaterialListIsAllowedForCollaborator() {
        $materialList = static::getFixture('materialList1');
        $response = static::createClientWithCredentials()->request('GET', '/material_items?materialList=%2Fmaterial_lists%2F'.$materialList->getId());
        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains([
            'totalItems' => 2,
            '_links' => [
                'items' => [],
            ],
            '_embedded' => [
                'items' => [],
            ],
        ]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1')],
            ['href' => $this->getIriFor('materialItem1period1')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsFilteredByMaterialListIsDeniedForUnrelatedUser() {
        $materialList = static::getFixture('materialList1');
        $response = static::createClientWithCredentials(['email' => static::$fixtures['user4unrelated']->getEmail()])
            ->request('GET', '/material_items?materialList=%2Fmaterial_lists%2F'.$materialList->getId())
        ;

        $this->assertResponseStatusCodeSame(200);

        $this->assertJsonContains(['totalItems' => 0]);
        $this->assertArrayNotHasKey('items', $response->toArray()['_links']);
    }

    public function testListMaterialItemsFilteredByMaterialListIsDeniedForInactiveCollaborator() {
        $materialList = static::getFixture('materialList1');
        $response = static::createClientWithCredentials(['email' => static::$fixtures['user5inactive']->getEmail()])
            ->request('GET', '/material_items?materialList=%2Fmaterial_lists%2F'.$materialList->getId())
        ;

        $this->assertResponseStatusCodeSame(200);

        $this->assertJsonContains(['totalItems' => 0]);
        $this->assertArrayNotHasKey('items', $response->toArray()['_links']);
    }

    public function testListMaterialItemsFilteredByMaterialListInCampPrototypeIsAllowedForUnrelatedUser() {
        $materialList = static::getFixture('materialList1campPrototype');
        $response = static::createClientWithCredentials()->request('GET', '/material_items?materialList=%2Fmaterial_lists%2F'.$materialList->getId());
        $this->assertJsonContains([
            'totalItems' => 1,
            '_links' => [
                'items' => [],
            ],
            '_embedded' => [
                'items' => [],
            ],
        ]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1period1campPrototype')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsFilteredByMaterialListInSharedCampIsAllowedForUnrelatedUser() {
        $materialList = static::getFixture('materialList1campShared');
        $response = static::createClientWithCredentials()->request('GET', '/material_items?materialList=%2Fmaterial_lists%2F'.$materialList->getId());
        $this->assertJsonContains([
            'totalItems' => 1,
            '_links' => [
                'items' => [],
            ],
            '_embedded' => [
                'items' => [],
            ],
        ]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1period1campShared')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsFilteredByMaterialListInSharedCampIsAllowedForInactiveUser() {
        $materialList = static::getFixture('materialList1campShared');
        $response = static::createClientWithCredentials(['email' => static::$fixtures['user5inactive']->getEmail()])
            ->request('GET', '/material_items?materialList=%2Fmaterial_lists%2F'.$materialList->getId())
        ;
        $this->assertJsonContains([
            'totalItems' => 1,
            '_links' => [
                'items' => [],
            ],
            '_embedded' => [
                'items' => [],
            ],
        ]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1period1campShared')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsFilteredByMaterialListInSharedCampIsAllowedForInvitedUser() {
        $materialList = static::getFixture('materialList1campShared');
        $response = static::createClientWithCredentials(['email' => static::$fixtures['user6invited']->getEmail()])
            ->request('GET', '/material_items?materialList=%2Fmaterial_lists%2F'.$materialList->getId())
        ;
        $this->assertJsonContains([
            'totalItems' => 1,
            '_links' => [
                'items' => [],
            ],
            '_embedded' => [
                'items' => [],
            ],
        ]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1period1campShared')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsFilteredByPeriodIsAllowedForCollaborator() {
        $period = static::getFixture('period1');
        $response = static::createClientWithCredentials()->request('GET', '/material_items?period=%2Fperiods%2F'.$period->getId());
        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains([
            'totalItems' => 2,
            '_links' => [
                'items' => [],
            ],
            '_embedded' => [
                'items' => [],
            ],
        ]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1period1')],
            ['href' => $this->getIriFor('materialItem1')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsIsSortedByArticleThenCreateTime() {
        $period = static::getFixture('period1');
        $client = static::createClientWithCredentials();
        $client->disableReboot();
        foreach (['Zelt', 'Blachen', 'Apfel'] as $article) {
            $client->request('POST', '/material_items', ['json' => [
                'article' => $article,
                'period' => $this->getIriFor('period1'),
                'materialList' => $this->getIriFor('materialList1'),
            ]]);
            $this->assertResponseStatusCodeSame(201);
        }
        $this->getEntityManager()->getConnection()->executeStatement(
            "UPDATE material_item SET createtime = '2020-01-01 00:00:00' WHERE id = :id",
            ['id' => static::getFixture('materialItem1period1')->getId()]
        );

        $response = $client->request('GET', '/material_items?period=%2Fperiods%2F'.$period->getId());

        $items = $response->toArray()['_embedded']['items'];
        $this->assertEquals(
            ['Apfel', 'Blachen', 'Blachen', 'Mehl', 'Zelt'],
            array_column($items, 'article')
        );
        $this->assertEquals(static::getFixture('materialItem1period1')->getId(), $items[1]['id']);
    }

    public function testListMaterialItemsSortsUmlautsAndLowercaseAlphabetically() {
        $period = static::getFixture('period1');
        $client = static::createClientWithCredentials();
        $client->disableReboot();
        foreach (['Zelt', 'Äpfel', 'apfelmus', 'Öl'] as $article) {
            $client->request('POST', '/material_items', ['json' => [
                'article' => $article,
                'period' => $this->getIriFor('period1'),
                'materialList' => $this->getIriFor('materialList1'),
            ]]);
            $this->assertResponseStatusCodeSame(201);
        }

        $response = $client->request('GET', '/material_items?period=%2Fperiods%2F'.$period->getId());

        $this->assertEquals(
            ['Äpfel', 'apfelmus', 'Blachen', 'Mehl', 'Öl', 'Zelt'],
            array_column($response->toArray()['_embedded']['items'], 'article')
        );
    }

    public function testListMaterialItemsFilteredByPeriodIsDeniedForUnrelatedUser() {
        $period = static::getFixture('period1');
        static::createClientWithCredentials(['email' => static::$fixtures['user4unrelated']->getEmail()])
            ->request('GET', '/material_items?period=%2Fperiods%2F'.$period->getId())
        ;

        $this->assertResponseStatusCodeSame(400);

        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Item not found for "'.$this->getIriFor('period1').'".',
        ]);
    }

    public function testListMaterialItemsFilteredByPeriodIsDeniedForInactiveCollaborator() {
        $period = static::getFixture('period1');
        static::createClientWithCredentials(['email' => static::$fixtures['user5inactive']->getEmail()])
            ->request('GET', '/material_items?period=%2Fperiods%2F'.$period->getId())
        ;

        $this->assertResponseStatusCodeSame(400);

        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Item not found for "'.$this->getIriFor('period1').'".',
        ]);
    }

    public function testListMaterialItemsFilteredByPeriodIsDeniedForInvitedCollaborator() {
        $period = static::getFixture('period1');
        static::createClientWithCredentials(['email' => static::$fixtures['user6invited']->getEmail()])
            ->request('GET', '/material_items?period=%2Fperiods%2F'.$period->getId())
        ;

        $this->assertResponseStatusCodeSame(400);

        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Item not found for "'.$this->getIriFor('period1').'".',
        ]);
    }

    public function testListMaterialItemsFilteredByPeriodInCampPrototypeIsAllowedForUnrelatedUser() {
        $period = static::getFixture('period1campPrototype');
        $response = static::createClientWithCredentials()->request('GET', '/material_items?period=%2Fperiods%2F'.$period->getId());
        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains([
            'totalItems' => 1,
            '_links' => [
                'items' => [],
            ],
            '_embedded' => [
                'items' => [],
            ],
        ]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1period1campPrototype')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsFilteredByPeriodInSharedCampIsAllowedForUnrelatedUser() {
        $period = static::getFixture('period1campShared');
        $response = static::createClientWithCredentials()->request('GET', '/material_items?period=%2Fperiods%2F'.$period->getId());
        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains([
            'totalItems' => 1,
            '_links' => [
                'items' => [],
            ],
            '_embedded' => [
                'items' => [],
            ],
        ]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1period1campShared')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsFilteredByPeriodInSharedCampIsAllowedForInactiveUser() {
        $period = static::getFixture('period1campShared');
        $response = static::createClientWithCredentials(['email' => static::$fixtures['user5inactive']->getEmail()])
            ->request('GET', '/material_items?period=%2Fperiods%2F'.$period->getId())
        ;
        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains([
            'totalItems' => 1,
            '_links' => [
                'items' => [],
            ],
            '_embedded' => [
                'items' => [],
            ],
        ]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1period1campShared')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsFilteredByPeriodInSharedCampIsAllowedForInvitedUser() {
        $period = static::getFixture('period1campShared');
        $response = static::createClientWithCredentials(['email' => static::$fixtures['user6invited']->getEmail()])
            ->request('GET', '/material_items?period=%2Fperiods%2F'.$period->getId())
        ;
        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains([
            'totalItems' => 1,
            '_links' => [
                'items' => [],
            ],
            '_embedded' => [
                'items' => [],
            ],
        ]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1period1campShared')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsFilteredByCampIsAllowedForCollaborator() {
        $camp = static::getFixture('camp1');
        $response = static::createClientWithCredentials()
            ->request('GET', '/material_items?camp=%2Fcamps%2F'.$camp->getId())
        ;
        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['totalItems' => 2]);
        $this->assertEqualsCanonicalizing([
            ['href' => $this->getIriFor('materialItem1')],
            ['href' => $this->getIriFor('materialItem1period1')],
        ], $response->toArray()['_links']['items']);
    }

    public function testListMaterialItemsFilteredByCampIsDeniedForUnrelatedUser() {
        $camp = static::getFixture('camp1');
        $response = static::createClientWithCredentials(['email' => static::$fixtures['user4unrelated']->getEmail()])
            ->request('GET', '/material_items?camp=%2Fcamps%2F'.$camp->getId())
        ;
        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['totalItems' => 0]);
        $this->assertArrayNotHasKey('items', $response->toArray()['_links']);
    }
}
