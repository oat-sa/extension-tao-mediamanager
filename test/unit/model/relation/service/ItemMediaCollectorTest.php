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
 * Copyright (c) 2025 (original work) Open Assessment Technologies SA;
 */

declare(strict_types=1);

namespace oat\taoMediaManager\test\unit\model\relation\service;

use core_kernel_classes_Resource as Resource;
use oat\generis\model\data\Ontology;
use oat\taoMediaManager\model\relation\service\ItemMediaCollector;
use oat\taoQtiItem\model\qti\container\ContainerItemBody;
use oat\taoQtiItem\model\qti\Element;
use oat\taoQtiItem\model\qti\Item;
use oat\taoQtiItem\model\qti\Service as ItemsService;
use oat\taoQtiItem\model\qti\Stylesheet;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ItemMediaCollectorTest extends TestCase
{
    private Ontology|MockObject $ontologyMock;
    private ItemsService|MockObject $itemsServiceMock;
    private ItemMediaCollector $subject;

    public function setUp(): void
    {
        $this->ontologyMock = $this->createMock(Ontology::class);
        $this->itemsServiceMock = $this->createMock(ItemsService::class);
        $this->subject = new ItemMediaCollector(
            $this->ontologyMock,
            $this->itemsServiceMock
        );
    }

    public function testTranslatedSourceIsReadOnlyInItsExistingContentLanguage(): void
    {
        $source = $this->createSourceResource(['fr-FR']);
        $source->expects($this->never())->method('setPropertyValueByLg');
        $this->ontologyMock->method('getResource')->with('translated')->willReturn($source);
        $item = $this->createMock(Item::class);
        $body = $this->createMock(ContainerItemBody::class);
        $item->method('getBody')->willReturn($body);
        $body->method('getComposingElements')->willReturn([]);
        $this->itemsServiceMock->expects($this->once())->method('getDataItemByRdfItem')
            ->with($source, 'fr-FR')->willReturn($item);

        $this->assertSame([], $this->subject->getItemMediaResources('translated'));
    }

    public function testEmptyItemDoesNotCreateStorageInCurrentSessionLanguage(): void
    {
        $this->ontologyMock->method('getResource')->willReturn($this->createSourceResource([]));
        $this->itemsServiceMock->expects($this->never())->method('getDataItemByRdfItem');

        $this->assertSame([], $this->subject->getItemMediaResources('empty'));
    }

    public function testEveryExistingLanguageIsReadExplicitly(): void
    {
        $source = $this->createSourceResource(['en-US', 'fr-FR']);
        $this->ontologyMock->method('getResource')->willReturn($source);
        $languages = [];
        $this->itemsServiceMock->expects($this->exactly(2))->method('getDataItemByRdfItem')
            ->willReturnCallback(static function ($resource, string $language) use (&$languages) {
                $languages[] = $language;

                return null;
            });

        $this->assertSame([], $this->subject->getItemMediaResources('multilingual'));
        $this->assertSame(['en-US', 'fr-FR'], $languages);
    }

    private function createSourceResource(array $languages): Resource
    {
        $resource = $this->createMock(Resource::class);
        $property = $this->createMock(\core_kernel_classes_Property::class);
        $resource->method('getProperty')->willReturn($property);
        $resource->method('getUsedLanguages')->with($property)->willReturn($languages);
        $values = $this->createMock(\common_Collection::class);
        $values->method('count')->willReturn(1);
        $resource->method('getPropertyValuesByLg')->willReturn($values);

        return $resource;
    }

    public function testGetItemMediaResources(): void
    {
        $resourceMock = $this->createSourceResource(['en-US']);
        $itemMock = $this->createMock(Item::class);
        $bodyMock = $this->createMock(ContainerItemBody::class);
        $elementMock = $this->createMock(Element::class);


        $this->ontologyMock->expects($this->once())
            ->method('getResource')
            ->with('itemUri')
            ->willReturn($resourceMock);

        $this->itemsServiceMock->expects($this->once())
            ->method('getDataItemByRdfItem')
            ->with($resourceMock, 'en-US')
            ->willReturn($itemMock);

        $itemMock->expects($this->once())
            ->method('getBody')
            ->willReturn($bodyMock);

        $bodyMock->expects($this->exactly(2))
            ->method('getComposingElements')
            ->willReturn([$elementMock]);

        $elementMock->expects($this->exactly(2))
            ->method('getAttributeValue')
            ->willReturn('taomedia://mediamanager/http_some_decoded_uri');

        $this->assertEquals(
            ['http_some_decoded_uri', 'http_some_decoded_uri'],
            $this->subject->getItemMediaResources('itemUri')
        );
    }

    public function testGetItemMediaResourcesIncludesStylesheetReferences(): void
    {
        $encodedAssetUri = 'https_2_example_0_com_1_assets_1_pci-manager_0_css';

        $resourceMock = $this->createSourceResource(['en-US']);
        $itemMock = $this->createMock(Item::class);
        $bodyMock = $this->createMock(ContainerItemBody::class);
        $stylesheetMock = $this->createMock(Stylesheet::class);

        $this->ontologyMock->expects($this->once())
            ->method('getResource')
            ->with('itemUri')
            ->willReturn($resourceMock);

        $this->itemsServiceMock->expects($this->once())
            ->method('getDataItemByRdfItem')
            ->with($resourceMock, 'en-US')
            ->willReturn($itemMock);

        $itemMock->expects($this->once())
            ->method('getBody')
            ->willReturn($bodyMock);

        $itemMock->expects($this->once())
            ->method('getStylesheets')
            ->willReturn([$stylesheetMock]);

        $bodyMock->expects($this->exactly(2))
            ->method('getComposingElements')
            ->willReturn([]);

        $stylesheetMock->expects($this->once())
            ->method('getAttributeValue')
            ->with('href')
            ->willReturn('taomedia://mediamanager/' . $encodedAssetUri);

        $this->assertSame(
            ['https://example.com/assets/pci-manager.css'],
            $this->subject->getItemMediaResources('itemUri')
        );
    }

    public function testGetItemMediaResourcesIgnoresRelativeStylesheetReferences(): void
    {
        $resourceMock = $this->createSourceResource(['en-US']);
        $itemMock = $this->createMock(Item::class);
        $bodyMock = $this->createMock(ContainerItemBody::class);
        $stylesheetMock = $this->createMock(Stylesheet::class);

        $this->ontologyMock->expects($this->once())
            ->method('getResource')
            ->with('itemUri')
            ->willReturn($resourceMock);

        $this->itemsServiceMock->expects($this->once())
            ->method('getDataItemByRdfItem')
            ->with($resourceMock, 'en-US')
            ->willReturn($itemMock);

        $itemMock->expects($this->once())
            ->method('getBody')
            ->willReturn($bodyMock);

        $itemMock->expects($this->once())
            ->method('getStylesheets')
            ->willReturn([$stylesheetMock]);

        $bodyMock->expects($this->exactly(2))
            ->method('getComposingElements')
            ->willReturn([]);

        $stylesheetMock->expects($this->once())
            ->method('getAttributeValue')
            ->with('href')
            ->willReturn('pci-manager.css');

        $this->assertSame(
            [],
            $this->subject->getItemMediaResources('itemUri')
        );
    }
}
