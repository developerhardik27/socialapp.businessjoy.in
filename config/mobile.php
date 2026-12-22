<?php

/*
 * Values the mobile app reads via GET /api/app-config so they can be
 * changed on the server without an app update.
 */
return [
    'map_tile_url'       => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    'address_lookup_url' => env('ADDRESS_LOOKUP_URL', 'https://nominatim.openstreetmap.org/reverse'),
];
