<?php

use Torann\GeoIP\Services\IPApi;
use Torann\GeoIP\Services\MaxMindDatabase;

return [

    'log_failures' => true,

    'include_currency' => false,

    /*
    | Service used to resolve visitor IPs to countries. "ipapi" uses the free
    | ip-api.com endpoint (set GEOIP_IPAPI_KEY for the HTTPS pro endpoint);
    | "maxmind_database" uses a local GeoLite2 database.
    */
    'service' => env('GEOIP_SERVICE', 'ipapi'),

    'services' => [

        'ipapi' => [
            'class' => IPApi::class,
            'secure' => true,
            'key' => env('GEOIP_IPAPI_KEY'),
            'continent_path' => storage_path('app/continents.json'),
            'lang' => ['en'],
        ],

        'maxmind_database' => [
            'class' => MaxMindDatabase::class,
            'database_path' => storage_path('app/geoip.mmdb'),
            'update_url' => sprintf('https://download.maxmind.com/app/geoip_download?edition_id=GeoLite2-City&license_key=%s&suffix=tar.gz', env('MAXMIND_LICENSE_KEY')),
            'locales' => ['en'],
        ],

    ],

    // "all" caches every lookup; tags are disabled so any cache store works.
    'cache' => 'all',

    'cache_tags' => [],

    'cache_expires' => 30,

    'default_location' => [
        'ip' => '127.0.0.0',
        'iso_code' => null,
        'country' => null,
        'city' => null,
        'state' => null,
        'state_name' => null,
        'postal_code' => null,
        'lat' => null,
        'lon' => null,
        'timezone' => null,
        'continent' => null,
        'default' => true,
        'currency' => null,
    ],

];
