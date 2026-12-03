<?php

declare(strict_types=1);

return [
    'dependencies' => ['backend'],
    'tags' => ['backend.module'],
    'imports' => [
        '@sbrodesser/update-status/' => 'EXT:update_status/Resources/Public/JavaScript/',
    ],
];
