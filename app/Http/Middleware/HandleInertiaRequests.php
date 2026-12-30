<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\AdminNotification;
use App\Models\Notification;
use App\Models\User;
use App\Support\AppPermissions;
use App\Support\JsonTranslations;
use App\Support\NavigationStack;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function handle(Request $request, \Closure $next): Response
    {
        $response = parent::handle($request, $next);
        NavigationStack::commit($request, $response);

        return $response;
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user
                    ? [
                        'id' => $user->id,
                        'username' => $user->username,
                    ]
                    : null,
                'permissions' => $user instanceof Admin ? $user->getAllPermissions()->pluck('name')->values()->all() : [],
                'roles' => $user instanceof Admin ? $user->getRoleNames()->values()->all() : [],
                'is_super_admin' => $user instanceof Admin && $user->hasRole(AppPermissions::SuperAdmin),
            ],
            'locale' => $locale,
            'timezone' => config('app.timezone'),
            'translations' => $this->translationsFor($locale),
            'unreadNotifications' =>
                $user instanceof Admin
                    ? ($user->can('notifications.view')
                        ? AdminNotification::query()
                            ->whereHas('admins', fn ($query) => $query
                                ->whereKey($user->getKey())
                                ->where('admin_notification_recipients.is_read', false))
                            ->count()
                        : 0)
                    : ($user instanceof User ? $user->unreadAppNotificationCount() : 0),
            'totalAdminNotifications' =>
                $user instanceof Admin && $user->can('notifications.view')
                    ? AdminNotification::query()
                        ->whereHas('admins', fn ($query) => $query->whereKey($user->getKey()))
                        ->count()
                    : 0,
            'recentNotifications' =>
                $user instanceof Admin
                    ? ($user->can('notifications.view')
                        ? $this->recentAdminNotifications($user)
                        : [])
                    : ($user
                        ? ($user instanceof User ? $this->recentNotifications($user) : [])
                        : []),
            'flash' => $this->flashPayload($request),
            'return_to' => NavigationStack::preview($request),
        ];
    }

    /**
     * @return list<array{id: int, source: string, title: string, body: string, category: string, is_read: bool, time: string}>
     */
    private function recentNotifications(User $user): array
    {
        return $user->appNotifications()
            ->with('templateable')
            ->withoutDeletedSources()
            ->where(function (Builder $query): void {
                $query->where('is_read', false)
                    ->orWhereDate('created_at', today()->toDateString());
            })
            ->orderBy('is_read')
            ->latest('sent_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(function (Notification $notification) use ($user): array {
                $content = $notification->renderedContent($user->lang);

                return [
                    'id' => $notification->id,
                    'source' => 'custom',
                    'title' => $content['title'],
                    'body' => $content['description'],
                    'category' => $notification->category->value,
                    'is_read' => $notification->is_read,
                    'time' => ($notification->sent_at ?? $notification->created_at)->format('g:i A'),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentAdminNotifications(Admin $admin): array
    {
        return AdminNotification::query()
            ->whereHas('admins', fn ($query) => $query->whereKey($admin->getKey()))
            ->with(['admins' => fn ($query) => $query->whereKey($admin->getKey())])
            ->withCount([
                'admins as recipient_read_status' => fn (Builder $query) => $query
                    ->whereKey($admin->getKey())
                    ->where('admin_notification_recipients.is_read', true),
            ])
            ->orderBy('recipient_read_status')
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (AdminNotification $notification): array => $notification->toDropdownArray($notification->readAtFor($admin)))
            ->all();
    }

    /**
     * @return array{success: mixed, success_secondary: mixed, error: mixed, import_error: mixed, import_error_token: string|null, count: mixed, token: string|null}
     */
    private function flashPayload(Request $request): array
    {
        $success = $request->session()->pull('success');
        $successSecondary = $request->session()->pull('success_secondary');
        $error = $request->session()->pull('error');
        $importError = $request->session()->pull('import_error');
        $count = $request->session()->pull('deleted_count');
        $importErrorToken = $importError !== null ? (string) str()->uuid() : null;

        return [
            'success' => $success,
            'success_secondary' => $successSecondary,
            'error' => $error,
            'import_error' => $importError,
            'import_error_token' => $importErrorToken,
            'count' => $count,
            'token' => $success !== null || $successSecondary !== null || $error !== null
                ? (string) str()->uuid()
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function translationsFor(string $locale): array
    {
        return JsonTranslations::load($locale);
    }
}
