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

namespace oat\taoMediaManager\test\unit\model\task;

use common_session_Session;
use core_kernel_classes_Class;
use core_kernel_classes_Resource;
use oat\generis\model\data\Ontology;
use oat\generis\test\ServiceManagerMockTrait;
use oat\oatbox\reporting\Report;
use oat\oatbox\session\SessionService;
use oat\oatbox\user\User;
use oat\tao\model\accessControl\ActionAccessControl;
use oat\tao\model\accessControl\PermissionChecker;
use oat\tao\model\resources\ResourceTransferResult;
use oat\tao\model\resources\Service\ResourceTransferProxy;
use oat\taoMediaManager\model\task\BulkDuplicateAssetsTask;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class BulkDuplicateAssetsTaskTest extends TestCase
{
    use ServiceManagerMockTrait;

    private const FIRST = 'http://example.com/resources#first';
    private const SECOND = 'http://example.com/resources#second';
    private const CLASS_URI = 'http://example.com/resources#class';
    private const PARENT = 'http://example.com/resources#parent';

    /** @dataProvider failureProvider */
    public function testFailuresAreIsolatedAndReported(string $failure, bool $allFail): void
    {
        $class = $this->createClass(self::CLASS_URI);
        $ontology = $this->createMock(Ontology::class);
        $ontology->method('getClass')->willReturn($class);
        $ontology->method('getResource')->willReturnCallback(function (string $id) use ($class, $failure, $allFail) {
            if ($failure === 'lookup' && ($allFail || $id === self::FIRST)) {
                throw new RuntimeException('Ontology unavailable');
            }
            $resource = $this->createMock(core_kernel_classes_Resource::class);
            $resource->method('getTypes')->willReturn([$class]);
            return $resource;
        });
        $permissions = $this->createMock(PermissionChecker::class);
        $permissions->method('hasReadAccess')->willReturnCallback(
            static fn(string $id): bool => $failure !== 'read' || (!$allFail && $id === self::SECOND)
        );
        $permissions->method('hasWriteAccess')->willReturn($failure !== 'write');
        $access = $this->createMock(ActionAccessControl::class);
        $access->method('contextHasWriteAccess')->willReturn($failure !== 'action');
        $transfer = $this->createMock(ResourceTransferProxy::class);
        $transfer->expects($failure === 'transfer' ? $this->exactly(2) : ($allFail ? $this->never() : $this->once()))
            ->method('transfer')->willReturnCallback(static function ($command) use ($failure, $allFail) {
                if ($failure === 'transfer' && ($allFail || $command->getFrom() === self::FIRST)) {
                    throw new RuntimeException('Copy failed');
                }
                return new ResourceTransferResult(self::SECOND . '-copy');
            });
        $task = $this->createTask($ontology, $permissions, $access, $transfer);
        $classes = [self::FIRST => self::CLASS_URI, self::SECOND => self::CLASS_URI];
        if ($failure === 'changed') {
            $classes[self::FIRST] = self::PARENT;
            if ($allFail) {
                $classes[self::SECOND] = self::PARENT;
            }
        }
        $report = $task(['ids' => [self::FIRST, self::SECOND], 'instanceClasses' => $classes]);
        $this->assertSame($allFail ? Report::TYPE_ERROR : Report::TYPE_WARNING, $report->getType());
        $this->assertSame(2, $report->getData()['processed']);
        $this->assertSame($allFail ? 0 : 1, $report->getData()['succeeded']);
        $this->assertSame($allFail ? 2 : 1, $report->getData()['failed']);
    }

    public function failureProvider(): array
    {
        return [
            'transfer mixed' => ['transfer', false],
            'transfer all' => ['transfer', true],
            'lookup mixed' => ['lookup', false],
            'lookup all' => ['lookup', true],
            'read mixed' => ['read', false],
            'read all' => ['read', true],
            'write' => ['write', true],
            'action' => ['action', true],
            'changed mixed' => ['changed', false],
            'changed all' => ['changed', true],
        ];
    }

    public function testNestedClassesAndCoveredInstancesAreCopiedOnlyOnce(): void
    {
        $parent = $this->createClass(self::PARENT);
        $class = $this->createClass(self::CLASS_URI);
        $class->method('getParentClasses')->willReturn([$parent]);
        $child = $this->createClass(self::SECOND);
        $child->method('isSubClassOf')->willReturnCallback(
            static fn(core_kernel_classes_Class $candidate): bool => $candidate->getUri() === self::CLASS_URI
        );
        $ontology = $this->createMock(Ontology::class);
        $ontology->method('getClass')->willReturnCallback(
            static fn(string $uri): core_kernel_classes_Class =>
                [self::CLASS_URI => $class, self::SECOND => $child][$uri] ?? $parent
        );
        $resource = $this->createMock(core_kernel_classes_Resource::class);
        $resource->method('getTypes')->willReturn([$child]);
        $ontology->method('getResource')->willReturn($resource);
        $permissions = $this->createMock(PermissionChecker::class);
        $permissions->method('hasReadAccess')->willReturn(true);
        $permissions->method('hasWriteAccess')->willReturn(true);
        $access = $this->createMock(ActionAccessControl::class);
        $access->method('contextHasWriteAccess')->willReturn(true);
        $transfer = $this->createMock(ResourceTransferProxy::class);
        $transfer->expects($this->once())->method('transfer')->willReturn(new ResourceTransferResult('copy'));
        $report = ($this->createTask($ontology, $permissions, $access, $transfer))([
            'ids' => [self::FIRST, self::FIRST],
            'classes' => [self::CLASS_URI => ['parent' => self::PARENT], self::SECOND => ['parent' => self::CLASS_URI]],
        ]);
        $this->assertSame(Report::TYPE_SUCCESS, $report->getType());
        $this->assertSame(1, $report->getData()['processed']);
        $this->assertSame(1, $report->getData()['succeeded']);
    }

    /** @dataProvider classFailureProvider */
    public function testClassPermissionAndParentAreRechecked(bool $read, string $parent): void
    {
        $class = $this->createClass(self::CLASS_URI);
        $class->method('getParentClasses')->willReturn([$this->createClass(self::PARENT)]);
        $ontology = $this->createMock(Ontology::class);
        $ontology->method('getClass')->willReturn($class);
        $permissions = $this->createMock(PermissionChecker::class);
        $permissions->method('hasReadAccess')->willReturn($read);
        $permissions->method('hasWriteAccess')->willReturn(true);
        $access = $this->createMock(ActionAccessControl::class);
        $access->method('contextHasWriteAccess')->willReturn(true);
        $transfer = $this->createMock(ResourceTransferProxy::class);
        $transfer->expects($this->never())->method('transfer');
        $report = ($this->createTask($ontology, $permissions, $access, $transfer))([
            'ids' => [], 'classes' => [self::CLASS_URI => ['parent' => $parent]],
        ]);
        $this->assertSame(Report::TYPE_ERROR, $report->getType());
        $this->assertSame(1, $report->getData()['failed']);
    }

    public function classFailureProvider(): array
    {
        return ['read denied' => [false, self::PARENT], 'parent moved' => [true, self::SECOND]];
    }

    private function createClass(string $uri): core_kernel_classes_Class
    {
        $class = $this->createMock(core_kernel_classes_Class::class);
        $class->method('getUri')->willReturn($uri);
        $class->method('equals')->willReturn(true);
        return $class;
    }

    private function createTask(
        Ontology $ontology,
        PermissionChecker $permissions,
        ActionAccessControl $access,
        ResourceTransferProxy $transfer
    ): BulkDuplicateAssetsTask {
        $session = $this->createMock(common_session_Session::class);
        $session->method('getUser')->willReturn($this->createMock(User::class));
        $sessions = $this->createMock(SessionService::class);
        $sessions->method('getCurrentSession')->willReturn($session);
        $task = new BulkDuplicateAssetsTask();
        $task->setLogger(new NullLogger());
        $task->setServiceLocator($this->getServiceManagerMock([
            Ontology::SERVICE_ID => $ontology,
            SessionService::SERVICE_ID => $sessions,
            PermissionChecker::class => $permissions,
            ActionAccessControl::SERVICE_ID => $access,
            ResourceTransferProxy::class => $transfer,
        ]));
        return $task;
    }
}
