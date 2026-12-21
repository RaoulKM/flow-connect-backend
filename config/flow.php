<?php

return ['hmac_key' => env('FLOW_HMAC_KEY'), 'session_hours' => 12, 'invitation_delivery' => env('FLOW_INVITATION_DELIVERY', 'disabled'), 'delivery_url' => env('FLOW_DELIVERY_URL'), 'delivery_token' => env('FLOW_DELIVERY_TOKEN'), 'webhook_secret' => env('FLOW_WEBHOOK_SECRET'), 'payment_url' => env('FLOW_PAYMENT_URL'), 'payment_token' => env('FLOW_PAYMENT_TOKEN'), 'demo' => env('FLOW_DEMO', false), 'google_client_id' => env('GOOGLE_CLIENT_ID'),
    // Essai de chaque nouvelle entreprise, puis jours de grâce après toute échéance.
    'trial' => ['days' => 14, 'name' => 'Essai gratuit', 'price_minor' => 0, 'currency' => '', 'max_members' => 25, 'max_sites' => 2, 'dynamic' => true],
    'grace_days' => 7,
];
