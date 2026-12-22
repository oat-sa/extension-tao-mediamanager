<?php

/**
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License as published by the Free Software
 * Foundation; version 2 of the License.
 */

declare(strict_types=1);

namespace oat\taoMediaManager\test\unit\model;

use core_kernel_classes_Resource;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ZipExporterSelectionTest extends TestCase
{
    private const FIRST_URI = 'http://example.test/assets#first';
    private const SECOND_URI = 'http://example.test/assets#second';
    private const UNSELECTED_URI = 'http://example.test/assets#unselected';
    private const FILENAME = 'selected-assets';
    private const ZIP_PATH = '/tmp/selected-assets.zip';

    private ZipExporterTester $sut;

    public function setUp(): void
    {
        $this->sut = $this->getMockBuilder(ZipExporterTester::class)
            ->onlyMethods(['createZipFile'])
            ->getMock();
    }

    public function testExportsEverySelectedResourceInsteadOfTheLegacyId(): void
    {
        $this->expectSelectedResources([self::FIRST_URI, self::SECOND_URI]);

        $report = $this->sut->export([
            'filename' => self::FILENAME,
            'id' => self::UNSELECTED_URI,
            'instances' => [self::FIRST_URI, self::SECOND_URI],
        ], '/tmp');

        $this->assertSame(self::ZIP_PATH, $report->getData());
    }

    public function testAcceptsClassExpandedResourcesAndRemovesDuplicateUris(): void
    {
        $resource = $this->createMock(core_kernel_classes_Resource::class);
        $resource->method('getUri')->willReturn(self::FIRST_URI);
        $this->expectSelectedResources([self::FIRST_URI, self::SECOND_URI]);

        $report = $this->sut->export([
            'filename' => self::FILENAME,
            'instances' => [$resource, self::FIRST_URI, self::SECOND_URI],
        ], '/tmp');

        $this->assertSame(self::ZIP_PATH, $report->getData());
    }

    public function testEmptySelectionDoesNotFallBackToTheLegacyId(): void
    {
        $this->sut->expects($this->never())->method('createZipFile');

        $report = $this->sut->export([
            'filename' => self::FILENAME,
            'id' => self::UNSELECTED_URI,
            'instances' => [],
        ], '/tmp');

        $this->assertSame('No media selected for export.', $report->getMessage());
    }

    public function testRejectsInvalidSelectedResourceIdentifiers(): void
    {
        $this->sut->expects($this->never())->method('createZipFile');
        $this->expectException(InvalidArgumentException::class);

        $this->sut->export([
            'filename' => self::FILENAME,
            'instances' => ['not-a-uri'],
        ], '/tmp');
    }

    private function expectSelectedResources(array $expectedUris): void
    {
        $this->sut->expects($this->once())
            ->method('createZipFile')
            ->with(self::FILENAME, [], $this->callback(function (array $files) use ($expectedUris): bool {
                $this->assertCount(1, $files);
                $resources = reset($files);
                $this->assertSame($expectedUris, array_map(
                    static fn (core_kernel_classes_Resource $resource): string => $resource->getUri(),
                    $resources
                ));

                return true;
            }))
            ->willReturn(self::ZIP_PATH);
    }
}
