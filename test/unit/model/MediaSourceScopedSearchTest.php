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

namespace oat\taoMediaManager\test\unit\model;

use core_kernel_classes_Class;
use core_kernel_classes_Resource;
use oat\generis\model\OntologyRdfs;
use oat\generis\model\kernel\persistence\smoothsql\search\filter\Filter;
use oat\generis\model\kernel\persistence\smoothsql\search\filter\FilterOperator;
use oat\generis\test\TestCase;
use oat\taoMediaManager\model\MediaSource;
use oat\taoMediaManager\model\TaoMediaOntology;

class MediaSourceScopedSearchTest extends TestCase
{
    private const SCOPE_URI = 'http://example.test#Media';

    public function testScopedSearchFiltersMissingMimeBeforeApplyingPagination(): void
    {
        $this->assertScopedSearchUsesHydrationEligibleFilters([]);
    }

    public function testScopedSearchPreservesRequestedMimeFilters(): void
    {
        $this->assertScopedSearchUsesHydrationEligibleFilters(['image/png', 'video/mp4']);
    }

    public function testScopedSearchCanSkipUnusedTotals(): void
    {
        $class = $this->createMock(core_kernel_classes_Class::class);
        $class->expects($this->once())->method('searchInstances')->willReturn([]);
        $class->expects($this->never())->method('countInstances');

        $mediaSource = $this->getMockBuilder(MediaSource::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getClass'])
            ->getMock();
        $mediaSource->expects($this->once())->method('getClass')->with(self::SCOPE_URI)->willReturn($class);

        $result = $mediaSource->searchScopedMediaInstances(
            self::SCOPE_URI,
            ['application/qti+xml'],
            0,
            200,
            'label',
            'asc',
            false
        );

        $this->assertSame(['rows' => [], 'total' => 0], $result);
    }

    /** @param string[] $mimeFilters */
    private function assertScopedSearchUsesHydrationEligibleFilters(array $mimeFilters): void
    {
        $resource = $this->createMock(core_kernel_classes_Resource::class);
        $resource->method('getUri')->willReturn('http://example.test#asset');
        $resource->method('getLabel')->willReturn('asset');

        $class = $this->createMock(core_kernel_classes_Class::class);
        $filtersMatcher = $this->callback(function (array $filters) use ($mimeFilters): bool {
            $filters = array_values($filters);
            if (
                $filters === []
                || !($filters[0] instanceof Filter)
                || $filters[0]->getKey() !== TaoMediaOntology::PROPERTY_MIME_TYPE
                || $filters[0]->getOperator() !== FilterOperator::createIsNotNull()->getValue()
            ) {
                return false;
            }

            $linkFilterIndex = 1;
            if ($mimeFilters !== []) {
                if (
                    !isset($filters[1])
                    || !$filters[1] instanceof Filter
                    || $filters[1]->getKey() !== TaoMediaOntology::PROPERTY_MIME_TYPE
                    || $filters[1]->getOperator() !== FilterOperator::createEqual()->getValue()
                    || $filters[1]->getValue() !== $mimeFilters[0]
                    || $filters[1]->getOrConditionValues() !== array_slice($mimeFilters, 1)
                ) {
                    return false;
                }
                $linkFilterIndex = 2;
            }

            $linkFilters = array_slice($filters, $linkFilterIndex);

            return count($linkFilters) === 2
                && $linkFilters[0] instanceof Filter
                && $linkFilters[0]->getKey() === TaoMediaOntology::PROPERTY_LINK
                && $linkFilters[0]->getOperator() === FilterOperator::createIsNotNull()->getValue()
                && $linkFilters[1] instanceof Filter
                && $linkFilters[1]->getKey() === TaoMediaOntology::PROPERTY_LINK
                && $linkFilters[1]->getOperator() === FilterOperator::createDifferent()->getValue();
        });

        $class->expects($this->once())
            ->method('searchInstances')
            ->with(
                $filtersMatcher,
                [
                    'recursive' => true,
                    'offset' => 10,
                    'limit' => 5,
                    'order' => OntologyRdfs::RDFS_LABEL,
                    'orderdir' => 'DESC',
                ]
            )
            ->willReturn([$resource]);
        $class->expects($this->once())
            ->method('countInstances')
            ->with($filtersMatcher, ['recursive' => true])
            ->willReturn(12);

        $mediaSource = $this->getMockBuilder(MediaSource::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getClass'])
            ->getMock();
        $mediaSource->expects($this->once())->method('getClass')->with(self::SCOPE_URI)->willReturn($class);

        $result = $mediaSource->searchScopedMediaInstances(
            self::SCOPE_URI,
            $mimeFilters,
            10,
            5,
            'label',
            'desc'
        );

        $this->assertSame([
            'rows' => [['id' => 'http://example.test#asset', 'label' => 'asset']],
            'total' => 12,
        ], $result);
    }
}
