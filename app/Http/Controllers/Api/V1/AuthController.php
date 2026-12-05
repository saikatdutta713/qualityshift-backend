<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Authenticate user via Sanctum SPA session.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $request->authenticate();
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        /** @var User $user */
        $user = $request->user()->load(['roles', 'permissions', 'clientOrganization', 'assignedClients']);

        if ($user->isAccessExpired()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => 'Your temporary auditor access has expired. Please contact QualityShift.',
                'status' => 403,
            ], 403);
        }

        AuditLogService::log('login', $user, [
            'email' => $user->email,
        ], $user->id, $request);

        return response()->json([
            'message' => 'Authenticated successfully.',
            'data' => new UserResource($user),
            'status' => 200,
        ], 200);
    }

    /**
     * Invalidate user session and log out.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            AuditLogService::log('logout', $user, [], $user->id, $request);
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'message' => 'Logged out successfully.',
            'status' => 200,
        ], 200);
    }

    /**
     * Get current authenticated user with effective roles and permissions.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load(['roles', 'permissions', 'clientOrganization', 'assignedClients']);

        if ($user->isAccessExpired()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => 'Your temporary auditor access has expired. Please contact QualityShift.',
                'status' => 403,
            ], 403);
        }

        return response()->json([
            'data' => new UserResource($user),
            'status' => 200,
        ], 200);
    }

    /**
     * Get current user's effective permissions.
     */
    public function permissions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $permissions = $user->getAllPermissions()->pluck('name')->values()->all();

        return response()->json([
            'data' => $permissions,
            'status' => 200,
        ], 200);
    }

    /**
     * Update authenticated user profile.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,'.$user->id],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        AuditLogService::log('user.update', $user, [
            'updated_fields' => array_keys($validated),
        ], $user->id, $request);

        return response()->json([
            'message' => 'Profile updated successfully.',
            'data' => new UserResource($user->fresh(['roles', 'permissions', 'clientOrganization'])),
            'status' => 200,
        ], 200);
    }

    /**
     * Update user notification preferences.
     */
    public function updateNotificationPreferences(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'email_notifications' => ['nullable', 'boolean'],
            'security_alerts' => ['nullable', 'boolean'],
            'document_updates' => ['nullable', 'boolean'],
        ]);

        $current = $user->notification_preferences ?? [
            'email_notifications' => true,
            'security_alerts' => true,
            'document_updates' => false,
        ];
        $merged = array_merge($current, array_filter($validated, fn ($val) => !is_null($val)));

        $user->update([
            'notification_preferences' => $merged,
        ]);

        return response()->json([
            'message' => 'Notification preferences updated successfully.',
            'data' => $merged,
            'status' => 200,
        ], 200);
    }

    /**
     * Update user password.
     */
    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->update([
            'password' => Hash::make($request->validated('password')),
        ]);

        AuditLogService::log('password_update', $user, [], $user->id, $request);

        return response()->json([
            'message' => 'Password updated successfully.',
            'status' => 200,
        ], 200);
    }

    /**
     * Request a password reset link.
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $request->ensureIsNotRateLimited();

        Password::sendResetLink($request->only('email'));

        // Always return generic success to prevent email enumeration
        return response()->json([
            'message' => 'If the provided email is registered, a password reset link has been dispatched.',
            'status' => 200,
        ], 200);
    }

    /**
     * Reset password using token.
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));

                AuditLogService::log('password_reset', $user, [], $user->id);
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [trans($status)],
            ]);
        }

        return response()->json([
            'message' => trans($status),
            'status' => 200,
        ], 200);
    }
}
