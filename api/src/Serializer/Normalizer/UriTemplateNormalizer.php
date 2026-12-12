<?php

namespace App\Serializer\Normalizer;

use ApiPlatform\Metadata\UrlGeneratorInterface;
use App\Metadata\Resource\Factory\UriTemplateFactory;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\String\Inflector\EnglishInflector;

/**
 * This class modifies the API entrypoint when retrieved in HAL JSON format (/index.jsonhal) to include URI templates, and additionally
 * makes sure that the relation names of the _links are in plural rather than the default singular of API platform.
 */
class UriTemplateNormalizer implements NormalizerInterface {
    public function __construct(
        private readonly NormalizerInterface $decorated,
        private readonly EnglishInflector $inflector,
        private readonly UriTemplateFactory $uriTemplateFactory,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function supportsNormalization($data, $format = null, array $context = []): bool {
        return $this->decorated->supportsNormalization($data, $format, $context);
    }

    public function normalize($data, $format = null, array $context = []): array|\ArrayObject|bool|float|int|string|null {
        $result = $this->decorated->normalize($data, $format, $context);
        $result['_links'] = ['self' => $result['_links']['self']];

        foreach ($this->uriTemplateFactory->getShortNames() as $shortName) {
            $this->addTemplatedLink($result['_links'], $shortName);
        }

        $result['_links']['login'] = ['href' => $this->urlGenerator->generate('authentication_token')];
        $result['_links']['oauthGoogle'] = ['href' => $this->urlGenerator->generate('connect_google_start').'{?callback}', 'templated' => true];
        $result['_links']['oauthPbsmidata'] = ['href' => $this->urlGenerator->generate('connect_pbsmidata_start').'{?callback}', 'templated' => true];
        $result['_links']['oauthCevidb'] = ['href' => $this->urlGenerator->generate('connect_cevidb_start').'{?callback}', 'templated' => true];
        $result['_links']['oauthJubladb'] = ['href' => $this->urlGenerator->generate('connect_jubladb_start').'{?callback}', 'templated' => true];
        $result['_links']['refreshToken'] = ['href' => $this->urlGenerator->generate('api_refresh_token')];
        $result['_links']['resetPassword'] = ['href' => $this->urlGenerator->generate('_api_/auth/reset_password{._format}_post').'{/id}', 'templated' => true];
        $result['_links']['resendActivation'] = ['href' => $this->urlGenerator->generate('_api_/auth/resend_activation{._format}_post'), 'templated' => false];

        return $result;
    }

    public function getSupportedTypes(?string $format): array {
        return $this->decorated->getSupportedTypes($format);
    }

    private function addTemplatedLink(array &$links, string $shortName): void {
        [$uriTemplate, $templated] = $this->uriTemplateFactory->createFromShortname($shortName, allowPostFallback: true);
        if (!$uriTemplate) {
            return;
        }

        // pluralize() will never return an empty array
        $rel = $this->inflector->pluralize($shortName)[0];

        $links[$rel] = $templated ? ['href' => $uriTemplate, 'templated' => true] : ['href' => $uriTemplate];
    }
}
