<?php

return ['paths' => ['api/*'], 'allowed_methods' => ['*'], 'allowed_origins' => array_filter(explode(',', env('FLOW_CORS_ORIGINS', 'http://localhost:3000,http://127.0.0.1:3000,http://localhost:5173'))), 'allowed_origins_patterns' => [], 'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Locale', 'X-Flow-Timestamp', 'X-Flow-Signature'], 'exposed_headers' => ['Content-Disposition', 'Content-Language', 'Retry-After'], 'max_age' => 600, 'supports_credentials' => false];
