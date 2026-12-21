<?php

namespace App\Http\Controllers\Api\Customer;

use App\Enums\MessageCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\DeleteAccountRequest;
use App\Models\User;
use App\Services\Customer\AccountDeletionService;
use App\Support\ApiMessage;
use App\Support\CustomerPassword;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountDeletionController extends Controller
{
    public function requestOtp(Request $request, AccountDeletionService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($request->filled('password')) {
            $request->validate([
                'password' => ['required', 'string', 'regex:/^\d{6}$/'],
            ]);
            CustomerPassword::verify($user, (string) $request->input('password'));
        }
        $challenge = $service->requestOtp($user, (string) $request->ip());

        $payload = [
            'challenge_id' => $challenge['challenge_id'],
            'resend_after' => $challenge['resend_after'],
        ];
        if ($challenge['debug_otp'] !== null) {
            $payload['debug_otp'] = $challenge['debug_otp'];
        }

        return response()->json($payload, 202);
    }

    public function destroy(DeleteAccountRequest $request, AccountDeletionService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $service->requestAuthenticatedDeletion(
            $user,
            $request->validated('password'),
            $request->validated('challenge_id'),
            $request->validated('code'),
        );

        return response()->json(ApiMessage::attach(MessageCode::UserDeletionRequested, $result));
    }
}
