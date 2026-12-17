<?php

return [

    'provider' => env('AI_PROVIDER', 'auto'),

    'model' => env('AI_MODEL', 'gemini-3.1-flash-lite'),

    'fallback_models' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'AI_FALLBACK_MODELS',
            'gemini-3.5-flash-lite,gemini-flash-lite-latest'
        ))
    ))),

    'api_key' => env('AI_API_KEY') ?: env('API_KEY'),

    'base_url' => env('AI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),

    'timeout' => (int) env('AI_TIMEOUT', 25),

    'ca_bundle' => env('AI_CA_BUNDLE'),

    'scoring_weights' => [
        'required_skills' => 50,
        'preferred_skills' => 20,
        'experience' => 20,
        'education_qualifications' => 10,
    ],

];
