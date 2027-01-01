<?php

$historicalKeys = json_decode((string) env('AUDIT_LOG_HMAC_KEYS', '{}'), true);

return [
    'hmac_key' => env('AUDIT_LOG_HMAC_KEY'),
    'key_version' => env('AUDIT_LOG_HMAC_KEY_VERSION', 'v1'),
    'keys' => is_array($historicalKeys) ? $historicalKeys : [],

    'anchoring' => [
        'enabled' => (bool) env('AUDIT_PROOF_ENABLED', false),
        'disk' => env('AUDIT_PROOF_DISK', 'audit_proofs'),
        'path' => trim((string) env('AUDIT_PROOF_PATH', 'audit-checkpoints'), '/'),
        'ots_binary' => env('OPENTIMESTAMPS_BINARY', '/opt/opentimestamps/bin/ots'),
        'bitcoin_node' => env('OPENTIMESTAMPS_BITCOIN_NODE'),
        'application_id' => env('AUDIT_PROOF_APPLICATION_ID', 'kisan-khata'),
    ],
];
