<?php

/**
 * SPDX-FileCopyrightText: 2026 Open Assessment Technologies S.A.
 * Copyright (C) 2026 (original work) Open Assessment Technologies S.A.
 *
 * SPDX-License-Identifier: AGPL-3.0-only OR LicenseRef-TAO-Commercial-License
 */

declare(strict_types=1);

namespace oat\taoMediaManager\test\unit\model\classes\ServiceProvider;

use oat\tao\model\resources\Service\ClassCopier;
use oat\tao\model\resources\Service\ClassCopierProxy;
use oat\tao\model\resources\Service\InstanceCopier;
use oat\tao\model\resources\Service\InstanceCopierProxy;
use oat\tao\model\resources\Service\InstanceMetadataCopier;
use oat\tao\model\resources\Service\TranslationCopyService;
use oat\taoMediaManager\model\classes\ServiceProvider\MediaServiceProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

class MediaServiceProviderTest extends TestCase
{
    public function testAssetCopyAndHierarchyShareTranslationAwareInstanceCopier(): void
    {
        $container = new ContainerBuilder();
        foreach ([InstanceMetadataCopier::class, InstanceCopierProxy::class, ClassCopierProxy::class] as $service) {
            $container->register($service, $service);
        }
        $instanceof = [];
        $configurator = new ContainerConfigurator(
            $container,
            new PhpFileLoader($container, new FileLocator()),
            $instanceof,
            __DIR__,
            __FILE__
        );

        (new MediaServiceProvider())($configurator);

        $instanceCopier = $container->getDefinition(InstanceCopier::class . '::ASSETS');
        $this->assertEquals(new Reference(TranslationCopyService::class), $instanceCopier->getArgument(2));
        $classCopier = $container->getDefinition(ClassCopier::class . '::ASSETS');
        $this->assertEquals(new Reference(InstanceCopier::class . '::ASSETS'), $classCopier->getArgument(2));
    }
}
