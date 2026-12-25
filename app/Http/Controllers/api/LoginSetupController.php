<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Mail\LoginOtpMail;
use App\Models\company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * First-login setup (imported family heads) and code-based password reset.
 *
 * Codes live in the master `login_otps` table: 6 digits, valid 10 minutes,
 * max 5 wrong tries. purpose = 'setup' | 'reset'.
 */
class LoginSetupController extends Controller
{
    private const OTP_MINUTES = 10;
    private const OTP_MAX_TRIES = 5;

    /* ------------------------------------------------------------------ */
    /* First-login setup (requires token; user must_setup_login = 1)       */
    /* ------------------------------------------------------------------ */

    /** POST /api/setup/send-email-code  { email } */
    public function sendEmailCode(Request $request)
    {
        $validator = Validator::make($request->all(), ['email' => 'required|email']);
        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()], 200);
        }

        $user = $this->setupUser($request);
        if (!$user) {
            return $this->denied('Setup is not required for this account.');
        }

        $email = strtolower(trim($request->email));

        $emailUsed = User::where('email', $email)->where('is_deleted', 0)->where('id', '!=', $user->id)->exists();
        if ($emailUsed) {
            return response()->json(['status' => 422, 'message' => 'This email is already in use.'], 200);
        }
        $this->withTenant($user->company_id);
        if (DB::connection('dynamic_connection')->table('family_person')->where('email', $email)->exists()) {
            return response()->json(['status' => 422, 'message' => 'This email is already in use.'], 200);
        }

        $this->issueOtp($user->id, $email, 'setup');

        return response()->json(['status' => 200, 'message' => 'Verification code sent to your email.']);
    }

    /** POST /api/setup/verify-email-code  { email, code } */
    public function verifyEmailCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code'  => 'required|digits:6',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()], 200);
        }

        $user = $this->setupUser($request);
        if (!$user) {
            return $this->denied('Setup is not required for this account.');
        }

        $result = $this->checkOtp($user->id, strtolower(trim($request->email)), $request->code, 'setup');
        if ($result !== true) {
            return response()->json(['status' => 422, 'message' => $result], 200);
        }

        return response()->json(['status' => 200, 'message' => 'Code verified.']);
    }

    /**
     * POST /api/setup/complete
     * { email, code, password, state_id, city_id, dob, gender, shakh_id }
     * dob / gender / shakh_id are saved only when the person has none.
     */
    public function completeSetup(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email'    => 'required|email',
            'code'     => 'required|digits:6',
            'password' => 'required|string|min:6',
            'state_id' => 'nullable|integer',
            'city_id'  => 'nullable|integer',
            'dob'      => 'nullable|date',
            'gender'   => 'nullable|string|max:20',
            'shakh_id' => 'nullable|integer',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()], 200);
        }

        $user = $this->setupUser($request);
        if (!$user) {
            return $this->denied('Setup is not required for this account.');
        }

        $email = strtolower(trim($request->email));

        $result = $this->checkOtp($user->id, $email, $request->code, 'setup', true);
        if ($result !== true) {
            return response()->json(['status' => 422, 'message' => $result], 200);
        }

        // still available?
        $emailUsed = User::where('email', $email)->where('is_deleted', 0)->where('id', '!=', $user->id)->exists();
        if ($emailUsed) {
            return response()->json(['status' => 422, 'message' => 'This email is already in use.'], 200);
        }

        $company = $this->withTenant($user->company_id);
        $tenant = DB::connection('dynamic_connection');
        if ($tenant->table('family_person')->where('email', $email)->exists()) {
            return response()->json(['status' => 422, 'message' => 'This email is already in use.'], 200);
        }

        // person: email + fill-once fields
        $person = $user->family_person_id
            ? $tenant->table('family_person')->where('id', $user->family_person_id)->first()
            : null;

        if ($person) {
            $personUpdate = ['email' => $email, 'updated_by' => $user->id];
            if ($request->filled('dob') && empty($person->dob)) {
                $personUpdate['dob'] = $request->dob;
            }
            if ($request->filled('gender') && empty($person->gender)) {
                $personUpdate['gender'] = $request->gender;
            }
            if ($request->filled('shakh_id') && empty($person->shakh_id)) {
                $personUpdate['shakh_id'] = $request->shakh_id;
            }
            $tenant->table('family_person')->where('id', $person->id)->update($personUpdate);
        }

        // user: new login + reset every session (log out everywhere)
        $user->update([
            'email'             => $email,
            'password'          => Hash::make($request->password),
            'state_id'          => $request->state_id ?: $user->state_id,
            'city_id'           => $request->city_id ?: $user->city_id,
            'must_setup_login'  => 0,
            'api_token'         => null,
            'super_api_token'   => null,
            'user_login'        => 0,
        ]);

        $this->consumeOtps($user->id, 'setup');

        return response()->json([
            'status' => 200,
            'message' => 'Setup finished. Please log in again with your new email.',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Forgot password with a code (no token needed)                       */
    /* ------------------------------------------------------------------ */

    /** POST /api/auth/forgot-password-code  { email } */
    public function forgotPasswordCode(Request $request)
    {
        $validator = Validator::make($request->all(), ['email' => 'required|email']);
        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()], 200);
        }

        $user = User::where('email', strtolower(trim($request->email)))->first();
        if (!$user) {
            return response()->json(['status' => 404, 'message' => 'Email not registered'], 200);
        }
        if ($user->is_deleted) {
            return response()->json(['status' => 403, 'message' => 'Account has been deleted'], 200);
        }
        if ($user->is_review) {
            return response()->json(['status' => 403, 'message' => "This is a shared test account for app review and its password can't be changed."], 200);
        }
        if ($user->must_setup_login || $user->must_change_password) {
            return response()->json(['status' => 403, 'message' => 'Please finish the first-login setup first.'], 200);
        }

        $this->issueOtp($user->id, strtolower(trim($request->email)), 'reset');

        return response()->json(['status' => 200, 'message' => 'Verification code sent to your email.']);
    }

    /** POST /api/auth/verify-reset-code  { email, code } */
    public function verifyResetCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code'  => 'required|digits:6',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()], 200);
        }

        $user = User::where('email', strtolower(trim($request->email)))->first();
        if (!$user) {
            return response()->json(['status' => 404, 'message' => 'Email not registered'], 200);
        }

        $result = $this->checkOtp($user->id, strtolower(trim($request->email)), $request->code, 'reset');
        if ($result !== true) {
            return response()->json(['status' => 422, 'message' => $result], 200);
        }

        return response()->json(['status' => 200, 'message' => 'Code verified.']);
    }

    /** POST /api/auth/reset-password-code  { email, code, password } */
    public function resetPasswordCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email'    => 'required|email',
            'code'     => 'required|digits:6',
            'password' => 'required|string|min:6',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()], 200);
        }

        $user = User::where('email', strtolower(trim($request->email)))->first();
        if (!$user) {
            return response()->json(['status' => 404, 'message' => 'Email not registered'], 200);
        }

        $result = $this->checkOtp($user->id, strtolower(trim($request->email)), $request->code, 'reset', true);
        if ($result !== true) {
            return response()->json(['status' => 422, 'message' => $result], 200);
        }

        $user->update([
            'password'          => Hash::make($request->password),
            'must_change_password' => 0,
            'api_token'         => null,
            'super_api_token'   => null,
            'user_login'        => 0,
        ]);

        $this->consumeOtps($user->id, 'reset');

        return response()->json([
            'status' => 200,
            'message' => 'Password changed. Please log in again.',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* helpers                                                             */
    /* ------------------------------------------------------------------ */

    /** The logged-in user (token) when setup is actually required. */
    private function setupUser(Request $request): ?User
    {
        $user = User::where('id', $request->user_id)
            ->where('company_id', $request->company_id)
            ->where('is_deleted', 0)
            ->first();

        return ($user && $user->must_setup_login) ? $user : null;
    }

    private function denied(string $message)
    {
        return response()->json(['status' => 403, 'message' => $message], 200);
    }

    private function withTenant($companyId)
    {
        $company = company::find($companyId);
        if ($company) {
            config(['database.connections.dynamic_connection.database' => $company->dbname]);
            DB::purge('dynamic_connection');
            DB::reconnect('dynamic_connection');
        }
        return $company;
    }

    /** Create a fresh code row and mail it. Old pending rows are dropped. */
    private function issueOtp($userId, string $email, string $purpose): void
    {
        DB::table('login_otps')->where('user_id', $userId)->where('purpose', $purpose)->delete();

        $code = (string) random_int(100000, 999999);
        DB::table('login_otps')->insert([
            'user_id'    => $userId,
            'email'      => $email,
            'code'       => $code,
            'purpose'    => $purpose,
            'verified'   => 0,
            'tries'      => 0,
            'expires_at' => now()->addMinutes(self::OTP_MINUTES),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            Mail::to($email)->send(new LoginOtpMail($code,
                $purpose === 'setup' ? 'first-login setup' : 'password reset'));
        } catch (\Throwable $e) {
            \Log::warning('LoginOtpMail failed: ' . $e->getMessage());
        }
    }

    /**
     * Validate a code. Returns true, or the error message.
     * $requireVerified: the row must already have passed verify (used by
     * complete/reset so a verified code can't be swapped after the check).
     */
    private function checkOtp($userId, string $email, string $code, string $purpose, bool $requireVerified = false)
    {
        $otp = DB::table('login_otps')
            ->where('user_id', $userId)
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->latest('id')
            ->first();

        if (!$otp) {
            return 'Please request a new code first.';
        }
        if (now()->greaterThan($otp->expires_at)) {
            return 'The code has expired. Please request a new one.';
        }
        if ($otp->tries >= self::OTP_MAX_TRIES) {
            return 'Too many wrong tries. Please request a new code.';
        }

        if ($requireVerified) {
            // verify step already checked the code — just require verified flag
            if (!$otp->verified || $otp->code !== $code) {
                return 'Please verify the code first.';
            }
            return true;
        }

        if ($otp->code !== $code) {
            DB::table('login_otps')->where('id', $otp->id)->increment('tries');
            $left = self::OTP_MAX_TRIES - ($otp->tries + 1);
            return 'Wrong code.' . ($left > 0 ? " {$left} tries left." : ' No tries left, request a new code.');
        }

        DB::table('login_otps')->where('id', $otp->id)->update(['verified' => 1]);
        return true;
    }

    private function consumeOtps($userId, string $purpose): void
    {
        DB::table('login_otps')->where('user_id', $userId)->where('purpose', $purpose)->delete();
    }
}
