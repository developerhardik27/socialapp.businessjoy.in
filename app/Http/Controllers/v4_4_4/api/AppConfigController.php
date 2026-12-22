<?php

namespace App\Http\Controllers\v4_4_4\api;

use Illuminate\Http\Request;

class AppConfigController extends commonController
{
    /**
     * GET app-config — server-controlled app settings (map endpoints etc.).
     */
    public function show(Request $request)
    {
        return response()->json([
            'status' => 200,
            'config' => [
                'map_tile_url'       => config('mobile.map_tile_url'),
                'address_lookup_url' => config('mobile.address_lookup_url'),
            ],
        ]);
    }
}
