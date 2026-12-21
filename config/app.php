<?php

return ['name' => 'Flow Connect', 'env' => env('APP_ENV', 'production'), 'debug' => false, 'url' => env('APP_URL', 'http://localhost:8000'), 'timezone' => 'UTC', 'locale' => 'fr', 'fallback_locale' => 'en', 'key' => env('APP_KEY'), 'cipher' => 'AES-256-CBC', 'previous_keys' => [], 'maintenance' => ['driver' => 'file']];
