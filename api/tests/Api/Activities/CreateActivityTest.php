<?php

namespace App\Tests\Api\Activities;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use App\Entity\Activity;
use App\Entity\ContentNode\ChecklistNode;
use App\Entity\ContentNode\MultiSelect;
use App\Entity\ContentType;
use App\Entity\User;
use App\Tests\Api\ECampApiTestCase;
use App\Tests\Constraints\CompatibleHalResponse;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

use function PHPUnit\Framework\assertThat;

/**
 * @internal
 */
class CreateActivityTest extends ECampApiTestCase {
    public function testCreateActivityIsDeniedForAnonymousUser() {
        static::createBasicClient()->request('POST', '/activities', ['json' => $this->getExampleWritePayload()]);

        $this->assertResponseStatusCodeSame(401);
        $this->assertJsonContains([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function testCreateActivityIsNotPossibleForUnrelatedUserBecausePeriodIsNotReadable() {
        /** @var User $user */
        $user = static::getFixture('user4unrelated');
        static::createClientWithCredentials(['email' => $user->getEmail()])
            ->request('POST', '/activities', ['json' => $this->getExampleWritePayload()])
        ;

        $this->assertResponseStatusCodeSame(400);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Item not found for "'.$this->getIriFor('period1').'".',
        ]);
    }

    public function testCreateActivityIsNotPossibleForInactiveCollaboratorBecausePeriodIsNotReadable() {
        static::createClientWithCredentials(['email' => static::$fixtures['user5inactive']->getEmail()])
            ->request('POST', '/activities', ['json' => $this->getExampleWritePayload()])
        ;

        $this->assertResponseStatusCodeSame(400);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Item not found for "'.$this->getIriFor('period1').'".',
        ]);
    }

    public function testCreateActivityIsDeniedForGuest() {
        static::createClientWithCredentials(['email' => static::$fixtures['user3guest']->getEmail()])
            ->request('POST', '/activities', ['json' => $this->getExampleWritePayload()])
        ;

        $this->assertResponseStatusCodeSame(403);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Access Denied.',
        ]);
    }

    public function testCreateActivityIsAllowedForMember() {
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request('POST', '/activities', ['json' => $this->getExampleWritePayload()])
        ;

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains($this->getExampleReadPayload());
    }

    public function testCreateActivityIsAllowedForManager() {
        static::createClientWithCredentials()->request('POST', '/activities', ['json' => $this->getExampleWritePayload()]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains($this->getExampleReadPayload());
    }

    public function testCreateActivityInCampPrototypeIsDeniedForUnrelatedUser() {
        static::createClientWithCredentials()->request('POST', '/activities', ['json' => $this->getExampleWritePayload([
            'category' => $this->getIriFor('category1campPrototype'),
            'scheduleEntries' => [
                [
                    'period' => $this->getIriFor('period1campPrototype'),
                    'start' => '2023-05-01T15:00:00+00:00',
                    'end' => '2023-05-01T16:00:00+00:00',
                ],
            ],
        ])]);

        $this->assertResponseStatusCodeSame(403);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Access Denied.',
        ]);
    }

    public function testCreateActivityInSharedCampIsDeniedForUnrelatedUser() {
        static::createClientWithCredentials()->request('POST', '/activities', ['json' => $this->getExampleWritePayload([
            'category' => $this->getIriFor('category1campShared'),
            'scheduleEntries' => [
                [
                    'period' => $this->getIriFor('period1campShared'),
                    'start' => '2023-05-01T15:00:00+00:00',
                    'end' => '2023-05-01T16:00:00+00:00',
                ],
            ],
        ])]);

        $this->assertResponseStatusCodeSame(403);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Access Denied.',
        ]);
    }

    public function testCreateActivityInSharedCampIsAllowedForManager() {
        static::createClientWithCredentials(['email' => static::getFixture('user4unrelated')->getEmail()])
            ->request('POST', '/activities', ['json' => $this->getExampleWritePayload([
                'category' => $this->getIriFor('category1campShared'),
                'scheduleEntries' => [
                    [
                        'period' => $this->getIriFor('period1campShared'),
                        'start' => '2025-06-07T15:00:00+00:00',
                        'end' => '2025-06-07T16:00:00+00:00',
                    ],
                ],
            ])])
        ;

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains($this->getExampleReadPayload());
    }

    public function testCreateActivityInSharedCampIsDeniedForInactiveUser() {
        static::createClientWithCredentials(['email' => static::$fixtures['user5inactive']->getEmail()])->request('POST', '/activities', ['json' => $this->getExampleWritePayload([
            'category' => $this->getIriFor('category1campShared'),
            'scheduleEntries' => [
                [
                    'period' => $this->getIriFor('period1campShared'),
                    'start' => '2023-05-01T15:00:00+00:00',
                    'end' => '2023-05-01T16:00:00+00:00',
                ],
            ],
        ])]);

        $this->assertResponseStatusCodeSame(403);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Access Denied.',
        ]);
    }

    public function testCreateActivityInSharedCampIsDeniedForInvitedUser() {
        static::createClientWithCredentials(['email' => static::$fixtures['user6invited']->getEmail()])->request('POST', '/activities', ['json' => $this->getExampleWritePayload([
            'category' => $this->getIriFor('category1campShared'),
            'scheduleEntries' => [
                [
                    'period' => $this->getIriFor('period1campShared'),
                    'start' => '2023-05-01T15:00:00+00:00',
                    'end' => '2023-05-01T16:00:00+00:00',
                ],
            ],
        ])]);

        $this->assertResponseStatusCodeSame(403);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'Access Denied.',
        ]);
    }

    public function testCreateActivitySetsCampToCategorysCamp() {
        static::createClientWithCredentials()->request('POST', '/activities', ['json' => $this->getExampleWritePayload()]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['_links' => [
            'camp' => ['href' => '/camps/'.static::$fixtures['camp1']->getId()],
        ]]);
    }

    public function testCreateActivityValidatesMissingCategoryBecauseScheduleEntryPeriodAndCategoryMustBelongToSameCamp() {
        static::createClientWithCredentials()->request(
            'POST',
            '/activities',
            ['json' => $this->getExampleWritePayload([], ['category'])]
        );

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'violations' => [
                [
                    'propertyPath' => 'scheduleEntries[0].period',
                    'message' => 'Must belong to the same camp.',
                ],
            ],
        ]);
    }

    public function testCreateActivityValidatesMissingTitle() {
        static::createClientWithCredentials()->request('POST', '/activities', ['json' => $this->getExampleWritePayload([], ['title'])]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'violations' => [
                [
                    'propertyPath' => 'title',
                    'message' => 'This value should not be blank.',
                ],
            ],
        ]);
    }

    public function testCreateActivityValidatesNullTitle() {
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request(
                'POST',
                '/activities',
                [
                    'json' => $this->getExampleWritePayload(
                        [
                            'title' => null,
                        ]
                    ),
                ]
            )
        ;

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'title: This value should not be blank.',
        ]);
    }

    public function testCreateActivityValidatesTitleMinLength() {
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request(
                'POST',
                '/activities',
                [
                    'json' => $this->getExampleWritePayload(
                        [
                            'title' => '',
                        ]
                    ),
                ]
            )
        ;

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'violations' => [
                [
                    'propertyPath' => 'title',
                    'message' => 'This value should not be blank.',
                ],
            ],
        ]);
    }

    public function testCreateActivityValidatesTitleMaxLength() {
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request(
                'POST',
                '/activities',
                [
                    'json' => $this->getExampleWritePayload(
                        [
                            'title' => str_repeat('a', 33),
                        ]
                    ),
                ]
            )
        ;

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'violations' => [
                [
                    'propertyPath' => 'title',
                    'message' => 'This value is too long. It should have 32 characters or less.',
                ],
            ],
        ]);
    }

    public function testCreateActivityCleansForbiddenCharactersFromTitle() {
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request(
                'POST',
                '/activities',
                [
                    'json' => $this->getExampleWritePayload(
                        [
                            'title' => "this\n\t\u{202E} is 'a' <sample> text😀 \\",
                        ]
                    ),
                ]
            )
        ;

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains($this->getExampleReadPayload([
            'title' => "this is 'a' <sample> text😀 \\",
        ]));
    }

    public function testCreateActivityTrimsTitle() {
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request(
                'POST',
                '/activities',
                [
                    'json' => $this->getExampleWritePayload(
                        [
                            'title' => str_repeat('a', 32)." \t",
                        ]
                    ),
                ]
            )
        ;

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains($this->getExampleReadPayload([
            'title' => str_repeat('a', 32),
        ]));
    }

    public function testCreateActivityAllowsMissingLocation() {
        static::createClientWithCredentials()->request('POST', '/activities', ['json' => $this->getExampleWritePayload([], ['location'])]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['location' => '']);
    }

    public function testCreateActivityValidatesNullLocation() {
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request(
                'POST',
                '/activities',
                [
                    'json' => $this->getExampleWritePayload(
                        [
                            'location' => null,
                        ]
                    ),
                ]
            )
        ;

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'title' => 'An error occurred',
            'detail' => 'location: This value should not be null.',
        ]);
    }

    public function testCreateActivityValidatesLocationMaxLength() {
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request(
                'POST',
                '/activities',
                [
                    'json' => $this->getExampleWritePayload(
                        [
                            'location' => str_repeat('a', 65),
                        ]
                    ),
                ]
            )
        ;

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'violations' => [
                [
                    'propertyPath' => 'location',
                    'message' => 'This value is too long. It should have 64 characters or less.',
                ],
            ],
        ]);
    }

    public function testCreateActivityCleansForbiddenCharactersFromLocation() {
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request(
                'POST',
                '/activities',
                [
                    'json' => $this->getExampleWritePayload(
                        [
                            'location' => "this\n\t\u{202E} is 'a' <sample> text😀 \\",
                        ]
                    ),
                ]
            )
        ;

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains($this->getExampleReadPayload([
            'location' => "this is 'a' <sample> text😀 \\",
        ]));
    }

    public function testCreateActivityTrimsLocation() {
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request(
                'POST',
                '/activities',
                [
                    'json' => $this->getExampleWritePayload(
                        [
                            'location' => str_repeat('a', 64)." \t",
                        ]
                    ),
                ]
            )
        ;

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains($this->getExampleReadPayload([
            'location' => str_repeat('a', 64),
        ]));
    }

    public function testCreateActivityCopiesContentFromCategory() {
        $response = static::createClientWithCredentials()->request('POST', '/activities', ['json' => $this->getExampleWritePayload()]);

        $id = $response->toArray()['id'];
        $this->getEntityManager()->getRepository(Activity::class)->find($id);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['_embedded' => [
            'contentNodes' => [
                // copy of columnLayout1
                [
                    '_links' => [
                        'contentType' => [
                            'href' => $this->getIriFor('contentTypeColumnLayout'),
                        ],
                    ],
                    'data' => [
                        'columns' => [
                            [
                                'slot' => '1',
                                'width' => 12,
                            ],
                        ],
                    ],
                    'slot' => null,
                    'position' => 0,
                    'instanceName' => 'columnLayout2',
                    'contentTypeName' => 'ColumnLayout',
                ],

                // copy of columnLayoutChild1
                [
                    '_links' => [
                        'contentType' => [
                            'href' => $this->getIriFor('contentTypeColumnLayout'),
                        ],
                    ],
                    'data' => [
                        'columns' => [
                            [
                                'slot' => '1',
                                'width' => 12,
                            ],
                        ],
                    ],
                    'slot' => '2',
                    'position' => 0,
                    'instanceName' => 'columnLayout2Child',
                    'contentTypeName' => 'ColumnLayout',
                ],
            ],
        ]]);
    }

    public function testCreateActivityAllowsEmbeddingScheduleEntries() {
        static::createClientWithCredentials()->request(
            'POST',
            '/activities',
            ['json' => $this->getExampleWritePayload(
                [
                    'scheduleEntries' => [
                        [
                            'period' => $this->getIriFor('period1'),
                            'start' => '2023-05-01T15:00:00+00:00',
                            'end' => '2023-05-01T16:00:00+00:00',
                        ],
                    ],
                ],
                []
            )]
        );

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains([
            '_embedded' => [
                'scheduleEntries' => [
                    [
                        'start' => '2023-05-01T15:00:00+00:00',
                        'end' => '2023-05-01T16:00:00+00:00',
                    ],
                ],
            ],
        ]);
    }

    public function testCreateActivityValidatesScheduleEntries() {
        static::createClientWithCredentials()->request(
            'POST',
            '/activities',
            ['json' => $this->getExampleWritePayload(
                [
                    'scheduleEntries' => [
                        [
                            'period' => $this->getIriFor('period1camp2'),
                        ],
                    ],
                ],
                []
            )]
        );

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'violations' => [
                [
                    'propertyPath' => 'scheduleEntries[0].period',
                    'message' => 'Must belong to the same camp.',
                ],
            ],
        ]);
    }

    public function testCreateActivityRejectsLinkingExistingScheduleEntry() {
        static::createClientWithCredentials()->request(
            'POST',
            '/activities',
            ['json' => $this->getExampleWritePayload(
                [
                    'scheduleEntries' => [$this->getIriFor('scheduleEntry1period1camp1')],
                ],
                []
            )]
        );

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains(['violations' => [['propertyPath' => 'scheduleEntries[0]']]]);
    }

    public function testCreateActivityValidatesMissingScheduleEntries() {
        static::createClientWithCredentials()->request(
            'POST',
            '/activities',
            ['json' => $this->getExampleWritePayload(
                [
                    'scheduleEntries' => [],
                ],
                []
            )]
        );

        $this->assertResponseStatusCodeSame(422);
    }

    public function testCreateActivityFromCopySourceValidatesAccess() {
        static::createClientWithCredentials(['email' => static::$fixtures['user8memberOnlyInCamp2']->getEmail()])->request(
            'POST',
            '/activities',
            ['json' => $this->getExampleWritePayload(
                [
                    'copyActivitySource' => $this->getIriFor('activity1'),
                    'category' => $this->getIriFor('category1camp2'),
                    'scheduleEntries' => [
                        [
                            'period' => $this->getIriFor('period1camp2'),
                            'start' => '2023-03-25T15:00:00+00:00',
                            'end' => '2023-03-25T16:00:00+00:00',
                        ],
                    ],
                ],
                []
            )]
        );

        // No Access on activity1 -> BadRequest
        $this->assertResponseStatusCodeSame(400);
    }

    public function testCopyActivityPreservesYSActivityCharacteristics() {
        $source = $this->getEntityManager()->find(MultiSelect::class, static::getFixture('multiSelect1')->getId());
        $source->contentType = $this->getEntityManager()->find(ContentType::class, static::getFixture('contentTypeYSActivityCharacteristics')->getId());
        $source->data = ['options' => [
            'outdoorTechnique' => ['checked' => true],
            'travellingSafety' => ['checked' => false],
            'gamesAndSports' => ['checked' => true],
            'gettingInvolved' => ['checked' => false],
            'community' => ['checked' => true],
            'natureAndEnvironment' => ['checked' => false],
        ]];
        $this->getEntityManager()->flush();

        $response = static::createClientWithCredentials()->request('POST', '/activities', [
            'json' => $this->getExampleWritePayload([
                'copyActivitySource' => $this->getIriFor('activity1'),
                'category' => $this->getIriFor('category1'),
            ]),
        ]);
        $this->assertResponseStatusCodeSame(201);
        $nodes = array_values(array_filter(
            $response->toArray()['_embedded']['contentNodes'],
            fn ($node) => 'YSActivityCharacteristics' === $node['contentTypeName']
        ));
        $this->assertCount(1, $nodes);
        $this->assertNotSame($source->getId(), $nodes[0]['id']);
        $this->assertEquals($source->data, $nodes[0]['data']);
    }

    public function testCreateActivityFromCopySourceWithinSameCamp() {
        $response = static::createClientWithCredentials()->request(
            'POST',
            '/activities',
            ['json' => $this->getExampleWritePayload(
                [
                    'copyActivitySource' => $this->getIriFor('activity1'),
                    'category' => $this->getIriFor('category1'),
                ],
                []
            )]
        );

        // Activity created
        $this->assertResponseStatusCodeSame(201);
        $responseArray = $response->toArray();
        $contentNodes = $responseArray['_embedded']['contentNodes'];

        // Embedded MaterialNode -> MaterialItems
        // Test MaterialList is not nulled
        $materialNodes = array_filter($contentNodes, fn ($cn) => 'Material' == $cn['contentTypeName']);
        $this->assertCount(1, $materialNodes);

        $materialNode = reset($materialNodes);
        $materialItems = $materialNode['_embedded']['materialItems'];
        $this->assertCount(1, $materialItems);

        $materialItem = reset($materialItems);
        $this->assertEquals($this->getIriFor('materialList1'), $materialItem['_links']['materialList']['href']);

        // Embedded ChecklistNode -> ChecklistItems
        // Test ChecklistItem connections are copied
        $checklistNodes = array_filter($contentNodes, fn ($cn) => 'Checklist' == $cn['contentTypeName']);
        $this->assertCount(1, $checklistNodes);

        $checklistNodeId = reset($checklistNodes)['id'];
        $checklistNode = $this->getEntityManager()->getRepository(ChecklistNode::class)->find($checklistNodeId);

        $connectedChecklistItems = $checklistNode->getChecklistItems();
        $this->assertCount(1, $connectedChecklistItems);
        $connectedChecklistItem = reset($connectedChecklistItems);

        $this->assertSame($this->getIriFor('checklistItem1_1_1'), $this->getIriFor($connectedChecklistItem));
    }

    public function testCreateActivityFromCopySourceCopiesYsPhysicalActivityDurationMinutesContentNode() {
        $response = static::createClientWithCredentials()->request(
            'POST',
            '/activities',
            ['json' => $this->getExampleWritePayload(
                [
                    'copyActivitySource' => $this->getIriFor('activity1'),
                    'category' => $this->getIriFor('category1'),
                    'scheduleEntries' => [
                        [
                            'period' => $this->getIriFor('period1'),
                            'start' => '2023-05-01T15:00:00+00:00',
                            'end' => '2023-05-01T16:00:00+00:00',
                            'ysPhysicalActivityDurationMinutes' => 60,
                        ],
                        [
                            'period' => $this->getIriFor('period1'),
                            'start' => '2023-05-02T15:00:00+00:00',
                            'end' => '2023-05-02T16:00:00+00:00',
                        ],
                    ],
                ],
                []
            )]
        );

        $this->assertResponseStatusCodeSame(201);
        $responseArray = $response->toArray();

        $contentNodes = $responseArray['_embedded']['contentNodes'];
        $physicalActivityDurationNodes = array_filter($contentNodes, fn ($cn) => 'YSPhysicalActivityDuration' == $cn['contentTypeName']);
        $this->assertCount(1, $physicalActivityDurationNodes);
        $this->assertNull(reset($physicalActivityDurationNodes)['data']);

        $scheduleEntries = $responseArray['_embedded']['scheduleEntries'];
        $this->assertSame([60, null], array_map(fn ($se) => $se['ysPhysicalActivityDurationMinutes'], $scheduleEntries));
    }

    public function testCreateActivityFromCopySourceRejectsInvalidYsPhysicalActivityDurationMinutes() {
        static::createClientWithCredentials()->request('POST', '/activities', ['json' => $this->getExampleWritePayload([
            'copyActivitySource' => $this->getIriFor('activity1'),
            'category' => $this->getIriFor('category1'),
            'scheduleEntries' => [[
                'period' => $this->getIriFor('period1'),
                'start' => '2023-05-01T15:00:00+00:00',
                'end' => '2023-05-01T16:00:00+00:00',
                'ysPhysicalActivityDurationMinutes' => 42,
            ]],
        ])]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'violations' => [
                [
                    'propertyPath' => 'scheduleEntries[0].ysPhysicalActivityDurationMinutes',
                    'message' => 'The value you selected is not a valid choice.',
                ],
            ],
        ]);
    }

    public function testCreateActivityFromCopySourceAcrossCamp() {
        $response = static::createClientWithCredentials()->request(
            'POST',
            '/activities',
            ['json' => $this->getExampleWritePayload(
                [
                    'copyActivitySource' => $this->getIriFor('activity1'),
                    'category' => $this->getIriFor('category1camp2'),
                    'scheduleEntries' => [
                        [
                            'period' => $this->getIriFor('period1camp2'),
                            'start' => '2023-03-25T15:00:00+00:00',
                            'end' => '2023-03-25T16:00:00+00:00',
                        ],
                    ],
                ],
                []
            )]
        );

        // Activity created
        $this->assertResponseStatusCodeSame(201);
        $responseArray = $response->toArray();
        $contentNodes = $responseArray['_embedded']['contentNodes'];

        // Embedded MaterialNode -> MaterialItems
        // Test MaterialList is nulled
        $materialNodes = array_filter($contentNodes, fn ($cn) => 'Material' == $cn['contentTypeName']);
        $this->assertCount(1, $materialNodes);

        $materialNode = reset($materialNodes);
        $materialItems = $materialNode['_embedded']['materialItems'];
        $this->assertCount(1, $materialItems);

        $materialItem = reset($materialItems);
        $this->assertNull($materialItem['_links']['materialList']);

        // Embedded ChecklistNode -> ChecklistItems
        // Test ChecklistItem connections are not copied because no matching checklist items are present in target camp
        $checklistNodes = array_filter($contentNodes, fn ($cn) => 'Checklist' == $cn['contentTypeName']);
        $this->assertCount(1, $checklistNodes);

        $checklistNodeId = reset($checklistNodes)['id'];
        $checklistNode = $this->getEntityManager()->getRepository(ChecklistNode::class)->find($checklistNodeId);

        $connectedChecklistItems = $checklistNode->getChecklistItems();
        $this->assertCount(0, $connectedChecklistItems);
    }

    /**
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     */
    public function testCreateResponseStructureMatchesReadResponseStructure() {
        $client = static::createClientWithCredentials();
        $client->disableReboot();
        $createResponse = $client->request(
            'POST',
            '/activities',
            [
                'json' => $this->getExampleWritePayload(),
            ]
        );

        $this->assertResponseStatusCodeSame(201);

        $createArray = $createResponse->toArray();
        $newItemLink = $createArray['_links']['self']['href'];
        $getItemResponse = $client->request('GET', $newItemLink);

        assertThat($createArray, CompatibleHalResponse::isHalCompatibleWith($getItemResponse->toArray()));
    }

    #[\Override]
    public function getExampleWritePayload($attributes = [], $except = []) {
        return $this->getExamplePayload(
            Activity::class,
            Post::class,
            array_merge([
                'copyActivitySource' => null,
                'category' => $this->getIriFor('category1'),
                'progressLabel' => null,
                'scheduleEntries' => [
                    [
                        'period' => $this->getIriFor('period1'),
                        'start' => '2023-05-01T15:00:00+00:00',
                        'end' => '2023-05-01T16:00:00+00:00',
                    ],
                ],
            ], $attributes),
            [],
            $except
        );
    }

    public function getExampleReadPayload($attributes = [], $except = []) {
        return $this->getExamplePayload(
            Activity::class,
            Get::class,
            $attributes,
            [
                'category',
                'progressLabel',
                'camp',
                'rootContentNode',
            ],
            $except
        );
    }

    public function testCreateActivityPurgesAllScheduleEntryNumbersInAffectedPeriods() {
        $client = static::createClientWithCredentials();
        $cacheManager = $this->mockCacheManager();

        $client->request('POST', '/activities', ['json' => $this->getExampleWritePayload([
            'scheduleEntries' => [
                [
                    'period' => $this->getIriFor('period1'),
                    'start' => '2023-05-01T15:00:00+00:00',
                    'end' => '2023-05-01T16:00:00+00:00',
                ],
                [
                    'period' => $this->getIriFor('period2'),
                    'start' => '2023-04-15T15:00:00+00:00',
                    'end' => '2023-04-15T16:00:00+00:00',
                ],
            ],
        ])]);

        $this->assertResponseStatusCodeSame(201);
        $tags = $cacheManager->getInvalidatedTags();
        self::assertContains(static::getFixture('period1')->getId().'^scheduleEntryNumbers', $tags);
        self::assertContains(static::getFixture('period2')->getId().'^scheduleEntryNumbers', $tags);
    }
}
