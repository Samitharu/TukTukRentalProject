<?php

declare(strict_types=1);

return [
    'name' => 'Package',

    /*
     * Slugs of package pages taken off the website, so old links (search
     * results, bookmarks) get a 301 instead of a 404. Matched in any
     * language. Deleted records are also recognised by their leftover slug
     * rows; this list covers the ones that may have none any more.
     */
    'retired_slugs' => [
        // Removed category => the booking style (Package::KIND_*) whose
        // first category with packages on show replaces it.
        'categories' => [
            'vehicle-rent' => 'vehicle',
            'fahrzeugvermietung' => 'vehicle',
            'location-de-vehicules' => 'vehicle',
            'arenda-transporta' => 'vehicle',
        ],

        // Removed packages, sent to the packages list.
        'packages' => [
            'special-tour',
        ],
    ],
];
