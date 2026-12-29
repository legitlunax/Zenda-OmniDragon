<?php
return [
    'api' => ['enabled' => true, 'max_body_bytes' => 1048576, 'requests_per_minute' => 120],
    'database' => ['shared_connections' => false],
    'diagnostics' => ['mode' => 'production'],
    'security' => ['trusted_proxies' => []],
    // Website features are never disabled as a group: every feature owns its own
    // configuration flag. No module lifecycle list is stored or read.
    'modules' => [],
    'game_profiles' => [],
];
