<?php

return [
    'hmac_key' => env('AUDIT_LOG_HMAC_KEY'),
    'key_version' => env('AUDIT_LOG_HMAC_KEY_VERSION', 'v1'),
];
