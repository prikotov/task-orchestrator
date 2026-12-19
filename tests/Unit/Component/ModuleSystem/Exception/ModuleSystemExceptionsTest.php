<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Component\ModuleSystem\Exception;

use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use TaskOrchestrator\Common\Component\ModuleSystem\DependencyInjection\TwigCompilerPass;
use TaskOrchestrator\Common\Component\ModuleSystem\Exception\DuplicateTemplateNamespaceException;
use TaskOrchestrator\Common\Component\ModuleSystem\Exception\DuplicateTemplatePathException;
use TaskOrchestrator\Common\Component\ModuleSystem\Exception\InvalidModuleClassException;
use TaskOrchestrator\Common\Component\ModuleSystem\Exception\ModuleClassNotFoundException;
use TaskOrchestrator\Common\Component\ModuleSystem\ModuleInterface;
use TaskOrchestrator\Common\Exception\ConfigurationExceptionInterface;

/**
 * Контракт configuration-исключений компонента ModuleSystem.
 *
 * Проверяет категорийный контракт конвенций: исключения реализуют
 * {@see \TaskOrchestrator\Common\Exception\ConfigurationExceptionInterface}
 * с родителем {@see LogicException} — детерминированные нарушения инвариантов
 * конфигурации (реестр модулей, Twig-пути; правило «runtime для I/O, logic
 * для инвариантов», ревью PR #590). Сообщения источников голого
 * RuntimeException сохранены дословно (S1).
 */
#[CoversClass(ModuleClassNotFoundException::class)]
#[CoversClass(InvalidModuleClassException::class)]
#[CoversClass(DuplicateTemplatePathException::class)]
#[CoversClass(DuplicateTemplateNamespaceException::class)]
final class ModuleSystemExceptionsTest extends TestCase
{
    #[Test]
    public function moduleClassNotFoundExceptionKeepsLegacyMessage(): void
    {
        $exception = new ModuleClassNotFoundException('App\\Missing\\Module');

        self::assertInstanceOf(ConfigurationExceptionInterface::class, $exception);
        self::assertInstanceOf(LogicException::class, $exception);
        self::assertSame('Class App\\Missing\\Module does not exist', $exception->getMessage());
    }

    #[Test]
    public function invalidModuleClassExceptionKeepsLegacyMessage(): void
    {
        $exception = new InvalidModuleClassException();

        self::assertInstanceOf(ConfigurationExceptionInterface::class, $exception);
        self::assertInstanceOf(LogicException::class, $exception);
        self::assertSame(
            sprintf('Module must implement %s interface', ModuleInterface::class),
            $exception->getMessage(),
        );
    }

    #[Test]
    public function duplicateTemplatePathExceptionKeepsLegacyMessage(): void
    {
        $exception = new DuplicateTemplatePathException();

        self::assertInstanceOf(ConfigurationExceptionInterface::class, $exception);
        self::assertInstanceOf(LogicException::class, $exception);
        self::assertSame('Duplicate template path', $exception->getMessage());
    }

    #[Test]
    public function duplicateTemplateNamespaceExceptionKeepsLegacyMessage(): void
    {
        $exception = new DuplicateTemplateNamespaceException();

        self::assertInstanceOf(ConfigurationExceptionInterface::class, $exception);
        self::assertInstanceOf(LogicException::class, $exception);
        self::assertSame('Duplicate template namespace', $exception->getMessage());
    }

    #[Test]
    public function twigCompilerPassThrowsOnDuplicateTemplatePath(): void
    {
        // Дубликат обнаруживается до обращения к контейнеру — stub достаточен.
        $pass = new TwigCompilerPass(
            defaultTemplatePath: '/module/templates',
            defaultTwigNamespace: 'module',
            additionalPathMap: ['/module/templates' => 'other'],
        );

        $this->expectException(DuplicateTemplatePathException::class);
        $this->expectExceptionMessage('Duplicate template path');

        $pass->process($this->createStub(ContainerBuilder::class));
    }

    #[Test]
    public function twigCompilerPassThrowsOnDuplicateTemplateNamespace(): void
    {
        $pass = new TwigCompilerPass(
            defaultTemplatePath: '/module/templates',
            defaultTwigNamespace: 'shared',
            additionalPathMap: ['/other/templates' => 'shared'],
        );

        $this->expectException(DuplicateTemplateNamespaceException::class);
        $this->expectExceptionMessage('Duplicate template namespace');

        $pass->process($this->createStub(ContainerBuilder::class));
    }
}
