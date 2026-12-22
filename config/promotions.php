<?php

return [
    'timezone' => 'Africa/Cairo',
    'packages' => [
        'weekly' => ['weeks' => 1, 'price' => (int) env('PROMOTION_WEEKLY_PRICE', 500)],
        'monthly' => ['weeks' => 4, 'price' => (int) env('PROMOTION_MONTHLY_PRICE', 1500)],
    ],
    'ai_key' => env('PROMOTION_AI_API_KEY'),
    'ai_model' => env('PROMOTION_AI_MODEL', 'gpt-4o-mini'),
    'ai_url' => env('PROMOTION_AI_URL', 'https://api.openai.com/v1/chat/completions'),
];
