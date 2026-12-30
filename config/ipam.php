<?php

/*
 * The IPAM database. An empty value takes the app's own MySQL connection setting; the database name defaults to
 * ispgrid_ipam. Read here, not in the service provider, so the values survive `config:cache`.
 */
return [
    'database' => [
        'host' => env('IPAM_DB_HOST'),
        'port' => env('IPAM_DB_PORT'),
        'database' => env('IPAM_DB_DATABASE'),
        'username' => env('IPAM_DB_USERNAME'),
        'password' => env('IPAM_DB_PASSWORD'),
    ],
];
