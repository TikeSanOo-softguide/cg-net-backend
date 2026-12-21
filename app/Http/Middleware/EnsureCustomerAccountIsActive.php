<?php

namespace App\Http\Middleware;

use App\Enums\MessageCode;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\ApiMessage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCustomerAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ($user->trashed() || $user->status !== UserStatus::Active)) {
            $code = match ($user->status) {
                UserStatus::Deleted => MessageCode::UserDeleted,
                UserStatus::Suspended => MessageCode::UserSuspended,
                default => MessageCode::UserDeactivated,
            };

            return response()->json(ApiMessage::attach($code), 403);
        }

        return $next($request);
    }
}
