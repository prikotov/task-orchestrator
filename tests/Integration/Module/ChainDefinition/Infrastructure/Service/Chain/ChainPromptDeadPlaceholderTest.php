<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Module\ChainDefinition\Infrastructure\Service\Chain;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Service\Chain\ResolveYamlDynamicPromptsService;

/**
 * Линт prompt-конфигурации цепочек из реального config/chains.yaml на «мёртвые»
 * плейсхолдеры ${...}.
 *
 * Оркестратор не подставляет ${...} в промпты (единственная подстановка — %s
 * через sprintf, и она есть у всех промптов сессии, кроме brainstorm_system),
 * а runner принимает строку буквально: плейсхолдер уходит в модель литерально
 * и деградирует system-промпт. Тест ловит класс дефекта на CI для каждого
 * prompt-а каждой цепочки с секцией prompts (файлового и инлайн-значения).
 *
 * Резолв значений выполняется реальным ResolveYamlDynamicPromptsService, чтобы
 * семантика линта (файл/инлайн, trim) не расходилась с боевой.
 *
 * См. TASK-feat-fix-brainstorm-system-prompt-placeholders.
 */
#[CoversNothing]
final class ChainPromptDeadPlaceholderTest extends TestCase
{
    #[Test]
    public function chainPromptsContainNoDeadPlaceholders(): void
    {
        $chainsConfigPath = dirname(__DIR__, 7) . '/config/chains.yaml';
        self::assertFileExists($chainsConfigPath);

        $config = Yaml::parseFile($chainsConfigPath);
        self::assertIsArray($config);

        $chains = $config['chains'] ?? null;
        self::assertIsArray($chains);
        self::assertArrayHasKey('brainstorm', $chains, 'В config/chains.yaml ожидается dynamic-цепочка brainstorm.');

        $resolver = new ResolveYamlDynamicPromptsService();
        $checked = 0;

        foreach ($chains as $chainName => $chain) {
            $rawPrompts = is_array($chain) ? ($chain['prompts'] ?? null) : null;
            if (!is_array($rawPrompts)) {
                continue; // У цепочки нет секции prompts — проверять нечего.
            }

            foreach ($rawPrompts as $promptKey => $promptValue) {
                self::assertIsString(
                    $promptValue,
                    sprintf('prompts.%s.%s должен быть строкой (путь к файлу или инлайн-текст).', $chainName, $promptKey),
                );
            }

            // Боевая семантика резолва: файл по пути → содержимое (trim), иначе инлайн-промпт.
            $resolved = $resolver->resolve((string) $chainName, $chainsConfigPath, $rawPrompts);

            foreach ($resolved as $promptKey => $content) {
                ++$checked;
                self::assertStringNotContainsString(
                    '${',
                    $content,
                    sprintf(
                        'Prompt «%s» цепочки «%s» содержит мёртвый плейсхолдер ${...}: механизма подстановки нет — литерал уйдёт в модель.',
                        $promptKey,
                        $chainName,
                    ),
                );
            }
        }

        self::assertGreaterThan(0, $checked, 'Ни один prompt не проверен — линт вырожден.');
    }
}
