<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Http\Controllers\admin\AdminLoginController;

class GoogleAuthController extends Controller
{
    private const STATE_SESSION_KEY = 'google_oauth_state';
    private const STATE_TTL_SECONDS = 600; // 10 minutes

    /**
     * Step 1: redirect the user to Google's OAuth consent screen.
     * Optional query params (tenant context): company_id, user_id, return_url.
     */
    public function redirect(Request $request)
    {
        if (empty(config('services.google.client_id')) || empty(config('services.google.redirect'))) {
            Log::error('Google OAuth is not configured (missing client_id or redirect).');
            return redirect()->route('admin.login')->with('error', 'Google login is not configured. Please contact support.');
        }

        $nonce = Str::random(40);

        $payload = [
            'nonce'      => $nonce,
            'company_id' => $request->query('company_id'),
            'user_id'    => $request->query('user_id'),
            'return_url' => $request->query('return_url'),
            'created_at' => time(),
        ];

        // nonce stored in session; the full context travels encrypted inside `state`
        $request->session()->put(self::STATE_SESSION_KEY, $nonce);

        $params = [
            'client_id'     => config('services.google.client_id'),
            'redirect_uri'  => config('services.google.redirect'),
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'state'         => Crypt::encryptString(json_encode($payload)),
            'access_type'   => 'online',
            'prompt'        => 'select_account',
        ];

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
    }

    /**
     * Step 2: Google redirects back here with ?code=...&state=...
     * Verifies the state, exchanges the code, logs the user in on the admin
     * guard (which also switches to the company DB), then redirects to the
     * tenant return_url carried in the state.
     */
    public function callback(Request $request)
    {
        $fail = function (string $message) {
            return redirect()->route('admin.login')->with('error', $message);
        };

        // user denied access or Google returned an error
        if ($request->filled('error')) {
            Log::warning('Google OAuth denied by user or error: ' . $request->query('error'));
            return $fail('Google login was cancelled or denied. Please try again.');
        }

        // verify state: decrypts and nonce must match the session value
        $state = $this->decodeState($request->query('state'), $request);
        if ($state === false) {
            Log::warning('Google OAuth callback with invalid or expired state.', ['ip' => $request->ip()]);
            return $fail('Google login failed. Please try again.');
        }

        if (!$request->filled('code')) {
            Log::warning('Google OAuth callback received no authorization code.');
            return $fail('Google login failed. Please try again.');
        }

        // exchange the code for tokens (uses the same fixed redirect_uri)
        $tokenData = $this->exchangeCode($request->query('code'));
        if (!$tokenData || empty($tokenData['id_token'])) {
            return $fail('Google login failed. Please try again.');
        }

        // verify the id_token (signature, audience, issuer, expiry, email_verified)
        $payload = $this->verifyIdToken($tokenData['id_token']);
        if (!$payload) {
            return $fail('Google login failed. Please try again.');
        }

        // find the user by the verified email — same lookup as the password
        // login, preferring a non-deleted row when duplicates share this email
        $email = trim($payload['email']);
        $user = User::where('email', $email)->orderByRaw('COALESCE(is_deleted, 0)')->orderBy('id')->first();

        if (!$user) {
            return $fail('This Gmail is not registered with the Mandal. Please contact your admin.');
        }

        if ($user->is_deleted == 1) {
            return $fail('Account has been deleted');
        }

        // log in on the admin guard and run the standard post-login flow
        // (validates role/status, issues the api_token, switches to the company DB)
        Auth::guard('admin')->loginUsingId($user->id);
        $admin = Auth::guard('admin')->user();

        $adminLogin = new AdminLoginController();
        $authResponse = $adminLogin->completeAdminAuthentication($request, $admin, false, 'google');
        $responseData = $authResponse->getData(true);

        if (($responseData['status'] ?? 500) != 200) {
            Log::warning('Google OAuth post-login rejected.', ['email' => $email, 'response' => $responseData]);
            return $fail($responseData['message'] ?? 'Google login failed. Please try again.');
        }

        // populate the web session (permissions, menus, etc.)
        $sessionResponse = $adminLogin->establishWebSession($authResponse)->getData(true);

        // tenant context from state: redirect back to return_url (relative paths only),
        // otherwise fall back to the normal post-login landing page
        $returnUrl = $state['return_url'] ?? null;
        if (!$returnUrl || !str_starts_with($returnUrl, '/') || str_starts_with($returnUrl, '//')) {
            $returnUrl = $sessionResponse['redirectUrl'] ?? route('admin.welcome');
        }

        return redirect()->to($returnUrl);
    }

    /**
     * Decrypt the state parameter and verify the nonce against the session.
     */
    private function decodeState($state, Request $request)
    {
        if (empty($state)) {
            return false;
        }

        try {
            $payload = json_decode(Crypt::decryptString($state), true);
        } catch (\Exception $e) {
            Log::warning('Google OAuth state decryption failed: ' . $e->getMessage());
            return false;
        }

        $sessionNonce = $request->session()->pull(self::STATE_SESSION_KEY);
        if (empty($payload['nonce']) || empty($sessionNonce) || $payload['nonce'] !== $sessionNonce) {
            return false;
        }

        if (empty($payload['created_at']) || $payload['created_at'] < time() - self::STATE_TTL_SECONDS) {
            return false;
        }

        return $payload;
    }

    /**
     * Exchange the authorization code for tokens at Google.
     */
    private function exchangeCode(string $code)
    {
        try {
            $client = new \GuzzleHttp\Client();
            $response = $client->post('https://oauth2.googleapis.com/token', [
                'form_params' => [
                    'code'          => $code,
                    'client_id'     => config('services.google.client_id'),
                    'client_secret' => config('services.google.client_secret'),
                    'redirect_uri'  => config('services.google.redirect'),
                    'grant_type'    => 'authorization_code',
                ],
                'timeout' => 10,
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('Google OAuth token exchange failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Verify a Google id_token and validate its claims.
     */
    private function verifyIdToken(string $idToken)
    {
        try {
            $client = new \Google_Client();
            $payload = $client->verifyIdToken($idToken);
        } catch (\Exception $e) {
            Log::error('Google id_token verification error: ' . $e->getMessage());
            return false;
        }

        $validIssuers = ['accounts.google.com', 'https://accounts.google.com'];
        if (
            !$payload
            || empty($payload['aud']) || !in_array($payload['aud'], config('services.google.allowed_audiences'))
            || empty($payload['iss']) || !in_array($payload['iss'], $validIssuers)
            || empty($payload['exp']) || $payload['exp'] < time()
            || empty($payload['email_verified'])
            || empty($payload['email'])
        ) {
            return false;
        }

        return $payload;
    }
}
