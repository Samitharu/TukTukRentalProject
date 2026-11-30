<?php

declare(strict_types=1);

return [
    'name' => 'Core',

    // Business contact details. Placeholders until the business owner
    // supplies real values (see docs/01-architecture.md §7) — becomes
    // admin-editable via the Settings screen in Phase 7; .env-driven for
    // now so it's one place to change ahead of that.
    'business' => [
        'phone' => env('BUSINESS_PHONE', '+94 00 000 0000'),
        // A second number shown beside the first in the footer; optional.
        'phone_2' => env('BUSINESS_PHONE_2', ''),
        'whatsapp' => env('BUSINESS_WHATSAPP', '94000000000'), // digits only, no + or spaces
        'email' => env('BUSINESS_EMAIL', 'hello@mirandatuktuk.example'),
        'address' => env('BUSINESS_ADDRESS', '[Address pending — see docs/01-architecture.md §7]'),
        // The town the business operates from — the local-search target
        // ("tuk tuk rental Negombo") in the home page's structured data.
        'city' => env('BUSINESS_CITY', 'Negombo'),
        // Short line shown under the brand name in the header logo mark
        // (e.g. "Ride Sri Lanka") — optional, blank by default.
        'tagline' => env('BUSINESS_TAGLINE', ''),
    ],

    // Christmas Santa hat on the header logo. "auto" shows it from
    // 20 November to 6 January each year; "on" / "off" force it.
    'santa_hat' => env('SANTA_HAT', 'auto'),
];
