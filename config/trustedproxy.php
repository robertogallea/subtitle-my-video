<?php

return [
    // Set this only behind a proxy: trusting everyone lets visitors fake their IP address and dodge the rate limits.
    'proxies' => env('TRUSTED_PROXIES'),
];
