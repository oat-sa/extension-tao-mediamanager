<?php

/**
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; under version 2
 * of the License (non-upgradable).
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 31 Milk St # 960789 Boston, MA 02196 USA.
 *
 * Copyright (c) 2026 (original work) Open Assessment Technologies SA;
 */

declare(strict_types=1);

namespace oat\taoMediaManager\model\media;

use core_kernel_classes_Property;
use core_kernel_classes_Resource;
use oat\generis\model\kernel\persistence\smoothsql\search\ComplexSearchService;
use oat\generis\model\OntologyRdfs;
use oat\search\helper\SupportedOperatorHelper;
use oat\tao\model\media\MediaManagement;
use oat\tao\model\media\MediaService;
use oat\taoItems\model\media\MediaLibraryInterface;
use oat\taoMediaManager\model\MediaSource;
use oat\taoMediaManager\model\TaoMediaOntology;
use tao_helpers_Uri;

/**
 * Media-library side of the media asset lookup: finds reusable assets by
 * file name, MIME type and identical content, and normalises stored MIME types.
 */
class MediaLibrary implements MediaLibraryInterface
{
    private ComplexSearchService $complexSearchService;

    private ?MediaManagement $mediaSource;

    public function __construct(
        ComplexSearchService $complexSearchService,
        ?MediaManagement $mediaSource = null
    ) {
        $this->complexSearchService = $complexSearchService;
        $this->mediaSource = $mediaSource;
    }

    public function findAssetUriByContent(string $fileName, string $mimeType, string $content): ?string
    {
        $contentHash = hash('sha256', $content);

        foreach ($this->findCandidates($fileName, $mimeType) as $candidate) {
            if ($this->matchesContent($candidate, $contentHash)) {
                return $this->buildUri($candidate);
            }
        }

        return null;
    }

    public function ensureMimeType(string $assetUri, string $mimeType): void
    {
        if (strpos($assetUri, MediaSource::SCHEME_NAME) === 0) {
            $assetUri = tao_helpers_Uri::decode(substr($assetUri, strlen(MediaSource::SCHEME_NAME)));
        }

        $resource = new core_kernel_classes_Resource($assetUri);

        if (!$resource->exists()) {
            return;
        }

        $property = new core_kernel_classes_Property(TaoMediaOntology::PROPERTY_MIME_TYPE);
        $current = strtolower(trim(explode(';', (string) $resource->getOnePropertyValue($property))[0]));

        if ($current !== $mimeType) {
            $resource->editPropertyValues($property, $mimeType);
        }
    }

    private function getMediaSource(): ?MediaManagement
    {
        if ($this->mediaSource === null) {
            $sources = MediaService::singleton()->getWritableSources();
            $this->mediaSource = array_shift($sources);
        }

        return $this->mediaSource;
    }

    private function findCandidates(string $fileName, string $mimeType): array
    {
        $complexSearch = $this->complexSearchService;
        $queryBuilder = $complexSearch->query();
        $criteria = $complexSearch->searchType(
            $queryBuilder,
            TaoMediaOntology::CLASS_URI_MEDIA_ROOT,
            true
        );
        $criteria->addCriterion(OntologyRdfs::RDFS_LABEL, SupportedOperatorHelper::EQUAL, $fileName);
        $criteria->addCriterion(TaoMediaOntology::PROPERTY_MIME_TYPE, SupportedOperatorHelper::EQUAL, $mimeType);
        $queryBuilder->setCriteria($criteria);

        $result = $complexSearch->getGateway()->search($queryBuilder);

        if ($result instanceof \Traversable) {
            return iterator_to_array($result, false);
        }

        return (array) $result;
    }

    private function matchesContent(object $candidate, string $contentHash): bool
    {
        $mediaSource = $this->getMediaSource();

        if ($mediaSource === null) {
            return false;
        }

        try {
            $fileInfo = $mediaSource->getFileInfo($candidate->getUri());

            if (!isset($fileInfo['link'])) {
                return false;
            }

            $stream = $mediaSource->getFileStream($candidate->getUri());

            return hash('sha256', $stream->getContents()) === $contentHash;
        } catch (\Throwable $exception) {
            return false;
        }
    }

    private function buildUri(object $candidate): string
    {
        return MediaSource::SCHEME_NAME . tao_helpers_Uri::encode($candidate->getUri());
    }
}
