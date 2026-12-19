<?php

return [
    'demo' => env('BILLING_DEMO_MODE', false),
    'version' => '1.0.0',
    'backup_directory' => storage_path('app/private/backups'),
    'workspace_lock' => storage_path('framework/workspace.lock'),
];
