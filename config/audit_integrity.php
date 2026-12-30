<?php

$historicalKeys = json_decode((string) env('AUDIT_LOG_HMAC_KEYS', '{}'), true);

return [
    'hmac_key' => env('AUDIT_LOG_HMAC_KEY'),
    'key_version' => env('AUDIT_LOG_HMAC_KEY_VERSION', 'v1'),
    'keys' => is_array($historicalKeys) ? $historicalKeys : [],
];
