<?php

return [
    'allow_loopback_http' => (bool) env('DEVICE_ALLOW_LOOPBACK_HTTP', false),
    'https_proxy_key_file' => env('DEVICE_HTTPS_PROXY_KEY_FILE'),
    'heartbeat_stale_seconds' => 90,
    'collection_authorization_seconds' => 45,
];
