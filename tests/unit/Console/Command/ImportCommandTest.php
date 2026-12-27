<?php

/**
 * Copyright © Fastbolt Schraubengroßhandels GmbH.
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Fastbolt\EntityImporter\Tests\Unit\Console\Command;

use Doctrine\Persistence\ObjectManager;
use Fastbolt\EntityImporter\ArchivingStrategy\VoidArchivingStratetegy;
use Fastbolt\EntityImporter\Console\Command\ImportCommand;
use Fastbolt\EntityImporter\Console\ImportCommandHelpRenderer;
use Fastbolt\EntityImporter\Console\ImportCommandResultRenderer;
use Fastbolt\EntityImporter\EntityImporter;
use Fastbolt\EntityImporter\EntityImporterDefinition;
use Fastbolt\EntityImporter\EntityImporterManager;
use Fastbolt\EntityImporter\Exceptions\SetterDetectionException;
use Fastbolt\EntityImporter\Factory\ArrayToEntityFactory;
use Fastbolt\EntityImporter\Reader\Factory\ReaderFactoryInterface;
use Fastbolt\EntityImporter\Reader\Factory\ReaderFactoryManager;
use Fastbolt\EntityImporter\Reader\ReaderInterface;
use Fastbolt\EntityImporter\Types\ImportSourceDefinition\Csv;
use Fastbolt\TestHelpers\BaseTestCase;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @covers \Fastbolt\EntityImporter\Console\Command\ImportCommand
 */
class ImportCommandTest extends BaseTestCase
{
    public function testFinalFlushFailureShowsSetterError(): void
    {
        $this->assertSetterErrorShownOnce([['name']], new RuntimeException('Final flush failed'));
    }

    public function testPeriodicFlushFailureShowsSetterError(): void
    {
        $this->assertSetterErrorShownOnce([['name'], ['next']], new RuntimeException('Periodic flush failed'));
    }

    public function testSuccessfulFlushShowsSetterErrorOnce(): void
    {
        $this->assertSetterErrorShownOnce([['name']], null);
    }

    /**
     * @param string[][]            $rows
     * @param RuntimeException|null $failure
     */
    private function assertSetterErrorShownOnce(array $rows, ?RuntimeException $failure): void
    {
        $definition = $this->createMock(EntityImporterDefinition::class);
        $definition->method('getName')->willReturn('test');
        $definition->method('getFlushInterval')->willReturn(2);
        $definition->method('getImportSourceDefinition')->willReturn(new Csv('test.csv', new VoidArchivingStratetegy()));

        $reader = $this->createMock(ReaderInterface::class);
        $this->mockIterator($reader, [['header'], ...$rows, null]);
        $factory = $this->createMock(ReaderFactoryInterface::class);
        $factory->method('getReader')->willReturn($reader);
        $readers = $this->createMock(ReaderFactoryManager::class);
        $readers->method('getReaderFactory')->willReturn($factory);
        $items = $this->createMock(ArrayToEntityFactory::class);
        $items->expects(self::once())->method('__invoke')
              ->willThrowException(new SetterDetectionException($definition, 'name', 'value'));
        $objects = $this->createMock(ObjectManager::class);
        $flush   = $objects->expects(self::once())->method('flush');
        if (null !== $failure) {
            $flush->willThrowException($failure);
        }

        $manager = new EntityImporterManager(
            new EntityImporter($readers, $items, $objects),
            $this->createMock(EventDispatcherInterface::class),
            [$definition]
        );
        $tester = new CommandTester(
            new ImportCommand($manager, new ImportCommandHelpRenderer($manager), new ImportCommandResultRenderer())
        );
        try {
            self::assertSame(ImportCommand::SUCCESS, $tester->execute(['type' => 'test']));
            self::assertNull($failure);
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }

        self::assertSame(1, substr_count($tester->getDisplay(), 'Could not detect setter for field `name`'));
    }
}
