.DEFAULT_GOAL := help

.PHONY: help
help: ## Показать помощь
	@echo 'Usage: make [target]'
	@echo ''
	@echo 'Targets:'
	@awk 'BEGIN {FS = ":.*?## "} /^[a-zA-Z0-9_-]+:.*?## / {printf "  \033[36m%-20s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)

####################
# Статический анализ #
####################

.PHONY: deptrac
deptrac: ## Запустить анализ зависимостей
	@echo
	@echo "Deptrac:"
	@out=$$(vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress --no-ansi 2>&1); ec=$$?; echo "$$out" | grep -vE '^[[:space:]]*$$'; exit $$ec

.PHONY: phpstan
phpstan: ## Запустить PHPStan
	@echo
	@echo "PHPStan:"
	@vendor/bin/phpstan analyse --no-progress 2>&1; ec=$$?; if [ "$$ec" -eq 0 ]; then echo "PHPStan: OK"; fi; exit $$ec

.PHONY: psalm
psalm: ## Запустить статический анализ Psalm
	@echo
	@out=$$(vendor/bin/psalm --no-cache --no-progress --output-format=compact --monochrome 2>&1); ec=$$?; if [ "$$ec" -eq 0 ]; then echo "Psalm: OK"; else echo "$$out" | grep -vE '^(Running custom Psalm bootstrap|[[:space:]]*$$)'; fi; exit $$ec

.PHONY: phpmd
phpmd: ## Запустить PHP Mess Detector
	@echo
	@echo "PHPMD:"
	@vendor/bin/phpmd analyze src --format=text --ruleset=phpmd.xml --baseline-file=phpmd.baseline.xml && echo "No violations."

.PHONY: tests-unit
tests-unit: ## Запустить unit-тесты
	@echo
	@echo "PHPUnit (unit):"
	@out=$$(vendor/bin/phpunit --no-progress --no-coverage --colors=never tests/Unit/ 2>&1); ec=$$?; echo "$$out" | grep -vE '^(PHPUnit |Runtime:|Configuration:|Time:|[[:space:]]*$$)'; exit $$ec

.PHONY: tests-integration
tests-integration: ## Запустить integration-тесты
	@echo
	@echo "PHPUnit (integration):"
	@out=$$(vendor/bin/phpunit --no-progress --no-coverage --colors=never tests/Integration/ 2>&1); ec=$$?; echo "$$out" | grep -vE '^(PHPUnit |Runtime:|Configuration:|Time:|[[:space:]]*$$)'; exit $$ec

.PHONY: tests
tests: ## Запустить все тесты
	@echo
	@echo "PHPUnit (all):"
	@out=$$(vendor/bin/phpunit --no-progress --no-coverage --colors=never 2>&1); ec=$$?; echo "$$out" | grep -vE '^(PHPUnit |Runtime:|Configuration:|Time:|[[:space:]]*$$)'; exit $$ec

############
# Проверки  #
############

.PHONY: phpcs
phpcs: ## Запустить PHP_CodeSniffer
	@echo
	@echo "PHPCS:"
	@vendor/bin/phpcs --standard=phpcs.xml.dist --no-colors -n src/ tests/ apps/console/src/ apps/console/tests/ 2>&1; ec=$$?; if [ "$$ec" -eq 0 ]; then echo "PHPCS: OK"; fi; exit $$ec

.PHONY: md-links
md-links: ## Валидация внутренних ссылок в Markdown
	@echo
	@echo "MD-Links:"
	@php vendor/prikotov/coding-standard/bin/validate-md-links

.PHONY: validate-todo
validate-todo: ## Валидация задач todo-md (только активные)
	@echo
	@echo "Validate-Todo:"
	@# Рекурсивная выборка из todo/: активные задачи и эпики; архивные каталоги (backlog/cancelled/done) исключены;
	@# агрегированный код возврата: любые ошибки в выборке дают exit ≠ 0.
	@# Каноническое место политики исключений — .todo-md.php (exclude done/cancelled); флаг --exclude добавляет backlog; слияние идемпотентно.
	@php vendor/bin/todo-md validate todo --exclude=backlog,cancelled,done

.PHONY: validate-roles
validate-roles: ## Валидация файлов ролей AI-агентов
	@echo
	@echo "Validate-Roles:"
	@php bin/validate-roles

.PHONY: validate-language
validate-language: ## Валидация англицизмов в русскоязычной документации (warning mode)
	@echo
	@echo "Validate-Language:"
	@vendor/bin/validate-language

.PHONY: phar-smoke
phar-smoke: ## Собрать Phar и проверить точную версию и регистрацию команд (production-safe, без PHPUnit)
	@echo
	@echo "Phar smoke:"
	@bin/phar-smoke

.PHONY: phar-e2e
phar-e2e: ## Локально перед PR проверить Phar E2E: сборка Box + полный контракт agent:init (требует Box)
	@echo
	@echo "Phar E2E:"
	@out=$$(PHAR_E2E_REQUIRED=1 vendor/bin/phpunit --no-progress --no-coverage --colors=never apps/console/tests/E2E/ 2>&1); ec=$$?; echo "$$out" | grep -vE '^(PHPUnit |Runtime:|Configuration:|Time:|[[:space:]]*$$)'; exit $$ec

.PHONY: liveness-smoke
liveness-smoke: ## Проверить Linux liveness с Node worker и в точном php:8.4.1-cli без procps/pcntl
	@echo
	@echo "Liveness smoke:"
	@bin/liveness-smoke

.PHONY: composer-host-smoke
composer-host-smoke: ## Проверить agent:init в физической Composer-копии host-проекта
	@echo
	@echo "Composer host smoke:"
	@bin/composer-host-smoke

.PHONY: check
check: ## Запустить все проверки (phpstan + deptrac + psalm + phpmd + phpcs + md-links + validate-todo + validate-roles + validate-language + tests)
	vendor/bin/coding-standard-verify
	vendor/bin/coding-standard-di-check
	@${MAKE} --no-print-directory phpstan deptrac psalm phpmd phpcs md-links validate-todo validate-roles validate-language tests && \
		{ echo; echo "✅ Все проверки завершены успешно."; } || \
		{ echo; echo "❌ Проверки завершены с ошибками."; exit 1; }
	@# Маркер локального прогона для CI (job local-check верифицирует след, а не запускает проверки):
	@# SHA проверенного коммита + время одной парой (POSIX-разбор, без bash-only heredoc).
	@ts=$$(date -u '+%s %Y-%m-%d %H:%M:%S') && \
		printf '{"commit":"%s","epoch":%s,"utc":"%s"}\n' "$$(git rev-parse HEAD)" "$${ts%% *}" "$${ts#* }" > .make-check.json && \
		echo "🖊️ Маркер .make-check.json обновлён (проверен $$(git rev-parse --short HEAD)) — закоммить его последним коммитом PR."

.PHONY: local-check-proof
local-check-proof: ## CI: верифицировать маркер локального make check (BASE_SHA=<sha базы PR>)
	@bin/local-check-proof "$(BASE_SHA)"

########
# Хуки  #
########

# pre-push хук (установка: make hooks-install): вызывает bin/local-check-proof
# с базой сравнения merge-base HEAD origin/main — та же проверка, что CI-джоба
# local-check, только до пуша. Маркер «# task-orchestrator
# local-check-proof:pre-push» — признак нашего хука: повторная установка
# обновляет хук с маркером, чужой хук (без маркера) не перезаписывается.
# $$ внутри define — литеральный $ после раскрытия make: значение передаётся
# хуку как есть.
define PRE_PUSH_HOOK
#!/bin/sh
# task-orchestrator local-check-proof:pre-push
set -eu
root=$$(git rev-parse --show-toplevel 2>/dev/null) || {
    echo "pre-push: не git-репозиторий — хук работает только из проекта task-orchestrator." >&2
    exit 2
}
base=$$(git merge-base HEAD origin/main 2>/dev/null) || {
    echo "pre-push: не удалось определить базу сравнения (merge-base HEAD origin/main)." >&2
    echo "pre-push: выполни git fetch origin main или запусти проверку явно: make local-check-proof BASE_SHA=<sha>." >&2
    exit 2
}
exec "$$root/bin/local-check-proof" "$$base"
endef
export PRE_PUSH_HOOK

.PHONY: hooks-install
hooks-install: ## Установить pre-push хук локальной проверки (идемпотентно; чужой хук не перезаписывается)
	@set -e; \
	hooks_dir=$$(git rev-parse --git-path hooks 2>/dev/null) || { echo "hooks-install: запусти из git-репозитория проекта." >&2; exit 2; }; \
	if [ "$$hooks_dir" = "/dev/null" ]; then \
		echo "hooks-install: хуки git отключены (core.hooksPath=/dev/null — рецепт пуша бота, docs/guide/agent-identity.md); проверку вызывай явно: make local-check-proof BASE_SHA=<sha>" >&2; \
		exit 2; \
	fi; \
	mkdir -p "$$hooks_dir"; \
	hook="$$hooks_dir/pre-push"; \
	marker="# task-orchestrator local-check-proof:pre-push"; \
	if [ -f "$$hook" ] && ! grep -Fq "$$marker" "$$hook"; then \
		echo "hooks-install: $$hook существует без нашего маркера — не перезаписан; проверку пуша выполняй вручную: make local-check-proof BASE_SHA=<sha>" >&2; \
		exit 0; \
	fi; \
	if [ -f "$$hook" ]; then \
		action="обновлён"; \
	else \
		action="создан"; \
	fi; \
	printf '%s\n' "$$PRE_PUSH_HOOK" > "$$hook"; \
	chmod +x "$$hook"; \
	echo "hooks-install: pre-push хук $$action: $$hook"
