<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject;

/**
 * Value Object значения слота `@append-system-prompt` командного профиля.
 *
 * Value-семантика слота — runner-специфичный контракт (docs/guide/roles.md):
 * - ПУТЬ к файлу ролевого промпта — pi-раннер и watch-subagent.sh
 *   (CLI читает файл сам: `--append-system-prompt <path>`,
 *   `model_instructions_file=@append-system-prompt`);
 * - СОДЕРЖИМОЕ файла, TOML-экранированное — codex-раннер
 *   (`developer_instructions` codex принимает только текст).
 *
 * Выбор стратегии — за потребителем; обе стратегии проходят через этот VO,
 * поэтому TOML-экранирование реализовано здесь единожды для всех потребителей
 * (вместо копий в каждом раннере). Внешние потребители Application API
 * передают сырое содержимое — экранирование выполняется внутри модуля
 * (CommandProfileVo::resolveSlotsEnsuringDelivery).
 */
final readonly class AppendPromptSlotValueVo
{
    private function __construct(
        private string $value,
    ) {
    }

    /**
     * Стратегия «путь»: CLI-раннер читает файл сам (pi, watch-subagent.sh).
     */
    public static function createFilePath(string $path): self
    {
        return new self($path);
    }

    /**
     * Стратегия «TOML-экранированное содержимое»: CLI принимает только текст
     * (codex `developer_instructions`). Содержимое экранируется для TOML
     * basic string (`"..."`) — единая реализация экранирования для всех
     * потребителей (раньше — копии в codex-раннере и connectivity-резолвере):
     * `\` → `\\`, `"` → `\"`, перенос строки → `\n`, табуляция → `\t`,
     * возврат каретки → `\r`.
     */
    public static function createTomlEscapedContent(string $content): self
    {
        $escaped = str_replace('\\', '\\\\', $content);
        $escaped = str_replace('"', '\\"', $escaped);
        $escaped = str_replace("\n", '\\n', $escaped);
        $escaped = str_replace("\t", '\\t', $escaped);
        $escaped = str_replace("\r", '\\r', $escaped);

        return new self($escaped);
    }

    public function getValue(): string
    {
        return $this->value;
    }
}
