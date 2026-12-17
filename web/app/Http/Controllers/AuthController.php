<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService
    ) {}

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt(array_merge($credentials, ['is_active' => true]), $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Invalid credentials or inactive account.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Confirm both staff email and phone number match an active account, then issue a 15-minute signed reset link.
     */
    public function verifyForgotPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'phone' => ['required', 'string', 'max:32'],
        ]);

        $email = strtolower(trim($validated['email']));
        $inputPhone = preg_replace('/[\s\-()]+/', '', trim($validated['phone'])) ?? '';

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('is_active', true)
            ->first();

        $storedPhone = $user && $user->phone
            ? (preg_replace('/[\s\-()]+/', '', trim($user->phone)) ?? '')
            : '';

        if (! $user || $storedPhone === '' || strcasecmp($inputPhone, $storedPhone) !== 0) {
            return back()
                ->withErrors(['email' => 'Email address and phone number do not match an active SmartPark account.'])
                ->onlyInput('email', 'phone');
        }

        $plainToken = Str::random(48);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($plainToken), 'created_at' => now()]
        );

        $resetUrl = URL::temporarySignedRoute(
            'password.reset.form',
            now()->addMinutes(15),
            ['user' => $user->id, 'token' => $plainToken]
        );

        $this->auditLogService->log(
            action: 'auth.password_reset_requested',
            actor: $user,
            auditable: $user,
            businessId: $user->business_id,
        );

        return back()
            ->with('reset_link', $resetUrl)
            ->with('verified_name', $user->name);
    }

    public function showResetPassword(Request $request, User $user): View|RedirectResponse
    {
        $token = (string) $request->query('token', '');
        $record = DB::table('password_reset_tokens')->where('email', $user->email)->first();

        if (! $record || ! Hash::check($token, $record->token)) {
            return redirect()->route('password.request')
                ->withErrors(['email' => 'This password reset link is invalid or has already been used.']);
        }

        return view('auth.reset-password', [
            'user' => $user,
            'token' => $token,
        ]);
    }

    public function completeResetPassword(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $record = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        if (! $record || ! Hash::check($validated['token'], $record->token)) {
            return redirect()->route('password.request')
                ->withErrors(['email' => 'This password reset link is invalid or has expired.']);
        }

        $user->update(['password' => $validated['password']]);
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();

        $this->auditLogService->log(
            action: 'auth.password_reset_completed',
            actor: $user,
            auditable: $user,
            businessId: $user->business_id,
        );

        return redirect()->route('login')
            ->with('success', 'Your password has been reset successfully. You can now sign in with your new password.');
    }
}
