<?php

namespace App\Http\Controllers\admin;

use App\Models\User;
use GuzzleHttp\Client;
use App\Models\company;
use Illuminate\Support\Str;
use Jenssegers\Agent\Agent;
use Illuminate\Http\Request;
use App\Models\user_activity;
use App\Mail\ForgotPasswordMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Models\company_detail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;

class AdminLoginController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('admin.login');
    }

    // check user permission function
    // check user permission function
    public function hasPermission($json, $module)
    {
        if (isset($json[$module]) && !empty($module)) {
            foreach ($json[$module] as $submodule => $permissions) {

                // Skip "loginhistory"
                if ($submodule == 'loginhistory') {
                    continue;
                }

                foreach ($permissions as $action => $allowed) {
                    if ($action === "show" && $allowed == 1) {
                        return true;
                    }
                }
            }
        }

        return false; // Don't forget to return false if nothing matched
    }

    // check dashboard permission function
    public function hasDashboardPermission($json, $module)
    {
        if (isset($json[$module]) && !empty($module)) {
            foreach ($json[$module] as $key => $value) {
                if (is_string($key) && stripos($key, 'dashboard') !== false) {
                    foreach ($value as $key2 => $value2) {
                        if ($key2 === "show" && $value2 == 1) {
                            return true;
                        }
                    }
                }
            }
        }
    }

    public function authenticate(Request $request, $userid = null)
    {
        // Bypass reCAPTCHA if $userid is set
        if ($userid !== null) {
            return $this->proceedWithAuthentication($request, $userid);
        }


        if (app()->environment('testing')) {
            return $this->proceedWithAuthentication($request, $userid);
        }

        // Get the reCAPTCHA response token
        $recaptchaResponse = $request->input('g-recaptcha-response');

        if (empty($recaptchaResponse)) {
            return response()->json([
                'status' => 500,
                'message' => 'reCAPTCHA response is missing.',
            ], 500);
        }

        $secretKey = env('RECAPTCHA_SECRET_KEY'); // Get the secret key from .env file

        // Send a request to Google's reCAPTCHA API to verify the token
        $client = new Client();
        $response = $client->post('https://www.google.com/recaptcha/api/siteverify', [
            'form_params' => [
                'secret' => $secretKey,
                'response' => $recaptchaResponse,
            ],
        ]);

        $data = json_decode($response->getBody()->getContents());

        if ($data->success && $data->score >= 0.7) {
            return $this->proceedWithAuthentication($request, $userid);
        }

        // If verification fails, send an error response
        return response()->json([
            'status' => 500,
            'message' => 'reCAPTCHA verification failed. Please try again.',
        ]);
    }


    // helper function for authentication

    private function proceedWithAuthentication(Request $request, $userid)
    {
        return $this->establishWebSession($this->apiAuthenticate($request, $userid));
    }

    // shared session builder for password and google logins
    private function establishWebSession($authResponse)
    {
        $response = $authResponse->getData(true);

        if ($response['status'] != '200') {
            return response()->json($response, $response['status']);
        }

        $responseData = $response['data'];
        $user = $responseData['user'];
        $companyDetails = $responseData['company_details'];
        $defaultModule = $responseData['default_module'];
        $defaultPage = $responseData['default_page'];

        session([
            'api_token' => $responseData['api_token'],
            'user_permissions' => $responseData['permissions'],
            'user' => $user,
            'folder_name' => $responseData['app_version'],
            'admin_role' => $user['role'],
            'user_id' => $user['id'],
            'company_id' => $user['company_id'],
            'country_id' => $user['country_id'],
            'state_id' => $user['state_id'],
            'city_id' => $user['city_id'],
            'company_country_id' => $companyDetails['country_id'],
            'company_state_id' => $companyDetails['state_id'],
            'company_city_id' => $companyDetails['city_id'],
            'company_gst_no' => $companyDetails['gst_no'],
            'name' => $user['name'],
            'loggedby' => $responseData['loggedby'],
            // other session data if needed
        ]);

        if (session_status() !== PHP_SESSION_ACTIVE)
            session_start();
        $_SESSION['folder_name'] = session('folder_name');

        $menus = [];
        $allmenus = [];

        /*
        * $menus (using in dashboard for showing menus) 
        */

        if ($this->hasPermission($responseData['permissions'], "invoicemodule")) {
            session(['invoice' => "yes"]);
            session(['menu' => 'invoice']);
            $allmenus[] = 'invoice';
            if ($this->hasDashboardPermission($responseData['permissions'], 'invoicemodule')) {
                $menus[] = 'invoice';
            }
        }

        if ($this->hasPermission($responseData['permissions'], "quotationmodule")) {
            session(['quotation' => "yes"]);
            $allmenus[] = 'quotation';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice'])))) {
                session(['menu' => 'quotation']);
            }
            if ($this->hasDashboardPermission($responseData['permissions'], 'quotationmodule')) {
                $menus[] = 'quotation';
            }
        }

        if ($this->hasPermission($responseData['permissions'], "leadmodule")) {
            session(['lead' => "yes"]);
            $allmenus[] = 'lead';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'quotation'])))) {
                session(['menu' => 'lead']);
            }
            if ($this->hasDashboardPermission($responseData['permissions'], 'leadmodule')) {
                $menus[] = 'lead';
            }
        }

        if ($this->hasPermission($responseData['permissions'], "customersupportmodule")) {
            session(['customersupport' => "yes"]);
            $allmenus[] = 'customersupport';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'lead', 'quotation'])))) {
                session(['menu' => 'Customer support']);
            }
            // $menus[] = 'customersupport';
        }

        if ($this->hasPermission($responseData['permissions'], "adminmodule")) {
            session(['admin' => "yes"]);
            $allmenus[] = 'admin';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'lead', 'quotation', 'customersupport'])))) {
                session(['menu' => 'admin']);
            }

            if ($this->hasDashboardPermission($responseData['permissions'], 'adminmodule') && $user['company_id'] == 1) {
                $menus[] = 'admin';
            }
        }

        if ($this->hasPermission($responseData['permissions'], "inventorymodule")) {
            session(['inventory' => "yes"]);
            $allmenus[] = 'inventory';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'lead', 'quotation', 'customersupport', 'admin'])))) {
                session(['menu' => 'inventory']);
            }
            // $menus[] = 'inventory';
        }

        if ($this->hasPermission($responseData['permissions'], "remindermodule")) {
            session(['reminder' => "yes"]);
            $allmenus[] = 'reminder';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'lead', 'quotation', 'customersupport', 'admin', 'inventory'])))) {
                session(['menu' => 'reminder']);
            }
            if ($this->hasDashboardPermission($responseData['permissions'], 'remindermodule')) {
                $menus[] = 'reminder';
            }
        }

        if ($this->hasPermission($responseData['permissions'], "reportmodule")) { // its invoice report
            session(['invoice' => "yes"]);
            session(['menu' => 'invoice']);
            session(['report' => "yes"]);
            $allmenus[] = 'report';
            // if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'customersupport', 'admin', 'account', 'lead', 'inventory'])))) {
            // session(['menu' => 'invoice']);
            // }
            // $menus[] = 'invoice';
        }

        if ($this->hasPermission($responseData['permissions'], "blogmodule")) {
            session(['blog' => "yes"]);
            $allmenus[] = 'blog';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'lead', 'quotation', 'customersupport', 'admin', 'inventory', 'reminder'])))) {
                session(['menu' => 'blog']);
            }
            // $menus[] = 'blog';
        }

        if ($this->hasPermission($responseData['permissions'], "accountmodule")) {
            session(['account' => "yes"]);
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'lead', 'quotation', 'customersupport', 'admin', 'inventory', 'reminder', 'blog'])))) {
                session(['menu' => 'account']);
            }
            // $menus[] = 'account';
        }

        if ($this->hasPermission($responseData['permissions'], "logisticmodule")) {
            session(['logistic' => "yes"]);
            $allmenus[] = 'logistic';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'lead', 'quotation', 'customersupport', 'admin', 'inventory', 'reminder', 'blog', 'account'])))) {
                session(['menu' => 'logistic']);
            }
            $menus[] = 'logistic';
        }

        if ($this->hasPermission($responseData['permissions'], "developermodule")) {
            session(['developer' => "yes"]);
            $allmenus[] = 'developer';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'lead', 'quotation', 'customersupport', 'admin', 'inventory', 'reminder', 'blog', 'account', 'logistic'])))) {
                session(['menu' => 'developer']);
            }
            if ($this->hasDashboardPermission($responseData['permissions'], 'developermodule')) {
                $menus[] = 'developer';
            }
        }

        if ($this->hasPermission($responseData['permissions'], "hrmodule")) {
            session(['hr' => "yes"]);
            $allmenus[] = 'hr';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'lead', 'quotation', 'customersupport', 'admin', 'inventory', 'reminder', 'developer'])))) {
                session(['menu' => 'hr']);
            }
            // $menus[] = 'hr';
        }
         if ($this->hasPermission($responseData['permissions'], "societymodule")) {
            session(['society' => "yes"]);
            $allmenus[] = 'society';
            if (!(Session::has('menu') && (in_array(Session::get('menu'), ['invoice', 'lead', 'quotation', 'customersupport', 'admin', 'inventory', 'reminder', 'developer', 'hr'])))) {
                session(['menu' => 'society']);
            }
            if ($this->hasDashboardPermission($responseData['permissions'], 'societymodule')) {
                $menus[] = 'society';
            }
        }
        session([
            'allmenu' => $menus,
            'navmanu' => $allmenus // showing navbar base on this > 1
        ]);

        $redirectLocation = route('admin.welcome');

        if (isset($defaultModule) && isset($defaultPage)) {
            session(['menu' => $defaultModule]);
            $redirectLocation = route('admin.' . $defaultPage);
        }

        Session::flash('just_logged_in', true);

        return response()->json([
            'status' => 200,
            'redirectUrl' => $redirectLocation
        ]);
    }


    public function save_user_login_history($request = null, $via = 'direct', $message = null)
    {
        try {
            $user = Auth::guard('admin')->user();

            // Get the current IP address
            $ip = request()->header('X-Forwarded-For') ?? request()->server('REMOTE_ADDR');

            // Get the country based on IP using ip-api
            $client = new Client();
            $response = $client->get("http://ip-api.com/json/{$ip}");

            // Decode the response JSON
            $data = json_decode($response->getBody(), true);

            // If the status is 'fail' or any other issue, set 'Unknown'
            $country = $data['status'] === 'fail' ? 'Unknown' : $data['country'];

            // Get device information (Mobile/Desktop/Tablet/Etc...)
            $agent = new Agent();
            $device = $agent->isDesktop() ? 'Desktop' : ($agent->isMobile() ? 'Mobile' : 'Tablet');

            // Get the browser name (e.g., Chrome, Firefox)
            $browser = $agent->browser();

            if ($user) {
                // Create user login entry
                user_activity::create([
                    'user_id' => $user->id,
                    'username' => $user->email,  // Add username if needed
                    'ip' => $ip,  // Capture IP address
                    'country' => $country,
                    'device' => $device,
                    'browser' => $browser,
                    'status' => 'success',  // Mark the login status as success
                    'via' => $via,
                    'company_id' => $user->company_id,
                ]);
                //user login that user_login field update to 1
                User::where('id', $user->id)
                    ->update(['user_login' => 1]);
            } else {
                $user = User::where('email', $request->email)->where('is_deleted', 0)->first();

                if ($user) {
                    // Create user login entry
                    user_activity::create([
                        'user_id' => $user->id,
                        'username' => $user->email,  // Add username if needed
                        'ip' => $ip,  // Capture IP address
                        'country' => $country,
                        'device' => $device,
                        'browser' => $browser,
                        'status' => 'fail',  // Mark the login status as success
                        'via' => $via,
                        'company_id' => $user->company_id,
                        'message' => $message
                    ]);
                } else {
                    // Create user login entry
                    user_activity::create([
                        'username' => $request->email,  // Add username if needed
                        'ip' => $ip,  // Capture IP address
                        'country' => $country,
                        'device' => $device,
                        'browser' => $browser,
                        'status' => 'fail',  // Mark the login status as success
                        'via' => $via,
                        'message' => $message
                    ]);
                }
            }

            if ($user) {

                // Delete all user activity records older than 90 days
                user_activity::where('user_id', $user->id)
                    ->where('created_at', '<', now()->subDays(config('app.recent_activity_retention_days.login_activity') ?? 90))
                    ->delete();
            }
        } catch (\Exception $e) {
            Log::info($e->getMessage());
        }
    }

    /**
     * Summary of forgot
     * forgot page view
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function forgot()
    {
        return view('admin.forgot');
    }

    /**
     * Summary of forgot_password
     * verify  and return reset password link on email
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function forgot_password(Request $request)
    {
        // Get the reCAPTCHA response token
        $recaptchaResponse = $request->input('g-recaptcha-response');

        if (app()->environment('testing')) {
            $user = User::where('email', '=', $request->email)->first();

            if (!empty($user)) {
                $user->pass_token = str::random(40);
                $user->save();

                Mail::to($user->email)->send(new ForgotPasswordMail($user));

                return response()->json([
                    'status' => 200,
                    'message' => 'Password reset link sent. Please check your email inbox.'
                ]);
            } else {
                return response()->json([
                    'status' => 404,
                    'message' => 'sorry ! you are not registered '
                ]);
            }
        }

        // $request->validate([
        //     'g-recaptcha-response' => 'required|captcha',
        // ]);

        // $secretKey = env('RECAPTCHA_SECRET_KEY'); // Get the secret key from .env file

        // // Send a request to Google's reCAPTCHA API to verify the token
        // $client = new Client();
        // $response = $client->post('https://www.google.com/recaptcha/api/siteverify', [
        //     'form_params' => [
        //         'secret' => $secretKey,
        //         'response' => $recaptchaResponse,
        //     ],
        // ]);

        // $data = json_decode($response->getBody()->getContents());

        // if ($data->success && $data->score >= 0.7) {

        $user = User::where('email', '=', $request->email)->first();

        if (!empty($user)) {
            $user->pass_token = str::random(40);
            $user->save();

            Mail::to($user->email)->send(new ForgotPasswordMail($user));

            return response()->json([
                'status' => 200,
                'message' => 'Password reset link sent. Please check your email inbox.'
            ]);
        } else {
            return response()->json([
                'status' => 404,
                'message' => 'sorry ! you are not registered '
            ]);
        }


        // // If verification fails, send an error response
        // return response()->json([
        //     'status' => 500,
        //     'message' => 'reCAPTCHA verification failed. Please try again.',
        // ]);
    }

    /**
     * Summary of reset_password
     * reset password page view
     * @param mixed $token
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function reset_password($token)
    {

        $user = User::where('pass_token', '=', $token)->first();

        if (!empty($user)) {
            return view('admin.resetpassword', ['token' => $token]);
        } else {
            abort(404);
        }
    }

    /**
     * reset password
     */

    public function post_reset_password($token, Request $request)
    {

        $user = User::where('pass_token', '=', $token)->first();

        if (!empty($user)) {

            if ($request->password == $request->cpassword) {

                $user->password = Hash::make($request->password);
                $user->pass_token = Str::random(40);
                $user->save();

                return redirect()->route('admin.login')->with('success', 'Password Successfully Reset');
            } else {
                return redirect()->back()->with('error', 'Password and Confirm Password does not match');
            }
        } else {
            abort(404);
        }
    }

    /**
     * Summary of set_password
     * set new password view page
     * @param mixed $token
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function set_password($token)
    {

        $user = User::where('pass_token', '=', $token)->first();

        if (!empty($user)) {
            return view('admin.setpassword', ['token' => $token]);
        } else {
            abort(404);
        }
    }

    /**
     * Summary of post_set_password
     * set new password 
     * @param mixed $token
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function post_set_password($token, Request $request)
    {
        $user = User::where('pass_token', '=', $token)->first();

        if (!empty($user)) {

            if ($request->password == $request->cpassword) {

                $user->password = Hash::make($request->password);
                $user->pass_token = Str::random(40);
                $user->save();


                session()->flash('email', $user->email);

                return redirect()->route('admin.login')->with('success', 'Password Successfully Established');
            } else {
                return redirect()->back()->with('error', 'Password and Confirm Password does not match');
            }
        } else {
            abort(404);
        }
    }

    /**
     * Summary of setmenusession
     * store menu in session base on user permission
     * @param \Illuminate\Http\Request $request
     * @return mixed|\Illuminate\Http\JsonResponse
     */
    public function setmenusession(Request $request)
    {

        $value = $request->input('value');
        // Set the session value
        $request->session()->forget('menu');
        $request->session()->put('menu', $value);
        $request->session()->save();
        return response()->json(['status' => $value]);
    }

    public function apiAuthenticate(Request $request, $userid = null)
    {
        $isSuperAdminImpersonation = $userid;
        $user = null;
        $admin = null;

        if ($isSuperAdminImpersonation) {
            if (app()->environment('testing') === false) {
                // Validate current admin is super admin (id = 1)
                if (!Auth::guard('admin')->check() || Auth::guard('admin')->user()->id != 1) {
                    return response()->json([
                        'status' => 403,
                        'message' => 'You are unauthorized to impersonate users.'
                    ], 403);
                }
            }

            $user = User::find($userid);

            if (!$user) {
                return response()->json([
                    'status' => 404,
                    'message' => 'User not found'
                ], 404);
            }

            $superAdmin  = Auth::guard('admin')->user();
            $superAdmin = User::find($superAdmin->id);
            $superAdmin->api_token = null;
            $superAdmin->super_api_token = null;
            $superAdmin->user_login = 0;
            $superAdmin->save();
            Auth::guard('admin')->logout();
            $request->session()->flush();

            if (session_status() !== PHP_SESSION_ACTIVE)
                session_start();
            session_destroy();
            Auth::guard('admin')->loginUsingId($user->id);
            $admin = $user;
        } else {
            // Validate email/password
            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
                'password' => 'required'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => 422,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = User::where('email', $request->email)->first();

            if (!$user) {
                $this->save_user_login_history($request, 'direct', 'Email not registered.');
                return response()->json([
                    'status' => 404,
                    'message' => 'Email not registered'
                ], 404);
            }

            if (!Auth::guard('admin')->attempt([
                'email' => $request->email,
                'password' => $request->password,
                'is_deleted' => 0
            ])) {
                $this->save_user_login_history($request, 'direct', 'Invalid credentials.');
                return response()->json([
                    'status' => 401,
                    'message' => 'Invalid credentials'
                ], 401);
            }

            $admin = Auth::guard('admin')->user();
        }   

        return $this->completeAdminAuthentication($request, $admin, $isSuperAdminImpersonation);
    }

    /**
     * Shared post-login flow: validate role/status, issue api token, fetch
     * permissions and record login history. Used by password and Google logins.
     */
    private function completeAdminAuthentication(Request $request, $admin, $isSuperAdminImpersonation, $via = 'direct')
    {
        // Validate role and active status
        if (!in_array($admin->role, [1, 2, 3]) || $admin->is_active != 1) {
            $request->session()->flush();
            Auth::guard('admin')->logout();
            return response()->json([
                'status' => 403,
                'message' => $admin->is_active == 0 ? 'Unauthorized access to admin panel' : 'Your subscription is inactive. Please contact support.'
            ], 403);
        }

        // Website login allowed only when web_login = 1 (app-only users are blocked)
        if (!$isSuperAdminImpersonation && $admin->web_login != 1) {
            $request->session()->flush();
            Auth::guard('admin')->logout();
            $this->save_user_login_history($request, $via, 'Website login not allowed.');
            return response()->json([
                'status' => 403,
                'message' => 'Website login is not allowed for this account. Please use the mobile app.'
            ], 403);
        }

        // Generate API token
        do {
            $api_token = Str::random(60);
        } while (User::where('api_token', $api_token)->exists());

        $admin->update([
            $isSuperAdminImpersonation ? 'super_api_token' : 'api_token' => $api_token
        ]);

        // Switch DB
        $company = company::find($admin->company_id);
        config(['database.connections.dynamic_connection.database' => $company->dbname]);
        DB::purge('dynamic_connection');
        DB::reconnect('dynamic_connection');

        // Get permissions

        // dynamic connection 
        $rpData = DB::connection('dynamic_connection')
            ->table('user_permissions')
            ->select('rp')
            ->where('user_id', $admin->id)
            ->first();

        $permissions = $rpData ? json_decode($rpData->rp, true) : [];

        if (empty($permissions)) {
            $admin->update([
                $isSuperAdminImpersonation ? 'super_api_token' : 'api_token' => null
            ]);
            Auth::guard('admin')->logout();
            $this->save_user_login_history($request, $isSuperAdminImpersonation ? 'superadmin' : $via, 'No permissions assigned.');

            return response()->json([
                'status' => 403,
                'message' => 'No permissions assigned to this user'
            ], 403);
        }

        $company_details = company_detail::find($company->company_details_id);

        $this->save_user_login_history($request, $isSuperAdminImpersonation ? 'superadmin' : $via, 'Login successful');

        return response()->json([
            'status' => 200,
            'message' => 'Authenticated successfully',
            'data' => [
                'user' => [
                    'id' => $admin->id,
                    'name' => $admin->firstname . ' ' . $admin->lastname,
                    'email' => $admin->email,
                    'role' => $admin->role,
                    'company_id' => $admin->company_id,
                    'country_id' => $admin->country_id,
                    'state_id' => $admin->state_id,
                    'city_id' => $admin->city_id,
                    'family_person_id' => $admin->family_person_id,
                ],
                'company_details' => [
                    'gst_no' => $company_details->gst_no,
                    'country_id' => $company_details->country_id,
                    'state_id' => $company_details->state_id,
                    'city_id' => $company_details->city_id
                ],
                'api_token' => $api_token,
                'permissions' => $permissions,
                'default_module' => $admin->default_module ?? null,
                'default_page' => $admin->default_page ?? null,
                'app_version' => $company->app_version,
                'loggedby' => $isSuperAdminImpersonation ? 'admin' : 'user'
            ]
        ]);
    }

    /**
     * Handle Google login for the admin panel.
     * Verifies the Google id_token the same way as the /api/auth/google API,
     * then establishes the web session exactly like the password login.
     */
    public function googleAuthenticate(Request $request)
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
            Log::error('Google id_token verification error: ' . $e->getMessage());
            $payload = null;
        }

        // Validate payload claims
        $validIssuers = ['accounts.google.com', 'https://accounts.google.com'];
        if (
            !$payload
            || empty($payload['aud']) || $payload['aud'] !== config('services.google.client_id')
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

        // Find user by verified email (case-insensitive). Never trust the email sent by the client.
        $email = strtolower(trim($payload['email']));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (!$user) {
            return response()->json([
                'status' => 404,
                'message' => 'This Gmail is not registered with the Mandal. Please contact your admin.'
            ], 404);
        }

        // Check if user is deleted
        if ($user->is_deleted == 1) {
            return response()->json([
                'status' => 403,
                'message' => 'Account has been deleted'
            ], 403);
        }

        // Log the user in on the admin guard (same session mechanism as password login)
        Auth::guard('admin')->loginUsingId($user->id);
        $admin = Auth::guard('admin')->user();

        $authResponse = $this->completeAdminAuthentication($request, $admin, false, 'google');

        return $this->establishWebSession($authResponse);
    }
}
