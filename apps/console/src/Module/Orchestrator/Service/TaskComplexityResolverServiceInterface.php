<?php

declare(strict_types=1);

namespace TaskOrchestrator\Console\Module\Orchestrator\Service;

use InvalidArgumentException;

/**
 * Presentation-контракт резолва сложности задачи (C0–C5) на CLI-границе —
 * общий для команд agent:run и agent:orchestrate (единый контракт с навыком
 * run-subagent).
 *
 * Приоритет: явная --complexity > поле complexity файла задачи --task-id >
 * InvalidArgumentException — источника уровня по умолчанию нет, команды
 * переводят исключение в свои коды выхода (5 у agent:orchestrate,
 * 1 у agent:run). Сложность выбирает команду роли из отклонений
 * commands_by_complexity (см. RoleConfigVo::resolveCommandByComplexity());
 * отклонения применяются при маппинге цепочки/профиля, до запуска любого агента.
 *
 * База поиска файла задачи — рабочая директория (--working-dir), иначе текущая
 * директория процесса.
 *
 * Реализация: {@see TaskComplexityResolverService}.
 */
interface TaskComplexityResolverServiceInterface
{
    /**
     * Резолвит сложность по приоритету: явная --complexity > --task-id >
     * InvalidArgumentException.
     *
     * @param string|null $complexityOption значение опции --complexity (null/'' — не передана)
     * @param string|null $taskId значение опции --task-id (null/'' — не передана)
     * @param string|null $workingDir рабочая директория (база поиска файла задачи)
     *
     * @return int уровень 0–5
     *
     * @throws InvalidArgumentException если оба источника уровня отсутствуют
     *         (нет --complexity и нет --task-id), при невалидной --complexity,
     *         отсутствующем, неоднозначном или нечитаемом файле задачи,
     *         отсутствии или невалидном значении поля complexity в нём
     */
    public function resolve(null|string $complexityOption, null|string $taskId, null|string $workingDir): int;

    /**
     * Нормализует явную опцию --complexity в уровень 0–5.
     *
     * @throws InvalidArgumentException при значении вне C0–C5
     */
    public function fromOption(string $complexityOption): int;

    /**
     * Читает сложность из поля complexity YAML front matter файла
     * todo/<taskId>.todo.md (блок от первой строки `---` до следующей `---`;
     * строки в теле документа игнорируются, BOM в начале файла не мешает).
     *
     * Файл ищется ровно один в todo/, todo/done/, todo/backlog/, todo/cancelled/;
     * поле complexity обязательно — его отсутствие (в том числе файл без
     * front matter) означает ошибку, уровень не подставляется. Каноничная форма
     * значения — верхний регистр C0–C5, строго, как явная опция --complexity.
     *
     * @throws InvalidArgumentException если файл не найден ровно один, нечитаем,
     *         не содержит поля complexity в front matter или содержит
     *         невалидное значение
     */
    public function fromTaskFile(string $taskId, null|string $workingDir): int;
}
