<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Component\ModuleSystem\DependencyInjection\Fixtures\FakeModule\Domain\Dto;

/**
 * DTO-фикстура в исключённом пути Domain/Dto/: не регистрируется (excluded),
 * хотя сам класс instantiable — проверяет механизм exclude-путей.
 *
 * Путь Domain/Dto/ — предмет теста exclude-путей auto-discovery
 * (ModuleServiceRegistrarTest, DEFAULT_SERVICE_EXCLUDE_PATHS в
 * src/Component/ModuleSystem/ModuleInterface.php).
 */
// phpcs:ignore PrikotovCodingStandard.Structure.DtoStructure.DomainDtoPath
final readonly class ExcludedDto
{
    public function __construct(
        public string $value,
    ) {
    }
}
