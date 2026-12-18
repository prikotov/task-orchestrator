<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Component\ModuleSystem;

use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use TaskOrchestrator\Common\Component\ModuleSystem\DependencyInjection\ModuleCompilerPass;
use TaskOrchestrator\Common\Component\ModuleSystem\DependencyInjection\ModuleServiceRegistrar;
use TaskOrchestrator\Common\Component\ModuleSystem\DependencyInjection\TwigCompilerPass;
use TaskOrchestrator\Common\Component\ModuleSystem\Exception\InvalidModuleClassException;
use TaskOrchestrator\Common\Component\ModuleSystem\Exception\ModuleClassNotFoundException;
use TaskOrchestrator\Common\Component\ModuleSystem\Extension\TranslationInterface;
use TaskOrchestrator\Common\Component\ModuleSystem\Extension\TwigInterface;
use TaskOrchestrator\Common\Exception\ConfigurationExceptionInterface;

/**
 * Поддержка модульной системы в Symfony Kernel.
 *
 * registerModules() перебирает реестр модулей (config/modules.php) и для
 * каждого модуля, активного в текущем окружении и реализующего ModuleInterface,
 * регистрирует ModuleCompilerPass (подгрузка Resource/config/services.yaml).
 * Если модуль реализует TwigInterface — добавляется TwigCompilerPass с путями
 * шаблонов; если TranslationInterface — пути переводов подключаются через
 * prepend-extension-config ключа «framework».
 *
 * Trait не знает о конкретных модулях и не зависит от Doctrine (проект не
 * использует БД). Используется классом Kernel: включение модуля в текущее
 * окружение решается внутри трейта (isEnvironmentIncluded) — отдельный
 * контракт на использующий класс не требуется.
 *
 * @see \TaskOrchestrator\Common\Kernel
 */
trait ModuleKernelTrait
{
    /**
     * @param array<string, array<string, bool>> $modules реестр модулей (класс => окружения)
     *
     * @throws ConfigurationExceptionInterface если класс модуля не существует или не реализует ModuleInterface
     */
    private function registerModules(ContainerBuilder $container, array $modules): void
    {
        foreach ($modules as $class => $envs) {
            if (!$this->isEnvironmentIncluded($envs)) {
                continue;
            }

            if (!class_exists($class)) {
                throw new ModuleClassNotFoundException($class);
            }

            $module = new $class();
            if (!$module instanceof ModuleInterface) {
                throw new InvalidModuleClassException();
            }

            // PHAR-safe регистратор сервисов модуля: auto-discovery через
            // RecursiveDirectoryIterator (вместо Symfony resource:/GlobResource,
            // который не работает по phar:// путям). Конфигурация (namespace +
            // excludes) берётся из самого модуля — единый источник истины.
            $registrar = new ModuleServiceRegistrar(
                serviceDir: $module->getModuleDir(),
                serviceNamespace: $module->getServiceNamespace(),
                excludeRelativePaths: $module->getServiceExcludePaths(),
            );

            $container->addCompilerPass(
                new ModuleCompilerPass($module->getModuleConfigPath(), $this->environment, $registrar),
                PassConfig::TYPE_BEFORE_OPTIMIZATION,
                10000,
            );

            if ($module instanceof TwigInterface) {
                $container->addCompilerPass(
                    new TwigCompilerPass(
                        defaultTemplatePath: $module->getBaseTemplatesPath(),
                        defaultTwigNamespace: $module->getBaseTwigNamespace(),
                        additionalPathMap: $module->getAdditionalTemplatesPaths(),
                    ),
                );
            }

            if ($module instanceof TranslationInterface) {
                $container->prependExtensionConfig('framework', [
                    'translator' => ['paths' => [$module->getBaseTranslationsPath()]],
                ]);

                foreach ($module->getAdditionalTranslationsPaths() as $path) {
                    $container->prependExtensionConfig('framework', [
                        'translator' => ['paths' => [$path]],
                    ]);
                }
            }
        }
    }

    /**
     * Модуль включён в текущее окружение: матчинг по $this->environment с
     * fallback на ключ «all» (формат реестра config/modules.php — как
     * config/bundles.php в Symfony).
     *
     * @param array<string, bool> $envs
     */
    private function isEnvironmentIncluded(array $envs): bool
    {
        return $envs[$this->environment] ?? $envs['all'] ?? false;
    }
}
