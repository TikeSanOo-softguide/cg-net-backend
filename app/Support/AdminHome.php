<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Access\Authorizable;

final class AdminHome
{
    /**
     * Preferred landing paths after login, in sidebar order.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function candidates(): array
    {
        return [
            ['dashboard.menu', '/dashboard'],
            ['customers.menu', '/customers'],
            ['packages.menu', '/packages'],
            ['billing.menu', '/billing/transactions'],
            ['top-up-cards.menu', '/top-up-cards/card-import'],
            ['service-requests.menu', '/service-requests/installations'],
            ['regions.menu', '/regions'],
            ['notifications.menu', '/notifications/announcement'],
            ['support.menu', '/support/conversations'],
            ['cms.menu', '/cms/banners'],
            ['staff.menu', '/staff'],
            ['roles.menu', '/roles'],
            ['activity.menu', '/logs/activity'],
            ['reports.menu', '/reports'],
            ['settings.menu', '/settings/general'],
        ];
    }

    public static function path(?Authorizable $user): string
    {
        if ($user === null) {
            return '/login';
        }

        foreach (self::candidates() as [$permission, $path]) {
            if ($user->can($permission)) {
                return $path;
            }
        }

        return '/login';
    }
}
