<?php

/*
|--------------------------------------------------------------------------
| Admin chat assistant (Claude)
|--------------------------------------------------------------------------
| A chat bubble in the admin area helps the HACCP team draft the HACCP plan of a new product, from a description
| or from an uploaded seed-workbook file. Claude never touches the database: it asks for data and edits drafts
| through tools (App\Services\Assistant\Tools) that Laravel runs and checks. Nothing reaches the reference library
| until an admin presses «إنشاء المنتج» on the draft page (App\Services\Haccp\Drafts\PlanDraftCommitter).
*/

return [

    // Off until an API key is set; ASSISTANT_ENABLED=false hides the bubble and closes the endpoints (kill switch)
    'enabled' => (bool) env('ASSISTANT_ENABLED', true) && filled(env('ANTHROPIC_API_KEY')),

    'api_key' => env('ANTHROPIC_API_KEY'),
    'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
    'api_version' => '2023-06-01',

    // Drafting a plan is analytical work: Sonnet by default, claude-haiku-5-5 is cheaper
    'model' => env('ASSISTANT_MODEL', 'claude-sonnet-5-5'),
    // The model may think first, and thinking counts towards this
    'max_tokens' => (int) env('ASSISTANT_MAX_TOKENS', 8192),
    'timeout' => (int) env('ASSISTANT_TIMEOUT', 90),

    // Some networks drop a share of new connections to the API: give up on a connection quickly and try again
    // (nothing is sent before the connection opens). Attempts after the first, also for 429 / 5xx.
    'connect_timeout' => (int) env('ASSISTANT_CONNECT_TIMEOUT', 5),
    'retries' => (int) env('ASSISTANT_RETRIES', 4),

    // Claude ↔ tools round trips for one admin message
    'max_tool_rounds' => 10,

    // Admin messages per conversation, then a new chat is needed
    'max_user_messages' => 60,

    'max_message_length' => 4000,

    // Messages sent to Claude each time: the latest ones of the conversation
    'history_messages' => 40,

    // Rows a list tool returns at most
    'max_results' => 10,

    // Uploaded workbooks: size and products per file (more → php artisan safora:seed:merge-plans)
    'max_upload_kb' => 10240,
    'max_products_per_upload' => 10,

    // Mailbox «translate» hint: a temporary machine translation of one message (Arabic ↔ English) on request,
    // kept in the cache only. Off without an API key; MAIL_TRANSLATION_ENABLED=false hides the button.
    'translation' => [
        'enabled' => (bool) env('MAIL_TRANSLATION_ENABLED', true) && filled(env('ANTHROPIC_API_KEY')),
        'model' => env('MAIL_TRANSLATION_MODEL', 'claude-opus-5-5'),
        'max_tokens' => (int) env('MAIL_TRANSLATION_MAX_TOKENS', 16000),
        'cache_days' => 30,
    ],

    // English for data typed in Arabic only (names of companies, branches, people, roles; products, stages and
    // limits added without English): EnglishFiller fills the empty English after the response, and
    // `php artisan safora:english:fill` fills what is still missing. Off without an API key or with ENGLISH_FILL_ENABLED=false.
    'english_fill' => [
        'enabled' => (bool) env('ENGLISH_FILL_ENABLED', true) && filled(env('ANTHROPIC_API_KEY')),
        'model' => env('ENGLISH_FILL_MODEL', 'claude-opus-5-5'),
        'max_tokens' => 16000,
        'batch' => 40,
    ],

    // Messages per admin
    'per_minute' => 20,
    'per_hour' => 200,

];
