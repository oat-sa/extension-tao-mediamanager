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
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 *
 * Copyright (c) 2026 (original work) Open Assessment Technologies SA;
 */

declare(strict_types=1);

namespace oat\taoMediaManager\model\task;

use common_Utils as Utils;
use DomainException;
use oat\generis\model\data\Ontology;
use oat\oatbox\extension\AbstractAction;
use oat\oatbox\reporting\Report;
use oat\oatbox\session\SessionService;
use oat\tao\model\accessControl\ActionAccessControl;
use oat\tao\model\accessControl\Context;
use oat\tao\model\accessControl\PermissionChecker;
use oat\tao\model\resources\Command\ResourceTransferCommand;
use oat\tao\model\resources\Service\ResourceTransferProxy;
use oat\taoMediaManager\model\TaoMediaOntology;
use Psr\Container\ContainerInterface;
use Throwable;

class BulkDuplicateAssetsTask extends AbstractAction
{
    public function __invoke($params): Report
    {
        if (!$this->hasValidSelection($params)) {
            return Report::createError(__('Invalid selection for duplicating assets.'));
        }

        $user = $this->getSessionService()->getCurrentSession()->getUser();
        $classUris = array_keys($params['classes'] ?? []);
        $instanceIds = array_values(array_unique($params['ids']));
        $processed = 0;
        $succeeded = 0;
        $failures = [];

        foreach ($params['classes'] ?? [] as $classUri => $selection) {
            ++$processed;
            try {
                if ($this->isCoveredClass($classUri, $classUris)) {
                    --$processed;
                    continue;
                }
                $this->duplicateClass($classUri, $selection['parent'], $user);
                ++$succeeded;
            } catch (Throwable $exception) {
                $this->logError(
                    'Bulk asset class duplication failed.',
                    ['classId' => $classUri, 'exception' => $exception]
                );
                $failures[] = $this->createFailure(
                    $classUri,
                    $exception,
                    __('The asset class could not be duplicated.')
                );
            }
        }

        foreach ($instanceIds as $id) {
            ++$processed;
            try {
                if ($this->isCoveredInstance($id, $classUris, $params['instanceClasses'][$id] ?? null)) {
                    --$processed;
                    continue;
                }
                $this->duplicateInstance($id, $user, $params['instanceClasses'][$id] ?? null);
                ++$succeeded;
            } catch (Throwable $exception) {
                if (!$exception instanceof DomainException) {
                    $this->logError('Bulk asset duplication failed.', ['id' => $id, 'exception' => $exception]);
                }
                $failures[] = $this->createFailure($id, $exception, __('The asset could not be duplicated.'));
            }
        }

        $data = [
            'processed' => $processed,
            'succeeded' => $succeeded,
            'failed' => count($failures),
            'failures' => $failures,
        ];
        $message = __('Duplicated %d out of %d assets.', $succeeded, $processed);
        $report = $failures === []
            ? Report::createSuccess($message, $data)
            : ($succeeded === 0 ? Report::createError($message, $data) : Report::createWarning($message, $data));
        foreach ($failures as $failure) {
            $report->add(Report::createWarning(__('%s: %s', $failure['id'], $failure['message']), $failure));
        }
        return $report;
    }

    private function duplicateInstance(string $id, $user, ?string $expectedClass = null): void
    {
        $resource = $this->getOntology()->getResource($id);
        $types = $resource->getTypes();
        $root = $this->getOntology()->getClass(TaoMediaOntology::CLASS_URI_MEDIA_ROOT);
        if ($resource->isClass() || count($types) !== 1) {
            throw new DomainException(__('The selected asset has no unambiguous class.'));
        }
        $class = reset($types);
        if ($expectedClass !== null && $class->getUri() !== $expectedClass) {
            throw new DomainException(__('The selected asset has changed class. Select the assets again.'));
        }
        if (!$class->equals($root) && !$class->isSubClassOf($root)) {
            throw new DomainException(__('The selected resource is not an asset.'));
        }
        if (
            !$this->getPermissionChecker()->hasReadAccess($id, $user)
            || !$this->getPermissionChecker()->hasWriteAccess($class->getUri(), $user)
        ) {
            throw new DomainException(__('You no longer have permission to duplicate this asset.'));
        }
        $this->assertDuplicateAccess($user);
        $this->getResourceTransfer()->transfer(new ResourceTransferCommand(
            $id,
            $class->getUri(),
            ResourceTransferCommand::ACL_KEEP_ORIGINAL,
            ResourceTransferCommand::TRANSFER_MODE_COPY,
            [ResourceTransferCommand::OPTION_INCREMENT_LABEL => true]
        ));
    }

    private function duplicateClass(string $classUri, string $parentUri, $user): void
    {
        $class = $this->getOntology()->getClass($classUri);
        $parent = $this->getOntology()->getClass($parentUri);
        $currentParent = current($class->getParentClasses());
        $root = $this->getOntology()->getClass(TaoMediaOntology::CLASS_URI_MEDIA_ROOT);
        if (!$currentParent || $currentParent->getUri() !== $parentUri) {
            throw new DomainException(__('The selected class has changed parent. Select the classes again.'));
        }
        if (!$class->equals($root) && !$class->isSubClassOf($root)) {
            throw new DomainException(__('The selected class is not an asset class.'));
        }
        if (
            !$this->getPermissionChecker()->hasReadAccess($classUri, $user)
            || !$this->getPermissionChecker()->hasWriteAccess($parentUri, $user)
        ) {
            throw new DomainException(__('You no longer have permission to duplicate this asset class.'));
        }
        $this->assertDuplicateAccess($user);
        $this->getResourceTransfer()->transfer(new ResourceTransferCommand(
            $classUri,
            $parent->getUri(),
            ResourceTransferCommand::ACL_KEEP_ORIGINAL,
            ResourceTransferCommand::TRANSFER_MODE_COPY,
            [ResourceTransferCommand::OPTION_INCREMENT_LABEL => true]
        ));
    }

    private function assertDuplicateAccess($user): void
    {
        if (
            !$this->getActionAccessControl()->contextHasWriteAccess(new Context([
                Context::PARAM_CONTROLLER => \oat\taoMediaManager\controller\MediaManager::class,
                Context::PARAM_ACTION => 'cloneInstance',
                Context::PARAM_USER => $user,
            ]))
        ) {
            throw new DomainException(__('You no longer have permission to duplicate assets.'));
        }
    }

    private function isCoveredClass(string $classUri, array $classUris): bool
    {
        $class = $this->getOntology()->getClass($classUri);
        foreach ($classUris as $selectedUri) {
            if ($classUri !== $selectedUri && $class->isSubClassOf($this->getOntology()->getClass($selectedUri))) {
                return true;
            }
        }
        return false;
    }

    private function isCoveredInstance(string $id, array $classUris, ?string $expectedClass): bool
    {
        $resource = $this->getOntology()->getResource($id);
        $types = $resource->getTypes();
        if ($resource->isClass() || count($types) !== 1) {
            throw new DomainException(__('The selected asset has no unambiguous class.'));
        }
        $type = reset($types);
        if ($expectedClass !== null && $type->getUri() !== $expectedClass) {
            throw new DomainException(__('The selected asset has changed class. Select the assets again.'));
        }
        foreach ($classUris as $classUri) {
            $selectedClass = $this->getOntology()->getClass($classUri);
            if ($type->equals($selectedClass) || $type->isSubClassOf($selectedClass)) {
                return true;
            }
        }
        return false;
    }

    private function createFailure(string $id, Throwable $exception, string $fallback): array
    {
        return [
            'id' => $id,
            'message' => $exception instanceof DomainException ? $exception->getMessage() : $fallback,
        ];
    }

    private function hasValidSelection($params): bool
    {
        if (
            !is_array($params)
            || !is_array($params['ids'] ?? null)
            || !is_array($params['classes'] ?? [])
            || !is_array($params['instanceClasses'] ?? [])
        ) {
            return false;
        }
        if ($params['ids'] === [] && ($params['classes'] ?? []) === []) {
            return false;
        }
        foreach ($params['instanceClasses'] ?? [] as $classUri) {
            if (!is_string($classUri) || !Utils::isUri($classUri)) {
                return false;
            }
        }
        foreach ($params['ids'] as $id) {
            if (!is_string($id) || !Utils::isUri($id)) {
                return false;
            }
        }
        foreach ($params['classes'] ?? [] as $classUri => $selection) {
            if (
                !is_string($classUri)
                || !Utils::isUri($classUri)
                || !is_array($selection)
                || !is_string($selection['parent'] ?? null)
                || !Utils::isUri($selection['parent'])
            ) {
                return false;
            }
        }
        return true;
    }

    private function getOntology(): Ontology
    {
        return $this->getContainer()->get(Ontology::SERVICE_ID);
    }

    private function getSessionService(): SessionService
    {
        return $this->getContainer()->get(SessionService::SERVICE_ID);
    }

    private function getActionAccessControl(): ActionAccessControl
    {
        return $this->getContainer()->get(ActionAccessControl::SERVICE_ID);
    }

    private function getPermissionChecker(): PermissionChecker
    {
        return $this->getContainer()->get(PermissionChecker::class);
    }

    private function getResourceTransfer(): ResourceTransferProxy
    {
        return $this->getContainer()->get(ResourceTransferProxy::class);
    }

    private function getContainer(): ContainerInterface
    {
        return $this->getServiceManager()->getContainer();
    }
}
