<?php

namespace App\Http\Controllers\Api\Customer;

use App\Enums\CustomerPackageStatus;
use App\Enums\MessageCode;
use App\Enums\UserStatus;
use App\Exceptions\ApiMessageException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\DeactivateAccountRequest;
use App\Http\Requests\Api\Customer\RequestDeactivateOtpRequest;
use App\Http\Requests\Api\Customer\UpdateLanguageRequest;
use App\Http\Requests\Api\Customer\UpdateNotificationPreferencesRequest;
use App\Http\Requests\Api\Customer\UpdateProfileRequest;
use App\Http\Resources\Customer\ProfileResource;
use App\Models\CgNetProduct;
use App\Models\CustomerPackage;
use App\Models\User;
use App\Services\Auth\OtpService;
use App\Services\Package\CustomizedCgNetProductList;
use App\Support\ApiMessage;
use App\Support\CustomerPassword;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private CustomizedCgNetProductList $customizedProducts,
        private OtpService $otp,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->loadMissing('wallet');
        $customerPackages = $this->activePackages($user);
        $profilePackages = $this->profilePackagesWithCustomNames($customerPackages);

        return (new ProfileResource([
            'user' => $user,
            'wallet' => $user->wallet,
            'packages' => $profilePackages,
        ]))
            ->response()
            ->header('Cache-Control', 'private, no-store')
            ->header('Pragma', 'no-cache');
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->update(['name' => $request->validated('name')]);

        return $this->show($request);
    }

    public function requestDeactivateOtp(RequestDeactivateOtpRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        CustomerPassword::verify($user, $request->validated('password'));

        $challenge = $this->otp->request($user->phone, (string) $request->ip());
        $payload = [
            'challenge_id' => $challenge['challenge_id'],
            'resend_after' => (int) config('otp.resend_cooldown'),
        ];
        if ($challenge['debug_otp'] !== null) {
            $payload['debug_otp'] = $challenge['debug_otp'];
        }

        return response()->json($payload, 202);
    }

    public function deactivate(DeactivateAccountRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        CustomerPassword::verify($user, $request->validated('password'));
        $this->assertOtpMatchesUser(
            $user,
            $request->validated('challenge_id'),
            $request->validated('code'),
        );

        $user->update(['status' => UserStatus::Deactivated]);

        return response()->json(ApiMessage::attach(MessageCode::UserDeactivated));
    }

    private function assertOtpMatchesUser(User $user, string $challengeId, string $code): void
    {
        $verificationToken = $this->otp->verify($challengeId, $code);
        $this->otp->consumeVerificationToken($verificationToken, function (string $phone) use ($user): void {
            if (! hash_equals($user->phone, $phone)) {
                throw new ApiMessageException(MessageCode::AuthOtpFailed);
            }
        });
    }

    public function updateLanguage(UpdateLanguageRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->update(['lang' => $request->validated('lang')]);

        return response()->json([
            'data' => [
                'lang' => $user->lang,
            ],
        ]);
    }

    public function getNotificationPreferences(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'announcements_enabled' => $user->announcements_enabled,
            'system_enabled' => $user->system_enabled,
            'promotion_enabled' => $user->promotion_enabled,
            'general_enabled' => $user->general_enabled,
        ]);
    }

    public function updateNotificationPreferences(UpdateNotificationPreferencesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->update($request->validated());

        return response()->json([
            'data' => [
                'announcements_notifications' => $user->announcements_enabled,
                'system_notifications' => $user->system_enabled,
                'promotion_notifications' => $user->promotion_enabled,
                'general_notifications' => $user->general_enabled,
            ],
        ]);
    }

    /** @return Collection<int, CustomerPackage> */
    private function activePackages(User $user): Collection
    {
        return $user
            ->customerPackages()
            ->with('package.network', 'package.speed', 'package.term', 'packageOrder')
            ->where('status', CustomerPackageStatus::Active)
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest('starts_at')
            ->get();
    }

    /**
     * @param  Collection<int, CustomerPackage>  $customerPackages
     * @return list<array{package: CustomerPackage, customizedNames: array<string, mixed>|null}>
     */
    private function profilePackagesWithCustomNames(Collection $customerPackages): array
    {
        $productIds = [];
        foreach ($customerPackages as $customerPackage) {
            $productId = $this->profilePackageProductId($customerPackage);
            if ($productId !== null) {
                $productIds[] = $productId;
            }
        }

        $customizations = CgNetProduct::query()
            ->where('type', 'CG_NET')
            ->whereIn('product_id', array_values(array_unique($productIds)))
            ->get()
            ->keyBy('product_id');

        return array_map(function (CustomerPackage $customerPackage) use ($customizations): array {
            $productId = $this->profilePackageProductId($customerPackage);
            $customization = $productId === null ? null : $customizations->get($productId);
            $snapshot = $customerPackage->packageOrder?->snapshot;
            $snapshot = is_array($snapshot) ? $snapshot : [];
            $package = $customerPackage->package;
            $packageName = $snapshot['product_name'] ?? $customization?->product_name;
            $networkNameEn = $customization?->product_line ?? $snapshot['product_line'] ?? $package?->network?->name_en;
            $networkNameZh = $customization?->product_line ?? $snapshot['product_line'] ?? $package?->network?->name_zh;
            $networkNameMy = $customization?->product_line ?? $snapshot['product_line'] ?? $package?->network?->name_my;

            return [
                'package' => $customerPackage,
                'customizedNames' => $productId === null
                    ? null
                    : [
                        'package_name' => [
                            'en' => $customization?->product_name_en ?? $packageName,
                            'zh' => $customization?->product_name_zh ?? $packageName,
                            'my' => $customization?->product_name_my ?? $packageName,
                        ],
                        'network_name' => [
                            'en' => $customization?->product_line_en ?? $networkNameEn,
                            'zh' => $customization?->product_line_zh ?? $networkNameZh,
                            'my' => $customization?->product_line_my ?? $networkNameMy,
                        ],
                    ],
            ];
        }, $customerPackages->all());
    }

    private function profilePackageProductId(CustomerPackage $customerPackage): ?string
    {
        $snapshot = $customerPackage->packageOrder?->snapshot;
        $productId = is_array($snapshot) ? ($snapshot['product_id'] ?? null) : null;
        $productId ??= $customerPackage->packageOrder?->product_id;

        if (is_int($productId)) {
            $productId = (string) $productId;
        }

        return is_string($productId) && trim($productId) !== '' ? $productId : null;
    }

    public function packageIds(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $this->activePackages($user)
                ->map(fn (CustomerPackage $package): array => ['id' => $package->id])
                ->values(),
        ]);
    }

    public function packageCredentials(Request $request, int $customerPackageId): JsonResponse
    {
        $customerPackage = CustomerPackage::query()
            ->with(['packageOrder', 'package.network', 'package.speed', 'package.term'])
            ->whereKey($customerPackageId)
            ->where('user_id', $request->user()->getKey())
            ->firstOrFail();

        $snapshot = $customerPackage->packageOrder?->snapshot ?? [];
        $package = $customerPackage->package;
        $monthCycle = $snapshot['term_cycle'] ?? $snapshot['term_months'] ?? $package?->term?->months;
        $monthCycleUnit = $snapshot['term_cycle_unit'] ?? $snapshot['month_cycle_unit'] ?? '月';
        $packageDetails = [
            'product_id' => $snapshot['product_id'] ?? $customerPackage->packageOrder?->product_id,
            'product_name' => $snapshot['product_name'] ?? null,
            'product_price' => $snapshot['product_price'] ?? $customerPackage->packageOrder?->product_price ?? $package?->price,
            'product_line' => $snapshot['product_line'] ?? $package?->network?->name_en,
            'product_speed' => $snapshot['product_speed'] ?? ($package?->speed?->mbps !== null ? (string) $package->speed->mbps : null),
            'month_cycle' => is_numeric($monthCycle) ? (int) $monthCycle : $monthCycle,
            'month_cycle_unit' => $monthCycleUnit,
            'total_data' => $snapshot['total_data'] ?? null,
        ];
        $customizedPackage = $this->customizedProducts->format(
            [$packageDetails],
            'CG_NET',
            hideInactive: false,
            camelCase: false,
            includeDisplayMetadata: false,
        )[0];

        return response()
            ->json([
                'data' => [
                    'customer_package_id' => $customerPackage->id,
                    'starts_at' => $customerPackage->starts_at?->toISOString(),
                    'expires_at' => $customerPackage->expires_at?->toISOString(),
                    'package' => $customizedPackage,
                    'credentials' => [
                        'account' => $customerPackage->username,
                        'password' => $customerPackage->password,
                    ],
                ],
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Pragma', 'no-cache');
    }
}
