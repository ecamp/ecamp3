<?php

namespace App\Tests\Api\ContentNodes\ResponsiveLayout;

use App\Tests\Api\ContentNodes\DeleteContentNodeTestCase;

/**
 * @internal
 */
class DeleteResponsiveLayoutTest extends DeleteContentNodeTestCase {
    #[\Override]
    public function setUp(): void {
        parent::setUp();

        $this->endpoint = '/content_node/responsive_layouts';
        $this->defaultEntity = static::getFixture('responsiveLayout1');
        $this->campPrototypeEntity = static::getFixture('responsiveLayoutCampPrototype');
        $this->sharedCampEntity = static::getFixture('responsiveLayoutCampShared');
    }

    public function testDeleteResponsiveLayoutPurgesCascadeDeletedMaterialItems() {
        $client = static::createClientWithCredentials();
        $cacheManager = $this->mockCacheManager();

        $client->request('DELETE', $this->endpoint.'/'.$this->defaultEntity->getId());

        $this->assertResponseStatusCodeSame(204);
        $tags = $cacheManager->getInvalidatedTags();
        $materialNode = static::getFixture('materialNode1');
        self::assertContains($materialNode->getId(), $tags);
        self::assertContains(static::getFixture('materialItem1')->getId(), $tags);
        self::assertContains('/content_node/material_nodes/'.$materialNode->getId().'/material_items', $tags);
        self::assertContains('/material_lists/'.static::getFixture('materialList1')->getId().'/material_items', $tags);
    }
}
