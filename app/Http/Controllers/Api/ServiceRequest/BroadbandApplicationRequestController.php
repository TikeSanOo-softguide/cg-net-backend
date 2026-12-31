<?php

namespace App\Http\Controllers\Api\ServiceRequest;

use App\Enums\MessageCode;
use App\Enums\RequestStatus;
use App\Enums\UserLogEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceRequest\CreateBroadbandApplicationRequest;
use App\Http\Requests\ServiceRequest\UpdateBroadbandApplicationRequest;
use App\Http\Resources\BroadbandApplication\BroadbandApplicationResource;
use App\Events\ServiceRequestSubmitted;
use App\Models\InstallationApplication;
use App\Services\Package\CgNetProductCatalog;
use App\Services\Package\CustomizedCgNetProductList;
use App\Services\Telegram\TelegramService;
use App\Support\ApiMessage;
use App\Support\GeneratesTicketNumber;
use App\Support\StoresPublicImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class BroadbandApplicationRequestController extends Controller
{
    public function __construct(
        private TelegramService $telegram,
        private CgNetProductCatalog $catalog,
        private CustomizedCgNetProductList $customizedProducts,
    ) {}

    public function products(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_type' => ['required', 'string', 'in:FTTH,CG'],
        ]);

        try {
            $products = $this->catalog->productsForServiceType($validated['service_type']);
        } catch (RuntimeException $exception) {
            Log::warning('CG-Net installation catalog unavailable.', [
                'service_type' => $validated['service_type'],
                'error' => $exception->getMessage(),
            ]);

            return response()->json(ApiMessage::attach(MessageCode::PkgCatalogUnavailable), 503);
        }

        $customizedProducts = $this->customizedProducts->format($products, $validated['service_type']);

        return response()->json([
            'data' => $customizedProducts,
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $applications = InstallationApplication::query()->where('user_id', $request->user()->id)->latest()->get();

        $applications->each(fn (InstallationApplication $application): InstallationApplication => $this->customizeStoredPackageDetail(
            $application,
        ));

        return BroadbandApplicationResource::collection($applications);
    }

    public function show(
        Request $request,
        InstallationApplication $installationApplication,
    ): BroadbandApplicationResource {
        $this->ensureOwner($request, $installationApplication);

        $this->customizeStoredPackageDetail($installationApplication);

        return new BroadbandApplicationResource($installationApplication);
    }

    public function store(CreateBroadbandApplicationRequest $request): BroadbandApplicationResource
    {
        $application = DB::transaction(function () use ($request) {
            $validated = $request->validated();
            unset($validated['image']);
            if ($request->hasFile('image')) {
                $validated['image_url'] = StoresPublicImage::store(
                    $request->file('image'),
                    'service-request/installations',
                );
            }
            $validated['service_type'] = $this->storedServiceType($validated['service_type']);

            $application = InstallationApplication::query()->create([
                ...$validated,
                'ticket_number' => GeneratesTicketNumber::next(
                    InstallationApplication::class,
                    'ticket_number',
                    'INT' . now()->format('md'),
                ),
                'user_id' => $request->user()->id,
                'status' => RequestStatus::UnderReview->value,
            ]);

            $this->logActivity($request, UserLogEvent::CreateBroadbandApplication, [
                'broadband_application_id' => $application->id,
                'status' => $application->status->value,
            ]);

            return $application;
        });
        ServiceRequestSubmitted::dispatch('installation_application', $application->id);

        $this->sendTelegramStatusNotification($application, '📡 NEW BROADBAND INSTALLATION');
        $this->customizeStoredPackageDetail($application);

        return (new BroadbandApplicationResource($application))->additional(
            ApiMessage::attach(MessageCode::ReqSubmitted),
        );
    }

    public function update(
        UpdateBroadbandApplicationRequest $request,
        InstallationApplication $installationApplication,
    ): BroadbandApplicationResource {
        $this->ensureOwner($request, $installationApplication);

        $application = DB::transaction(function () use ($request, $installationApplication) {
            $validated = $request->validated();
            unset($validated['image']);
            if ($request->hasFile('image')) {
                $validated['image_url'] = StoresPublicImage::store(
                    $request->file('image'),
                    'service-request/installations',
                    $installationApplication->image_url,
                );
            }
            $validated['service_type'] = $this->storedServiceType($validated['service_type']);
            $installationApplication->update($validated);

            $this->logActivity($request, UserLogEvent::UpdateBroadbandApplication, [
                'broadband_application_id' => $installationApplication->id,
            ]);

            return $installationApplication->refresh();
        });

        $this->sendTelegramStatusNotification($application, '🔄 BROADBAND INSTALLATION UPDATED');
        $this->customizeStoredPackageDetail($application);

        return (new BroadbandApplicationResource($application))->additional(
            ApiMessage::attach(MessageCode::ReqUpdated),
        );
    }

    public function destroy(Request $request, InstallationApplication $installationApplication): Response
    {
        $this->ensureOwner($request, $installationApplication);
        $installationApplication->delete();

        $this->logActivity($request, UserLogEvent::DeleteBroadbandApplication, [
            'broadband_application_id' => $installationApplication->id,
        ]);

        return response()->noContent();
    }

    public function cancel(
        Request $request,
        InstallationApplication $installationApplication,
    ): BroadbandApplicationResource {
        $this->ensureOwner($request, $installationApplication);
        $installationApplication->update([
            'status' => RequestStatus::Cancelled,
        ]);

        $this->logActivity($request, UserLogEvent::CancelBroadbandApplication, [
            'broadband_application_id' => $installationApplication->id,
        ]);

        $application = $installationApplication->refresh();
        $this->sendTelegramStatusNotification($application, '🚫 BROADBAND INSTALLATION CANCELLED');
        $this->customizeStoredPackageDetail($application);

        return (new BroadbandApplicationResource($application))->additional(
            ApiMessage::attach(MessageCode::ReqCancelled),
        );
    }

    private function sendTelegramStatusNotification(InstallationApplication $application, string $title): void
    {
        $detail = $application->package_detail ?? [];
        $fields = [
            '• Ticket' => $application->ticket_number,
            '• Customer' => $application->contact_name,
            '• Phone' => $application->contact_phone,
            '• Address' => $application->address,
            '• Date' => $application->created_at?->format('d M Y') ?? '—',
            '• Package' => (string) ($detail['product_line'] ?? ($detail['product_name'] ?? '—')),
            '• Speed' => (string) ($detail['product_speed'] ?? '—'),
            '• Term' => trim(
                (string) ($detail['month_cycle'] ?? '—') . ' ' . (string) ($detail['month_cycle_unit'] ?? ''),
            ),
            ...!empty($application->note) ? ['• Note' => $application->note] : [],
            '• Status' => $application->status->value,
        ];
        $message = "<b>{$title}</b>\n\n";

        foreach ($fields as $label => $value) {
            $message .= $label . ': ' . htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "\n";
        }

        try {
            $this->telegram->sendMessage($message);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function ensureOwner(Request $request, InstallationApplication $installationApplication): void
    {
        if ($installationApplication->user_id !== $request->user()->id) {
            throw new AccessDeniedHttpException();
        }
    }

    private function storedServiceType(string $serviceType): string
    {
        return $serviceType === 'CG' ? 'CG Router' : $serviceType;
    }

    private function customizeStoredPackageDetail(
        InstallationApplication $application,
    ): InstallationApplication {
        $packageDetail = $application->package_detail;
        if (! is_array($packageDetail)) {
            return $application;
        }

        $customizedPackage = $this->customizedProducts->format(
            [$packageDetail],
            $application->service_type ?? 'CG_NET',
            hideInactive: false,
            camelCase: false,
            includeDisplayMetadata: false,
        )[0] ?? $packageDetail;

        $application->setAttribute('response_package_detail', $customizedPackage);

        return $application;
    }
}
