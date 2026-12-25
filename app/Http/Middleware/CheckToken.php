<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\User;
use Illuminate\Http\Request;
use App\Models\api_authorization;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class CheckToken
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {

        // Check if the token is present in the session
        $sessionToken = $request->token;

        if (!isset($sessionToken)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        // Check if the token is present in the database
        $query = User::where(function ($q) use ($request, $sessionToken) {
            $q->where('id', $request->user_id)
                ->where('company_id', $request->company_id)
                ->whereRaw('BINARY `api_token` = ?', [$sessionToken]);

            if (Schema::hasColumn('users', 'super_api_token')) {
                $q->orWhereRaw('BINARY `super_api_token` = ?', [$sessionToken]);
            }
        });

        $dbToken = $query->first();

        if (!$dbToken) {
            return response()->json(['error' => 'You are Unauthorized'], 401);
        }

        // First-login gates: imported heads must finish setup, members added
        // by a head must set their own password before anything else.
        if ($dbToken->must_setup_login && !$this->setupAllowed($request)) {
            return response()->json([
                'status' => 403,
                'message' => 'Please finish the first-login setup first.',
                'must_setup_login' => true,
            ], 200);
        }

        if ($dbToken->must_change_password && !$this->changePasswordAllowed($request)) {
            return response()->json([
                'status' => 403,
                'message' => 'Please set your own password first.',
                'must_change_password' => true,
            ], 200);
        }

        return $next($request);
    }

    /** Allowed while must_setup_login is set: setup APIs, state/city/shakh lists, logout. */
    private function setupAllowed(Request $request): bool
    {
        $path = $request->path();
        if (stripos($path, 'logout') !== false) {
            return true;
        }
        if (strpos($path, 'api/setup/') === 0) {
            return true;
        }
        if ($request->isMethod('GET') && preg_match('#^api/(state|city|shakh)(/|$)#', $path)) {
            return true;
        }
        return false;
    }

    /** Allowed while must_change_password is set: changepassword + logout. */
    private function changePasswordAllowed(Request $request): bool
    {
        $path = $request->path();
        return stripos($path, 'logout') !== false
            || strpos($path, 'api/user/changepassword') === 0;
    }
}
