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

namespace oat\taoMediaManager\model\relation\service;

use common_Exception;
use core_kernel_classes_Resource as Resource;
use oat\generis\model\data\Ontology;
use oat\taoQtiItem\model\qti\container\ContainerItemBody;
use oat\taoQtiItem\model\qti\Element;
use oat\taoQtiItem\model\qti\Item;
use oat\taoItems\model\TaoItemOntology;
use oat\taoQtiItem\model\qti\Service as ItemsService;
use oat\taoMediaManager\model\MediaSource;
use tao_helpers_Uri;

class ItemMediaCollector
{
    private Ontology $ontology;
    private ItemsService $itemsService;
    public function __construct(Ontology $ontology, ItemsService $itemsService)
    {
        $this->ontology = $ontology;
        $this->itemsService = $itemsService;
    }
    public function getItemMediaResources(string $itemUri): array
    {
        $mediaUris = [];
        $itemResource = $this->ontology->getResource($itemUri);
        $contentProperty = $itemResource->getProperty(TaoItemOntology::PROPERTY_ITEM_CONTENT);
        foreach ($itemResource->getUsedLanguages($contentProperty) as $language) {
            if ($itemResource->getPropertyValuesByLg($contentProperty, $language)->count() === 0) {
                continue;
            }
            // QTI reads can create storage for the session language. Read only
            // languages with existing content, including translated originals.
            $item = $this->itemsService->getDataItemByRdfItem($itemResource, $language);
            if ($item !== null) {
                $mediaUris = array_merge($mediaUris, $this->getMediaResources($item));
            }
        }

        return $mediaUris;
    }

    private function getMediaResources(Item $item): array
    {
        $mediaUris = [];
        $itemBody = $item->getBody();

        foreach ($this->getImgElements($itemBody) as $element) {
            $mediaUris[] = tao_helpers_Uri::decode(str_replace(
                MediaSource::SCHEME_NAME,
                '',
                $element->getAttributeValue('src')
            ));
        }

        foreach ($this->getSharedStimulus($itemBody) as $element) {
            $mediaUris[] = tao_helpers_Uri::decode(str_replace(
                MediaSource::SCHEME_NAME,
                '',
                $element->getAttributeValue('href')
            ));
        }

        foreach ((array) $item->getStylesheets() as $stylesheet) {
            $href = $stylesheet->getAttributeValue('href');

            if (strpos((string) $href, MediaSource::SCHEME_NAME) !== 0) {
                continue;
            }

            $mediaUris[] = tao_helpers_Uri::decode(str_replace(
                MediaSource::SCHEME_NAME,
                '',
                $href
            ));
        }

        return $mediaUris;
    }

    /**
     * @return Element[]
     * @throws common_Exception
     */
    private function getImgElements($itemBody): array
    {
        return $itemBody->getComposingElements('oat\taoQtiItem\model\qti\Img');
    }

    private function getSharedStimulus(ContainerItemBody $itemBody)
    {
        return $itemBody->getComposingElements('oat\taoQtiItem\model\qti\XInclude');
    }
}
