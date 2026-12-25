<?php

namespace App\Http\Controllers\api;

use App\Models\User;
use App\Models\company;
use App\Models\company_detail;
use App\Mail\ForgotPasswordMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Http\Controllers\Controller;

class LoginController extends Controller
{
    /**
     * Handle user login API request
     */
    public function login(Request $request)
    {
        // Validate request
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Find user by email
        $user = User::where('email', $request->email)->first();

        if (!$user) {
            return response()->json([
                'status' => 404,
                'message' => 'Email not registered'
            ], 404);
        }

        // Check if user is deleted
        if ($user->is_deleted == 1) {
            return response()->json([
                'status' => 403,
                'message' => 'Account has been deleted'
            ], 403);
        }

        // Check if user is active
        if ($user->is_active != 1) {
            return response()->json([
                'status' => 403,
                'message' => 'Account is inactive. Please contact support.'
            ], 403);
        }

        // Verify password
        if (!Hash::check($request->password, $user->password)) {
            return response()->json([
                'status' => 401,
                'message' => 'Invalid credentials'
            ], 401);
        }

        // Check user role
        if (!in_array($user->role, [1, 2, 3])) {
            return response()->json([
                'status' => 403,
                'message' => 'Unauthorized access'
            ], 403);
        }

        return $this->completeLogin($user, $request, 'direct');
    }

    /**
     * Handle Google login API request
     * Verifies the Google id_token, then logs in an existing user by email.
     * Never creates new accounts.
     */
    public function googleLogin(Request $request)
    {
        // Validate request
        $validator = Validator::make($request->all(), [
            'id_token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Verify the id_token with Google
        $payload = null;
        try {
            $client = new \Google_Client();
            $payload = $client->verifyIdToken($request->id_token);
        } catch (\Exception $e) {
            \Log::error('Google id_token verification error: ' . $e->getMessage());
            $payload = null;
        }

        // Debug log: what the app sent and what Google returned
        \Log::info('Google login attempt', [
            'request_data' => $request->except('id_token'),
            'token_aud' => $payload['aud'] ?? null,
            'token_iss' => $payload['iss'] ?? null,
            'token_email' => $payload['email'] ?? null,
            'token_email_verified' => $payload['email_verified'] ?? null,
        ]);

        // Validate payload claims
        $validIssuers = ['accounts.google.com', 'https://accounts.google.com'];
        if (
            !$payload
            || empty($payload['aud']) || !in_array($payload['aud'], config('services.google.allowed_audiences'))
            || empty($payload['iss']) || !in_array($payload['iss'], $validIssuers)
            || empty($payload['exp']) || $payload['exp'] < time()
            || empty($payload['email_verified'])
            || empty($payload['email'])
        ) {
            return response()->json([
                'status' => 401,
                'message' => 'Google login failed. Please try again.'
            ], 401);
        }

        // Find user by verified email — same lookup as auth/login
        // (User::where('email', ...)->first()), but when duplicate rows share
        // this email, prefer a non-deleted row so a stale deleted duplicate
        // can never shadow the active account. Never trust the email sent by the app.
        $email = trim($payload['email']);

        // Debug log: every users row matching this email (shows duplicates)
        \Log::info('Google login - user rows matching email', [
            'email' => $email,
            'rows' => User::where('email', $email)
                ->get(['id', 'email', 'company_id', 'role', 'is_active', 'is_deleted'])
                ->toArray(),
        ]);

        $user = User::where('email', $email)->orderByRaw('COALESCE(is_deleted, 0)')->orderBy('id')->first();

        // Debug log: which row was selected
        \Log::info('Google login - selected user', $user ? [
            'id' => $user->id,
            'email' => $user->email,
            'company_id' => $user->company_id,
            'role' => $user->role,
            'is_active' => $user->is_active,
            'is_deleted' => $user->is_deleted,
        ] : ['selected' => null]);

        if (!$user) {
            return response()->json([
                'status' => 404,
                'message' => 'This Gmail is not registered with the Mandal. Please contact your admin.'
            ], 404);
        }

        // Check if user is deleted (only reached when every duplicate row is deleted)
        if ($user->is_deleted == 1) {
            return response()->json([
                'status' => 403,
                'message' => 'Account has been deleted'
            ], 403);
        }

        // Check if user is active
        if ($user->is_active != 1) {
            return response()->json([
                'status' => 403,
                'message' => 'Account is inactive. Please contact support.'
            ], 403);
        }

        // Check user role
        if (!in_array($user->role, [1, 2, 3])) {
            return response()->json([
                'status' => 403,
                'message' => 'Unauthorized access'
            ], 403);
        }

        // Accounts that must finish first-login setup or set their own
        // password can't use Google login until that is done.
        if ($user->must_setup_login || $user->must_change_password) {
            return response()->json([
                'status' => 403,
                'message' => 'Please log in with your email and password to finish the first-login setup.',
                'must_setup_login' => (bool) $user->must_setup_login,
                'must_change_password' => (bool) $user->must_change_password,
            ], 403);
        }

        return $this->completeLogin($user, $request, 'google');
    }

    /**
     * Complete the login process: issue token, end other sessions (one device
     * per account), record login history and return the login response.
     */
    private function completeLogin($user, Request $request, $via)
    {
        // Accounts in API_MULTI_DEVICE_EMAILS (e.g. the app-review test account)
        // keep one shared token so simultaneous logins on several phones all
        // stay valid — normal accounts still get a fresh token per login
        // (one device per account).
        $multiDeviceEmails = array_filter(array_map(
            fn ($e) => strtolower(trim($e)),
            explode(',', (string) env('API_MULTI_DEVICE_EMAILS', ''))
        ));
        // is_review flag covers it even if the account's email was changed
        $isMultiDevice = $user->is_review == 1
            || in_array(strtolower((string) $user->email), $multiDeviceEmails, true);

        if ($isMultiDevice && $user->api_token) {
            $api_token = $user->api_token;
        } else {
            // Generate unique API token
            do {
                $api_token = Str::random(60);
            } while (User::where('api_token', $api_token)->exists());
        }

        // Update user with new token
        $user->update([
            'api_token' => $api_token,
            'user_login' => 1
        ]);

        // Get company details
        $company = company::find($user->company_id);
        if (!$company) {
            return response()->json([
                'status' => 404,
                'message' => 'Company not found'
            ], 404);
        }

        // Debug log: which company database was selected
        \Log::info('Login - company database selected', [
            'via' => $via,
            'user_id' => $user->id,
            'company_id' => $company->id,
            'dbname' => $company->dbname,
        ]);

        // Switch to company database
        config(['database.connections.dynamic_connection.database' => $company->dbname]);
        DB::purge('dynamic_connection');
        DB::reconnect('dynamic_connection');

        // Get user permissions from dynamic database
        $permissions = [];
        try {
            $rpData = DB::connection('dynamic_connection')
                ->table('user_permissions')
                ->select('rp')
                ->where('user_id', $user->id)
                ->first();

            $permissions = $rpData ? json_decode($rpData->rp, true) : [];
        } catch (\Exception $e) {
            // Log error but continue
            \Log::error('Failed to fetch user permissions: ' . $e->getMessage());
        }

        // Get company details
        $company_details = null;
        if ($company->company_details_id) {
            $company_details = company_detail::find($company->company_details_id);
        }

        // Member ID of the user's linked family person (company DB)
        $member_id = null;
        if ($user->family_person_id) {
            try {
                $member_id = DB::connection('dynamic_connection')
                    ->table('family_person')
                    ->where('id', $user->family_person_id)
                    ->value('member_id');
            } catch (\Exception $e) {
                $member_id = null;
            }
        }

        // Record login activity
        $this->recordLoginActivity($user, $request, $via, 'success');

        return response()->json([
            'status' => 200,
            'message' => 'Login successful',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->firstname . ' ' . $user->lastname,
                    'email' => $user->email,
                    'role' => $user->role,
                    'company_id' => $user->company_id,
                    'country_id' => $user->country_id,
                    'state_id' => $user->state_id,
                    'city_id' => $user->city_id,
                    'default_module' => $user->default_module,
                    'default_page' => $user->default_page,
                    'family_person_id' => $user->family_person_id,
                    'member_id' => $member_id,
                    'can_moderate' => (bool) ($user->can_moderate ?? false),
                    'must_setup_login' => (bool) ($user->must_setup_login ?? false),
                    'must_change_password' => (bool) ($user->must_change_password ?? false),
                ],
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'app_version' => $company->app_version,
                    'dbname' => $company->dbname,
                ],
                'company_details' => $company_details ? [
                    'gst_no' => $company_details->gst_no,
                    'country_id' => $company_details->country_id,
                    'state_id' => $company_details->state_id,
                    'city_id' => $company_details->city_id,
                ] : null,
                'api_token' => $api_token,
                'permissions' => $permissions,
                'token_type' => 'Bearer',
                'expires_in' => config('sanctum.expiration', 525600) // minutes (1 year default)
            ]
        ]);
    }

    /**
     * Handle user logout API request
     */
    public function logout(Request $request)
    {
        $token = $request->bearerToken() ?? $request->input('api_token');

        if (!$token) {
            return response()->json([
                'status' => 401,
                'message' => 'Authorization token not provided'
            ], 200);
        }

        // Find user by token (check both api_token and super_api_token)
        $user = User::where('api_token', $token)
            ->orWhere('super_api_token', $token)
            ->first();

        if (!$user) {
            return response()->json([
                'status' => 401,
                'message' => 'Invalid or expired token'
            ], 200);
        }

        // Multi-device accounts share one token across phones — a logout on one
        // phone must not invalidate the token for the others. The is_review
        // flag keeps this working even if the account's email was changed.
        $multiDeviceEmails = array_filter(array_map('trim', explode(',', strtolower((string) env('API_MULTI_DEVICE_EMAILS', '')))));
        if ($user->is_review == 1 || in_array(strtolower($user->email), $multiDeviceEmails, true)) {
            return response()->json([
                'status' => 200,
                'message' => 'Logged out successfully'
            ], 200);
        }

        // Determine which token to revoke
        $updateField = $user->super_api_token === $token ? 'super_api_token' : 'api_token';

        // Update user login status and clear token
        User::where('id', $user->id)->update([
            'user_login' => 0,
            $updateField => null
        ]);

        // Record logout activity
        // $this->recordLoginActivity($user, $request, 'api', 'logout');

        return response()->json([
            'status' => 200,
            'message' => 'Logged out successfully'
        ], 200);
    }

    /**
     * Get authenticated user profile
     */
    public function profile(Request $request)
    {
        $token = $request->bearerToken() ?? $request->input('api_token');

        if (!$token) {
            return response()->json([
                'status' => 401,
                'message' => 'Authorization token not provided'
            ], 200);
        }

        // Find user by token (check both api_token and super_api_token)
        $user = User::where('api_token', $token)
            ->orWhere('super_api_token', $token)
            ->first();

        if (!$user) {
            return response()->json([
                'status' => 401,
                'message' => 'Invalid or expired token'
            ], 200);
        }

        // Get company details
        $company = company::find($user->company_id);
        $company_details = null;
        
        if ($company && $company->company_details_id) {
            $company_details = company_detail::find($company->company_details_id);
        }

        return response()->json([
            'status' => 200,
            'message' => 'Profile retrieved successfully',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->firstname . ' ' . $user->lastname,
                    'email' => $user->email,
                    'role' => $user->role,
                    'company_id' => $user->company_id,
                    'country_id' => $user->country_id,
                    'state_id' => $user->state_id,
                    'city_id' => $user->city_id,
                    'default_module' => $user->default_module,
                    'default_page' => $user->default_page,
                    'is_active' => $user->is_active,
                    'created_at' => $user->created_at,
                ],
                'company' => $company ? [
                    'id' => $company->id,
                    'name' => $company->name,
                    'app_version' => $company->app_version,
                ] : null,
                'company_details' => $company_details ? [
                    'gst_no' => $company_details->gst_no,
                    'country_id' => $company_details->country_id,
                    'state_id' => $company_details->state_id,
                    'city_id' => $company_details->city_id,
                ] : null,
            ]
        ]);
    }

    /**
     * Refresh API token
     */
    public function refreshToken(Request $request)
    {
        $token = $request->bearerToken() ?? $request->input('api_token');

        if (!$token) {
            return response()->json([
                'status' => 401,
                'message' => 'Authorization token not provided'
            ], 200);
        }

        // Find user by token (check both api_token and super_api_token)
        $user = User::where('api_token', $token)
            ->orWhere('super_api_token', $token)
            ->first();

        if (!$user) {
            return response()->json([
                'status' => 401,
                'message' => 'Invalid or expired token'
            ], 200);
        }

        // Generate new API token
        do {
            $new_token = Str::random(60);
        } while (User::where('api_token', $new_token)->exists());

        // Determine which token field to update
        $updateField = $user->super_api_token === $token ? 'super_api_token' : 'api_token';

        // Update user token
        $user->update([$updateField => $new_token]);

        return response()->json([
            'status' => 200,
            'message' => 'Token refreshed successfully',
            'data' => [
                'api_token' => $new_token,
                'token_type' => 'Bearer',
                'expires_in' => config('sanctum.expiration', 525600)
            ]
        ]);
    }

    /**
     * Handle forgot password API request
     * Sends a password reset link to the user's email.
     * Same as the web forgot_password flow - no reCAPTCHA check.
     */
    public function forgotPassword(Request $request)
    {
        // Validate request
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Find user by email
        $user = User::where('email', $request->email)->first();

        if (!$user) {
            return response()->json([
                'status' => 404,
                'message' => 'Email not registered'
            ], 404);
        }

        // Check if user is deleted
        if ($user->is_deleted == 1) {
            return response()->json([
                'status' => 403,
                'message' => 'Account has been deleted'
            ], 403);
        }

        // Review (Play Store) account: password is managed by the seed command only
        if ($user->is_review) {
            return response()->json([
                'status' => 403,
                'message' => "This is a shared test account for app review and its password can't be changed."
            ], 403);
        }

        // Accounts that must finish first-login setup can't use the reset link
        if ($user->must_setup_login || $user->must_change_password) {
            return response()->json([
                'status' => 403,
                'message' => 'Please finish the first-login setup first.'
            ], 403);
        }

        // Generate reset token and send reset link email
        $user->pass_token = Str::random(40);
        $user->save();

        Mail::to($user->email)->send(new ForgotPasswordMail($user));

        return response()->json([
            'status' => 200,
            'message' => 'Password reset link sent. Please check your email inbox.'
        ]);
    }

    /**
     * Record login/logout activity
     */
    private function recordLoginActivity($user, $request, $via, $status)
    {
        try {
            // client can send ip / country / device / browser in the request; otherwise detect server-side
            $ip = $request->input('ip')
                ?? ($request->header('X-Forwarded-For') ?? $request->server('REMOTE_ADDR'));

            // Get device and browser info
            $agent = new \Jenssegers\Agent\Agent();
            $device = $request->input('device')
                ?? ($agent->isDesktop() ? 'Desktop' : ($agent->isMobile() ? 'Mobile' : 'Tablet'));
            $browser = $request->input('browser') ?? $agent->browser();

            // Get country from request or lookup by IP
            $country = $request->input('country');
            if (empty($country)) {
                $country = 'Unknown';
                try {
                    $client = new \GuzzleHttp\Client();
                    $response = $client->get("http://ip-api.com/json/{$ip}");
                    $data = json_decode($response->getBody(), true);
                    $country = $data['status'] === 'fail' ? 'Unknown' : $data['country'];
                } catch (\Exception $e) {
                    // Continue with Unknown country
                }
            }

            $activityData = [
                'user_id' => $user->id,
                'username' => $user->email,
                'ip' => $ip,
                'country' => $country,
                'device' => $device,
                'browser' => $browser,
                'status' => $status,
                'via' => $via,
                'company_id' => $user->company_id,
            ];

            \App\Models\user_activity::create($activityData);

        } catch (\Exception $e) {
            \Log::error('Failed to record login activity: ' . $e->getMessage());
        }
    }
}
