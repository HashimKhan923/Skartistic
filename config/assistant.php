<?php

// The AI assistant. Prices are in US dollars per million tokens, as published by Anthropic (December 2026).
// When Anthropic changes them, change them here: the monthly limit is worked out from these numbers.
return [
    'url' => env('ASSISTANT_URL', 'https://api.anthropic.com/v1'),
    'models' => [
        'claude-opus-5-6'   => ['name' => 'Opus 5.6', 'hint' => 'Best answers', 'in' => 4.0, 'out' => 20.0, 'read' => 0.20, 'fallback' => true],
        'claude-sonnet-5-6' => ['name' => 'Sonnet 5.6', 'hint' => 'Half the price of Opus', 'in' => 2.0, 'out' => 10.0, 'read' => 0.10, 'fallback' => true],
        'claude-haiku-5-5'  => ['name' => 'Haiku 5.5', 'hint' => 'Cheapest, for simple questions', 'in' => 0.1, 'out' => 0.5, 'read' => 0.01, 'long' => 5, 'fallback' => false],
    ],
    // When another model had to step in and its price is not listed above
    'unknown' => ['in' => 5.0, 'out' => 25.0, 'read' => 0.50],
    'default_model' => 'claude-opus-5-6',
    'default_budget' => 10,  // dollars a month
    'default_daily' => 40,   // questions a day for each person
    'max_tokens' => 16000,
    'steps' => 8,            // how often it may look something up for one question
    'longest' => 90000,      // tokens after which a conversation has to start again
    'keep_days' => 90,       // conversations are deleted after this many days without a question
];
