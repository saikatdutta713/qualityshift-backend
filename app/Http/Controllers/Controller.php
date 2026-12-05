<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;

    protected function authorizePermission(string $permission): void
    {
        if (! \Illuminate\Support\Facades\Auth::user()?->can($permission)) {
            abort(403, "You do not have permission [{$permission}].");
        }
    }
}

