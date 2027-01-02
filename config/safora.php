<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Billing
    |--------------------------------------------------------------------------
    |
    | Prices are stored and quoted in SAR. VAT is added on top of the
    | discounted subtotal (docs/sprints/03_BUSINESS_RULES.md §1).
    |
    */

    'currency' => 'SAR',

    'vat_rate' => (float) env('SAFORA_VAT_RATE', 0.15),

    /*
    | The clock the companies work by: round times, "today" and due readings of the daily monitoring are
    | in this zone (the app itself stores UTC).
    */
    'timezone' => env('SAFORA_TIMEZONE', 'Asia/Riyadh'),

    /*
    |--------------------------------------------------------------------------
    | Languages
    |--------------------------------------------------------------------------
    |
    | Every screen ships in Arabic (RTL) and English (LTR). The first entry
    | is the default for guests (docs/sprints/06_I18N.md).
    |
    */

    'locales' => [
        'ar' => ['name' => 'العربية', 'dir' => 'rtl'],
        'en' => ['name' => 'English', 'dir' => 'ltr'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Initial Administrator
    |--------------------------------------------------------------------------
    |
    | Used by AdminSeeder. A password must be set explicitly in production.
    |
    */

    'admin' => [
        'name' => env('SAFORA_ADMIN_NAME', 'مدير النظام'),
        'email' => env('SAFORA_ADMIN_EMAIL', 'admin@safora.test'),
        'password' => env('SAFORA_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Show Passwords (demo and test sites only)
    |--------------------------------------------------------------------------
    |
    | Lets admins show the password of any portal user or agent. While on, an
    | encrypted copy of each password is kept next to its hash, so anyone with
    | the database and APP_KEY can read them all. Before real clients sign in,
    | turn it off and run `php artisan safora:passwords:recover --forget`.
    |
    */

    'show_passwords' => (bool) env('SAFORA_SHOW_PASSWORDS', false),

];
