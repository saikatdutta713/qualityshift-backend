<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => 'Your account has been deactivated. Please contact an administrator.',
                'status' => 403,
            ], 403);
        }

        if ($user && $user->isAccessExpired()) {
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

        if ($user && ($user->hasRole('Client') || $user->hasRole('Auditor')) && ! $user->hasRole('Owner') && $user->clientOrganization) {
            $mode = $user->clientOrganization->workspaceAccessMode();
            if ($mode === 'locked') {
                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                return response()->json([
                    'message' => 'This client workspace is currently locked. Please contact QualityShift.',
                    'status' => 403,
                ], 403);
            }
        }

        return $next($request);
    }
}
