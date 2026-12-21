<?php

namespace App\Http\Controllers\AccountDeletion;

use App\Exceptions\ApiMessageException;
use App\Exceptions\Auth\OtpThrottledException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccountDeletion\RequestPublicDeletionOtpRequest;
use App\Http\Requests\AccountDeletion\SubmitPublicDeletionRequest;
use App\Models\SupportContact;
use App\Services\Customer\AccountDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class PublicAccountDeletionController extends Controller
{
    /**
     * @var list<string>
     */
    private const OTP_SESSION_KEYS = ['otp_sent', 'challenge_id', 'phone', 'debug_otp'];

    public function show(): Response
    {
        return Inertia::render('Auth/AccountDeletion', [
            'supportPhones' => SupportContact::query()->pluck('phone')->filter()->values(),
            'status' => null,
            'statusMissing' => false,
            'otpSent' => (bool) session('otp_sent'),
            'challengeId' => session('challenge_id'),
            'phone' => session('phone'),
            'notice' => session('deletion_notice'),
            'debugOtp' => session('debug_otp'),
        ]);
    }

    public function requestOtp(RequestPublicDeletionOtpRequest $request, AccountDeletionService $service): RedirectResponse
    {
        $phone = $request->string('phone')->toString();

        try {
            $challenge = $service->requestWebOtp($phone, (string) $request->ip());
        } catch (OtpThrottledException|TooManyRequestsHttpException) {
            return back()->withErrors(['phone' => 'account_deletion.too_many_requests']);
        } catch (ApiMessageException) {
            return back()->withErrors(['phone' => 'account_deletion.otp_send_failed']);
        }

        $request->session()->put([
            'otp_sent' => true,
            'challenge_id' => $challenge['challenge_id'],
            'phone' => $phone,
            'debug_otp' => $challenge['debug_otp'],
        ]);

        return back();
    }

    public function submit(SubmitPublicDeletionRequest $request, AccountDeletionService $service): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $result = $service->requestWebDeletion(
                $validated['phone'],
                $validated['challenge_id'],
                $validated['code'],
            );
        } catch (OtpThrottledException|TooManyRequestsHttpException) {
            return back()->withErrors(['code' => 'account_deletion.too_many_requests']);
        } catch (ApiMessageException) {
            return back()->withErrors(['code' => 'account_deletion.otp_invalid']);
        }

        $this->forgetOtpSession($request);

        if ($result === null) {
            return back()->with('deletion_notice', 'generic');
        }

        return redirect()
            ->route('account-deletion.status', $result['deletion_reference'])
            ->with('deletion_notice', 'submitted');
    }

    public function status(string $reference, AccountDeletionService $service): Response
    {
        $status = $service->statusForReference($reference);

        return Inertia::render('Auth/AccountDeletion', [
            'supportPhones' => SupportContact::query()->pluck('phone')->filter()->values(),
            'status' => $status,
            'statusMissing' => $status === null,
            'otpSent' => false,
            'challengeId' => null,
            'phone' => null,
            'notice' => session('deletion_notice'),
            'debugOtp' => null,
        ]);
    }

    private function forgetOtpSession(Request $request): void
    {
        $request->session()->forget(self::OTP_SESSION_KEYS);
    }
}
