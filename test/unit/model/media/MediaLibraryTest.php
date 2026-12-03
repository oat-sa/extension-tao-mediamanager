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

namespace oat\taoMediaManager\test\unit\model\media;

use oat\generis\model\kernel\persistence\smoothsql\search\ComplexSearchService;
use oat\search\base\QueryBuilderInterface;
use oat\search\base\QueryInterface;
use oat\search\base\SearchGateWayInterface;
use oat\tao\model\media\MediaManagement;
use oat\taoMediaManager\model\MediaSource;
use oat\taoMediaManager\model\media\MediaLibrary;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use tao_helpers_Uri;

class MediaLibraryTest extends TestCase
{
    public function testFindAssetUriByContentReturnsMatchingAssetUri(): void
    {
        $candidateUri = 'http://example.com/assets/reusable.css';
        $content = 'body { color: red; }';
        $candidate = $this->createCandidate($candidateUri);

        $mediaSource = $this->createMock(MediaManagement::class);
        $mediaSource->method('getFileInfo')->with($candidateUri)->willReturn(['link' => 'x']);
        $mediaSource->method('getFileStream')->with($candidateUri)->willReturn(
            $this->createStreamMock($content)
        );

        $subject = $this->createSubject([$candidate], $mediaSource);

        $this->assertSame(
            MediaSource::SCHEME_NAME . tao_helpers_Uri::encode($candidateUri),
            $subject->findAssetUriByContent('reusable.css', 'text/css', $content)
        );
    }

    public function testFindAssetUriByContentReturnsNullOnHashMismatch(): void
    {
        $candidateUri = 'http://example.com/assets/reusable.css';
        $candidate = $this->createCandidate($candidateUri);

        $mediaSource = $this->createMock(MediaManagement::class);
        $mediaSource->method('getFileInfo')->willReturn(['link' => 'x']);
        $mediaSource->method('getFileStream')->willReturn(
            $this->createStreamMock('a different content')
        );

        $subject = $this->createSubject([$candidate], $mediaSource);

        $this->assertNull(
            $subject->findAssetUriByContent('reusable.css', 'text/css', 'body { color: red; }')
        );
    }

    public function testFindAssetUriByContentSkipsCandidateWithoutLink(): void
    {
        $candidate = $this->createCandidate('http://example.com/assets/reusable.css');

        $mediaSource = $this->createMock(MediaManagement::class);
        $mediaSource->method('getFileInfo')->willReturn([]);
        $mediaSource->expects($this->never())->method('getFileStream');

        $subject = $this->createSubject([$candidate], $mediaSource);

        $this->assertNull(
            $subject->findAssetUriByContent('reusable.css', 'text/css', 'body { color: red; }')
        );
    }

    public function testFindAssetUriByContentSkipsThrowingCandidateAndReturnsNextMatch(): void
    {
        $throwingUri = 'http://example.com/assets/broken.css';
        $matchingUri = 'http://example.com/assets/reusable.css';
        $content = 'body { color: red; }';

        $candidates = [
            $this->createCandidate($throwingUri),
            $this->createCandidate($matchingUri),
        ];

        $mediaSource = $this->createMock(MediaManagement::class);
        $mediaSource->method('getFileInfo')->willReturnCallback(
            static function (string $uri) use ($throwingUri): array {
                if ($uri === $throwingUri) {
                    throw new \RuntimeException('Unable to read file info');
                }

                return ['link' => 'x'];
            }
        );
        $mediaSource->method('getFileStream')->willReturnCallback(
            function (string $uri) use ($content): StreamInterface {
                return $this->createStreamMock($content);
            }
        );

        $subject = $this->createSubject($candidates, $mediaSource);

        $this->assertSame(
            MediaSource::SCHEME_NAME . tao_helpers_Uri::encode($matchingUri),
            $subject->findAssetUriByContent('reusable.css', 'text/css', $content)
        );
    }

    /**
     * @param object[] $candidates
     */
    private function createSubject(array $candidates, MediaManagement $mediaSource): MediaLibrary
    {
        $queryBuilder = $this->createMock(QueryBuilderInterface::class);
        $criteria = $this->createMock(QueryInterface::class);

        $gateway = $this->createMock(SearchGateWayInterface::class);
        $gateway->method('search')->willReturn(new \ArrayIterator($candidates));

        $complexSearchService = $this->createMock(ComplexSearchService::class);
        $complexSearchService->method('query')->willReturn($queryBuilder);
        $complexSearchService->method('searchType')->willReturn($criteria);
        $complexSearchService->method('getGateway')->willReturn($gateway);

        return new MediaLibrary($complexSearchService, $mediaSource);
    }

    private function createStreamMock(string $content): StreamInterface
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn($content);

        return $stream;
    }

    /**
     * @return object
     */
    private function createCandidate(string $uri): object
    {
        return new class ($uri) {
            private string $uri;

            public function __construct(string $uri)
            {
                $this->uri = $uri;
            }

            public function getUri(): string
            {
                return $this->uri;
            }
        };
    }
}
