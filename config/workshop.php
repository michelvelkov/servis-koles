<?php

return [
    'demo_enabled' => (bool) env('APP_DEMO', false)
        && in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
    'demo_password' => 'servis123',
    'demo_accounts' => [
        'neza@servis.test' => ['name' => 'Neža', 'role' => 'sprejem'],
        'miha@servis.test' => ['name' => 'Miha', 'role' => 'serviser'],
        'rok@servis.test' => ['name' => 'Rok', 'role' => 'serviser'],
    ],
    'legacy_demo_emails' => [
        'neza@servis.test' => 'sprejem@servis.test',
        'miha@servis.test' => 'serviser@servis.test',
    ],
];
