<?php

namespace App\Providers;

use App\Enums\ActivityLogEvent;

use App\Enums\ActivityLogName;
use App\Models\Admin;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\Otp\CountryRoutedOtpProvider;
use App\Services\Auth\Otp\MockOtpProvider;
use App\Services\Auth\Otp\OtpProviderInterface;
use App\Services\Auth\Otp\SmsPohOtpProvider;
use App\Services\Auth\Otp\YunpianOtpProvider;
use App\Services\PackageActivation\FakePackageActivationService;
use App\Services\PackageActivation\PackageActivationServiceInterface;
use App\Services\PackageActivation\RealPackageActivationService;
use App\Support\AppPermissions;
use App\Support\DeviceRequestMetadata;
use App\Support\JsonTranslations;
use App\Support\Like;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Spatie\Activitylog\Models\Activity;
use Laravel\Sanctum\Events\TokenAuthenticated;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->useLangPath(base_path('lang'));

        $this->app->singleton(OtpProviderInterface::class, function (): OtpProviderInterface {
            return match (config('otp.provider')) {
                'mock' => new MockOtpProvider(),
                'smspoh', 'country_routed' => new CountryRoutedOtpProvider(
                    new SmsPohOtpProvider(),
                    new YunpianOtpProvider(),
                ),
                default => throw new \InvalidArgumentException('Unsupported OTP provider.'),
            };
        });

        $this->app->singleton(
            PackageActivationServiceInterface::class,
            fn(): PackageActivationServiceInterface => $this->packageActivationService(),
        );

        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (JsonTranslations::LOCALES as $locale) {
            Lang::addLines(JsonTranslations::flatten(JsonTranslations::load($locale)), $locale);
        }

        $this->registerLikeMacros();
        $this->configureRateLimiting();
        $this->registerActivityDeviceMetadata();

        // Sliding window: every authenticated API request pushes the token expiry forward.
        Event::listen(
            TokenAuthenticated::class,
            fn(TokenAuthenticated $event) => $this->app->make(ApiTokenService::class)->slide($event->token),
        );

        Event::listen(Login::class, function (Login $event): void {
            if ($event->guard !== 'web' || !$event->user instanceof Admin) {
                return;
            }

            activity(ActivityLogName::Admin->value)
                ->causedBy($event->user)
                ->performedOn($event->user)
                ->event(ActivityLogEvent::LoggedIn->value)
                ->withProperties([
                    'username' => $event->user->username,
                    'ip' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ])
                ->log('admin_logged_in');
        });

        Gate::before(function ($user, string $ability): ?bool {
            if ($user instanceof Admin && $user->hasRole(AppPermissions::SuperAdmin)) {
                return true;
            }

            return null;
        });
    }

    private function registerActivityDeviceMetadata(): void
    {
        Activity::creating(function (Activity $activity): void {
            $request = request();
            $extra = DeviceRequestMetadata::from($request);
            $userAgent = trim((string) $request->userAgent());

            if ($userAgent !== '') {
                $extra['user_agent'] = $userAgent;
                $ipAddress = $request->ip();

                if (is_string($ipAddress) && $ipAddress !== '') {
                    $extra['ip_address'] = $ipAddress;
                }
            }

            if ($extra === []) {
                return;
            }

            $properties = $activity->properties?->all() ?? [];

            foreach ($extra as $key => $value) {
                if (!array_key_exists($key, $properties) || $properties[$key] === null || $properties[$key] === '') {
                    $properties[$key] = $value;
                }
            }

            $activity->properties = $properties;
        });
    }

    private function packageActivationService(): PackageActivationServiceInterface
    {
        $driver = (string) config('services.package_activation.driver', 'unconfigured');

        if ($driver !== 'fake') {
            return $this->app->make(RealPackageActivationService::class);
        }

        if (!$this->app->environment('local')) {
            throw new RuntimeException('Fake package activation is only allowed when APP_ENV=local.');
        }

        return new FakePackageActivationService();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('serial-check', function (Request $request) {
            return Limit::perMinutes(30, 5)->by((string) ($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });

        RateLimiter::for('ftth-bill-pay', function (Request $request) {
            return Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });

        RateLimiter::for('top-up-card-generation', function (Request $request) {
            $maxAttempts = max(1, (int) config('top_up_cards.rate_limit_per_minute', 5));

            return Limit::perMinute($maxAttempts)->by(
                (string) ($request->user()?->getAuthIdentifier() ?: $request->ip()),
            );
        });
    }

    private function registerLikeMacros(): void
    {
        $macro = function (string $method): \Closure {
            return function (string $column, string $value) use ($method) {
                /** @var EloquentBuilder|QueryBuilder $this */
                return $this->{$method}($column, Like::operator(), $value);
            };
        };

        EloquentBuilder::macro('whereLike', $macro('where'));
        EloquentBuilder::macro('orWhereLike', $macro('orWhere'));
        QueryBuilder::macro('whereLike', $macro('where'));
        QueryBuilder::macro('orWhereLike', $macro('orWhere'));
    }
}
