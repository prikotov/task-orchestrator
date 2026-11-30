<?php

declare(strict_types=1);

return [
    // Files and directories to scan.
    'paths' => ['docs/', 'todo/', 'README.md', 'AGENTS.md'],

    // Path fragments to exclude (substring match).
    'exclude' => [
        'docs/todo-md/templates/',
        'todo/done/',
        'todo/cancelled/',
        'todo/backlog/',
        // Внешние пакетные документы (материализуются init-командами, не трекаются) —
        // ссылки внутри них — ответственность пакетов-источников, не этого репозитория.
        'docs/conventions/',      // внешний — из prikotov/coding-standard (через coding-standard-init)
        'docs/git-workflow/',     // внешний — из prikotov/git-workflow (через git-workflow-init)
        'docs/todo-md/',          // внешний — из prikotov/todo-md (через todo-md init)
        'todo/AGENTS.md',         // внешний — из prikotov/todo-md (через todo-md init)
    ],
];
