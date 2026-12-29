<?php

namespace App\Tests\HttpCache;

use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\HttpCache\HttpCacheConfigResolver;
use App\HttpCache\ResponseTagger;
use App\HttpCache\SecurityVoterTagger;
use FOS\HttpCacheBundle\Http\SymfonyResponseTagger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @internal
 */
class SecurityVoterTaggerTest extends TestCase {
    public function testResponseCachedPerUserIsTaggedWithAccessRules() {
        $operation = new GetCollection(name: 'per_user', extraProperties: ['http_cache' => ['mode' => 'user']]);
        $request = new Request(attributes: [
            '_api_resource_class' => 'Dummy',
            '_api_operation_name' => $operation->getName(),
            '_api_operation' => $operation,
        ]);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $responseTagger = $this->createMock(ResponseTagger::class);
        $responseTagger->expects($this->once())->method('addTags')->with(['campCollaboration1']);

        $tagger = new SecurityVoterTagger(
            $responseTagger,
            $this->createStub(SymfonyResponseTagger::class),
            new HttpCacheConfigResolver($this->createStub(ResourceMetadataCollectionFactoryInterface::class)),
            $requestStack,
        );

        $tagger->addTags(['campCollaboration1']);
    }
}
