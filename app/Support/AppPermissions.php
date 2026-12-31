<?php

namespace App\Support;

final class AppPermissions
{
    public const SuperAdmin = 'Super Admin';

    public const StaffOfficer = 'Staff Officer';

    public const SupportAgent = 'Support Agent';

    public const SystemExport = 'system.export';

    public const PackageOrderViewPassword = 'billing.view_password';

    public const CustomerPackageViewPassword = 'customers.view_password';

    public const TopUpCardViewPin = 'top-up-cards.view_pin';

    public const CustomerAdjustBalance = 'customers.adjust_balance';

    public const BillingAdjustBalance = 'billing.adjust_balance';

    /**
     * Permission groups matching sidebar modules.
     *
     * @return list<array{module: string, labelKey: string, actions: list<string>}>
     */
    public static function groups(): array
    {
        return [
            ['module' => 'dashboard', 'labelKey' => 'menu.dashboard', 'actions' => ['view']],
            [
                'module' => 'customers',
                'labelKey' => 'menu.customer_management',
                'actions' => ['view', 'create', 'update', 'adjust_balance', 'view_password'],
            ],
            [
                'module' => 'billing',
                'labelKey' => 'menu.billing',
                'actions' => ['view', 'update', 'view_password', 'adjust_balance'],
            ],

            [
                'module' => 'packages',
                'labelKey' => 'menu.package_management',
                'actions' => ['view', 'create', 'update', 'delete'],
            ],
            [
                'module' => 'regions',
                'labelKey' => 'menu.region_management',
                'actions' => ['view', 'create', 'update', 'delete'],
            ],
            [
                'module' => 'failure-types',
                'labelKey' => 'menu.failure_types',
                'actions' => ['view', 'create', 'update', 'delete'],
            ],
            [
                'module' => 'service-requests',
                'labelKey' => 'menu.service_requests',
                'actions' => ['view', 'update'],
            ],
            [
                'module' => 'top-up-cards',
                'labelKey' => 'menu.top_up_card_management',
                'actions' => ['view', 'create', 'update', 'delete', 'view_pin'],
            ],
            [
                'module' => 'notifications',
                'labelKey' => 'menu.notifications',
                'actions' => ['view', 'create', 'update', 'delete'],
            ],
            ['module' => 'support', 'labelKey' => 'menu.support', 'actions' => ['view', 'create', 'update', 'delete']],
            ['module' => 'reports', 'labelKey' => 'menu.reports', 'actions' => ['view']],
            ['module' => 'cms', 'labelKey' => 'menu.cms', 'actions' => ['view', 'create', 'update', 'delete']],
            [
                'module' => 'staff',
                'labelKey' => 'menu.staff_accounts',
                'actions' => ['view', 'create', 'update', 'delete'],
            ],
            ['module' => 'roles', 'labelKey' => 'menu.roles', 'actions' => ['view', 'create', 'update', 'delete']],
            ['module' => 'activity', 'labelKey' => 'menu.activity_logs', 'actions' => ['view']],
            [
                'module' => 'settings',
                'labelKey' => 'menu.settings',
                'actions' => ['view', 'create', 'update', 'delete'],
            ],
        ];
    }

    public static function name(string $module, string $action): string
    {
        return $module . '.' . $action;
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        $names = [];

        foreach (self::groups() as $group) {
            $names[] = self::name($group['module'], 'menu');

            foreach ($group['actions'] as $action) {
                $names[] = self::name($group['module'], $action);
            }
        }

        $names[] = self::SystemExport;

        return $names;
    }

    /**
     * @return list<array{module: string, labelKey: string, menuPermission: string, permissions: list<array{name: string, action: string, labelKey: string}>}>
     */
    public static function matrix(): array
    {
        return array_map(function (array $group): array {
            return [
                'module' => $group['module'],
                'labelKey' => $group['labelKey'],
                'menuPermission' => self::name($group['module'], 'menu'),
                'permissions' => array_map(
                    fn(string $action): array => [
                        'name' => self::name($group['module'], $action),
                        'action' => $action,
                        'labelKey' => 'permissions.' . $action,
                    ],
                    $group['actions'],
                ),
            ];
        }, self::groups());
    }
}
