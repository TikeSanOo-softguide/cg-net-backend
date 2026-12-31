import type { LucideIcon } from 'lucide-react';
import {
    Activity,
    AlertTriangle,
    ArrowRightLeft,
    Banknote,
    Bell,
    Building2,
    CalendarDays,
    ChartSpline,
    ClipboardList,
    Contact,
    CreditCard,
    FileText,
    FileUp,
    FolderTree,
    Gift,
    Headphones,
    Image,
    Images,
    KeyRound,
    LayoutDashboard,
    MapPinned,
    Megaphone,
    MessageSquare,
    Move,
    Newspaper,
    PackageCheck,
    Palette,
    PenLine,
    Plug,
    Receipt,
    Reply,
    Rss,
    ScrollText,
    Settings,
    Settings2,
    Shield,
    ShieldCheck,
    SlidersHorizontal,
    Smartphone,
    Tags,
    Ticket,
    UserRound,
    Users,
    Wallet,
    Workflow,
    Wrench,
    DollarSign,
} from 'lucide-react';

const navIconTones: Record<string, string> = {
    dashboard: 'text-[#3B82F6]',
    customers: 'text-[#0EA5E9]',
    billing: 'text-[#F59E0B]',
    '/billing/transactions': 'text-[#10B981]',
    '/billing/package-orders': 'text-[#8B5CF6]',
    '/billing/bill-payments': 'text-[#14B8A6]',
    'service-requests': 'text-[#F97316]',
    '/service-requests/installations': 'text-[#3B82F6]',
    '/service-requests/failures': 'text-[#EF4444]',
    '/service-requests/relocations': 'text-[#06B6D4]',
    '/service-requests/change-plan': 'text-[#8B5CF6]',
    '/service-requests/change-password': 'text-[#F59E0B]',
    'top-up-cards': 'text-[#22C55E]',
    '/top-up-cards/offices': 'text-[#0EA5E9]',
    '/top-up-cards/card-import': 'text-[#6366F1]',
    '/top-up-cards/card-history': 'text-[#F97316]',
    notifications: 'text-[#A855F7]',
    '/notifications/announcement': 'text-[#3B82F6]',
    '/notifications/promotions': 'text-[#EC4899]',
    '/notifications/bill-due-alerts': 'text-[#EF4444]',
    '/notifications/compose': 'text-[#8B5CF6]',
    '/notifications/templates': 'text-[#06B6D4]',
    support: 'text-[#14B8A6]',
    '/support/conversations': 'text-[#3B82F6]',
    '/support/quick-replies': 'text-[#22C55E]',
    '/support/chatbot-flows': 'text-[#8B5CF6]',
    '/packages': 'text-[#F97316]',
    '/packages/cg-net-products': 'text-[#8B5CF6]',
    '/packages/card-templates': 'text-[#EC4899]',
    '/regions': 'text-[#06B6D4]',
    reports: 'text-[#8B5CF6]',
    cms: 'text-[#EC4899]',
    '/cms/promotions': 'text-[#EC4899]',
    '/cms/banners': 'text-[#3B82F6]',
    '/cms/categories': 'text-[#6366F1]',
    '/cms/news': 'text-[#0EA5E9]',
    '/cms/services': 'text-[#14B8A6]',
    '/cms/gallery': 'text-[#A855F7]',
    '/cms/contacts': 'text-[#22C55E]',
    'service-setup': 'text-[#F97316]',
    staff: 'text-[#6366F1]',
    '/staff': 'text-[#3B82F6]',
    '/roles': 'text-[#8B5CF6]',
    logs: 'text-[#E11D48]',
    '/logs/security': 'text-[#EF4444]',
    '/logs/activity': 'text-[#F59E0B]',
    '/logs/users': 'text-[#0EA5E9]',
    settings: 'text-[#0D9488]',
    '/settings/app-version': 'text-[#3B82F6]',
    '/settings/general': 'text-[#6366F1]',
};

export function navIconTone(key: string): string {
    return navIconTones[key] ?? 'text-primary';
}

export type NavItem = {
    labelKey: string;
    descriptionKey: string;
    href: string;
    icon: LucideIcon;
};

export type NavGroup = {
    id: string;
    labelKey: string;
    descriptionKey?: string;
    href?: string;
    icon: LucideIcon;
    children?: NavItem[];
};

export type MenuPageContext = {
    titleKey: string;
    descriptionKey?: string;
};

export const navigation: NavGroup[] = [
    {
        id: 'dashboard',
        labelKey: 'menu.dashboard',
        descriptionKey: 'menu.dashboard_description',
        href: '/dashboard',
        icon: LayoutDashboard,
    },
    {
        id: 'customers',
        labelKey: 'menu.customers_list',
        descriptionKey: 'menu.customers_list_description',
        href: '/customers',
        icon: UserRound,
    },
    {
        id: 'billing',
        labelKey: 'menu.billing',
        icon: CreditCard,
        children: [
            {
                labelKey: 'menu.transactions',
                descriptionKey: 'menu.transactions_description',
                href: '/billing/transactions',
                icon: Receipt,
            },
            {
                labelKey: 'menu.package_orders',
                descriptionKey: 'menu.package_orders_description',
                href: '/billing/package-orders',
                icon: PackageCheck,
            },
            {
                labelKey: 'menu.bill_payment',
                descriptionKey: 'menu.bill_payment_description',
                href: '/billing/bill-payments',
                icon: ScrollText,
            },
        ],
    },
    {
        id: 'service-setup',
        labelKey: 'menu.service_setup',
        icon: Settings2,
        children: [
            /*
            {
                labelKey: 'menu.packages',
                descriptionKey: 'menu.packages_description',
                href: '/packages',
                icon: Package,
            },
            */
            {
                labelKey: 'menu.cg_products',
                descriptionKey: 'menu.cg_net_packages_description',
                href: '/packages/cg-net-products',
                icon: PackageCheck,
            },
            {
                labelKey: 'menu.package_card_templates',
                descriptionKey: 'menu.package_card_templates_description',
                href: '/packages/card-templates',
                icon: Palette,
            },
            {
                labelKey: 'menu.region_management',
                descriptionKey: 'menu.region_management_description',
                href: '/regions',
                icon: MapPinned,
            },
            {
                labelKey: 'menu.failure_types',
                descriptionKey: 'menu.failure_types_description',
                href: '/service-requests/failure-types',
                icon: Tags,
            },
        ],
    },
    {
        id: 'service-requests',
        labelKey: 'menu.service_requests',
        icon: ClipboardList,
        children: [
            {
                labelKey: 'menu.installation_applications',
                descriptionKey: 'menu.installation_applications_description',
                href: '/service-requests/installations',
                icon: Plug,
            },
            {
                labelKey: 'menu.failure_reports',
                descriptionKey: 'menu.failure_reports_description',
                href: '/service-requests/failures',
                icon: AlertTriangle,
            },
            {
                labelKey: 'menu.relocation_requests',
                descriptionKey: 'menu.relocation_requests_description',
                href: '/service-requests/relocations',
                icon: Move,
            },
            {
                labelKey: 'menu.change_plan_requests',
                descriptionKey: 'menu.change_plan_requests_description',
                href: '/service-requests/change-plan',
                icon: ArrowRightLeft,
            },
            {
                labelKey: 'menu.change_password_requests',
                descriptionKey: 'menu.change_password_requests_description',
                href: '/service-requests/change-password',
                icon: KeyRound,
            },
        ],
    },
    {
        id: 'top-up-cards',
        labelKey: 'menu.top_up_card_management',
        icon: Ticket,
        children: [
            {
                labelKey: 'menu.top_up_card_offices',
                descriptionKey: 'menu.top_up_card_offices_description',
                href: '/top-up-cards/offices',
                icon: Building2,
            },
            {
                labelKey: 'menu.top_up_card_batch_import',
                descriptionKey: 'menu.top_up_card_batch_import_description',
                href: '/top-up-cards/card-import',
                icon: FileUp,
            },
            {
                labelKey: 'menu.card_history',
                descriptionKey: 'menu.card_history_description',
                href: '/top-up-cards/card-history',
                icon: CreditCard,
            },
        ],
    },
    {
        id: 'notifications',
        labelKey: 'menu.notifications',
        icon: Bell,
        children: [
            {
                labelKey: 'menu.announcement',
                descriptionKey: 'menu.announcement_description',
                href: '/notifications/announcement',
                icon: Megaphone,
            },
            {
                labelKey: 'menu.notification_promotions',
                descriptionKey: 'menu.notification_promotions_description',
                href: '/notifications/promotions',
                icon: Gift,
            },
            {
                labelKey: 'menu.bill_due_alerts',
                descriptionKey: 'menu.bill_due_alerts_description',
                href: '/notifications/bill-due-alerts',
                icon: Bell,
            },
            {
                labelKey: 'menu.push_composer',
                descriptionKey: 'menu.push_composer_description',
                href: '/notifications/compose',
                icon: PenLine,
            },
            {
                labelKey: 'menu.notification_templates',
                descriptionKey: 'menu.notification_templates_description',
                href: '/notifications/templates',
                icon: FileText,
            },
        ],
    },
    {
        id: 'support',
        labelKey: 'menu.support',
        icon: Headphones,
        children: [
            {
                labelKey: 'menu.chat_conversations',
                descriptionKey: 'menu.chat_conversations_description',
                href: '/support/conversations',
                icon: MessageSquare,
            },
            {
                labelKey: 'menu.quick_reply_templates',
                descriptionKey: 'menu.quick_reply_templates_description',
                href: '/support/quick-replies',
                icon: Reply,
            },
            {
                labelKey: 'menu.chatbot_flows',
                descriptionKey: 'menu.chatbot_flows_description',
                href: '/support/chatbot-flows',
                icon: Workflow,
            },
        ],
    },
    {
        id: 'reports',
        labelKey: 'menu.reports',
        descriptionKey: 'menu.reports_description',
        href: '/reports',
        icon: ChartSpline,
    },
    {
        id: 'cms',
        labelKey: 'menu.cms',
        icon: Rss,
        children: [
            {
                labelKey: 'menu.cms_promotions',
                descriptionKey: 'menu.cms_promotions_description',
                href: '/cms/promotions',
                icon: Gift,
            },
            {
                labelKey: 'menu.cms_banners',
                descriptionKey: 'menu.cms_banners_description',
                href: '/cms/banners',
                icon: Image,
            },
            {
                labelKey: 'menu.cms_categories',
                descriptionKey: 'menu.cms_categories_description',
                href: '/cms/categories',
                icon: FolderTree,
            },
            {
                labelKey: 'menu.cms_news',
                descriptionKey: 'menu.cms_news_description',
                href: '/cms/news',
                icon: Newspaper,
            },
            {
                labelKey: 'menu.cms_services',
                descriptionKey: 'menu.cms_services_description',
                href: '/cms/services',
                icon: Wrench,
            },
            {
                labelKey: 'menu.cms_gallery',
                descriptionKey: 'menu.cms_gallery_description',
                href: '/cms/gallery',
                icon: Images,
            },
            {
                labelKey: 'menu.cms_contacts',
                descriptionKey: 'menu.cms_contacts_description',
                href: '/cms/contacts',
                icon: Contact,
            },
        ],
    },
    {
        id: 'staff',
        labelKey: 'menu.staff_role_management',
        icon: Shield,
        children: [
            {
                labelKey: 'menu.staff_accounts',
                descriptionKey: 'menu.staff_accounts_description',
                href: '/staff',
                icon: UserRound,
            },
            { labelKey: 'menu.roles', descriptionKey: 'menu.roles_description', href: '/roles', icon: ShieldCheck },
        ],
    },
    {
        id: 'logs',
        labelKey: 'menu.logs',
        descriptionKey: 'menu.logs_description',
        icon: ScrollText,
        children: [
            {
                labelKey: 'menu.security_logs',
                descriptionKey: 'menu.security_logs_description',
                href: '/logs/security',
                icon: ShieldCheck,
            },
            {
                labelKey: 'menu.admin_activity_logs',
                descriptionKey: 'menu.admin_activity_logs_description',
                href: '/logs/activity',
                icon: Activity,
            },
            {
                labelKey: 'menu.user_logs',
                descriptionKey: 'menu.user_logs_description',
                href: '/logs/users',
                icon: UserRound,
            },
        ],
    },
    {
        id: 'settings',
        labelKey: 'menu.settings',
        icon: Settings,
        children: [
            {
                labelKey: 'menu.app_version',
                descriptionKey: 'menu.app_version_description',
                href: '/settings/app-version',
                icon: Smartphone,
            },
            {
                labelKey: 'menu.general_settings',
                descriptionKey: 'menu.general_settings_description',
                href: '/settings/general',
                icon: SlidersHorizontal,
            },
        ],
    },
];

export const bottomNavItems: { id: string; labelKey: string; href: string; icon: LucideIcon }[] = [
    { id: 'dashboard', labelKey: 'menu.dashboard', href: '/dashboard', icon: LayoutDashboard },
    { id: 'customers', labelKey: 'menu.customer_management', href: '/customers', icon: Users },
    { id: 'billing', labelKey: 'menu.billing', href: '/billing/transactions', icon: Wallet },
    {
        id: 'service-requests',
        labelKey: 'menu.service_requests',
        href: '/service-requests/installations',
        icon: ClipboardList,
    },
    { id: 'support', labelKey: 'menu.support', href: '/support/conversations', icon: MessageSquare },
];

export const moreNavIds = new Set(bottomNavItems.map((item) => item.id));

const navHrefs: string[] = navigation.flatMap((group) => [
    ...(group.href ? [group.href] : []),
    ...(group.children?.map((child) => child.href) ?? []),
]);

export function isActivePath(current: string, href: string): boolean {
    if (href === '/dashboard') {
        return current === '/dashboard' || current === '/';
    }

    if (current === href) {
        return true;
    }

    if (!current.startsWith(`${href}/`)) {
        return false;
    }

    return !navHrefs.some(
        (other) =>
            other !== href && other.startsWith(`${href}/`) && (current === other || current.startsWith(`${other}/`)),
    );
}

export function groupIsActive(current: string, group: NavGroup): boolean {
    if (group.href) {
        return isActivePath(current, group.href);
    }

    return Boolean(group.children?.some((child) => isActivePath(current, child.href)));
}

export function viewPermissionForHref(href: string): string | undefined {
    if (href === '/dashboard' || href === '/') {
        return 'dashboard.view';
    }

    if (href.startsWith('/customers')) {
        return 'customers.view';
    }

    if (href.startsWith('/packages')) {
        return 'packages.view';
    }

    if (href.startsWith('/billing')) {
        return 'billing.view';
    }

    if (href.startsWith('/top-up-cards')) {
        return 'top-up-cards.view';
    }

    if (href.startsWith('/service-requests')) {
        return 'service-requests.view';
    }

    if (href.startsWith('/regions')) {
        return 'regions.view';
    }

    if (href.startsWith('/notifications')) {
        return 'notifications.view';
    }

    if (href.startsWith('/support')) {
        return 'support.view';
    }

    if (href.startsWith('/cms')) {
        return 'cms.view';
    }

    if (href.startsWith('/roles')) {
        return 'roles.view';
    }

    if (href.startsWith('/staff')) {
        return 'staff.view';
    }

    if (href.startsWith('/activity-logs') || href.startsWith('/logs')) {
        return 'activity.view';
    }

    if (href.startsWith('/reports')) {
        return 'reports.view';
    }

    if (href.startsWith('/settings')) {
        return 'settings.view';
    }

    return undefined;
}

export function menuPermissionForHref(href: string): string | undefined {
    const permission = viewPermissionForHref(href);

    return permission?.replace(/\.view$/, '.menu');
}

export function filterNavigation(groups: NavGroup[], can: (permission: string) => boolean): NavGroup[] {
    return groups.flatMap((group) => {
        if (group.children?.length) {
            const children = group.children.filter((child) => {
                const permission = menuPermissionForHref(child.href);
                return !permission || can(permission);
            });

            return children.length > 0 ? [{ ...group, children }] : [];
        }

        const permission = group.href ? menuPermissionForHref(group.href) : undefined;
        return !permission || can(permission) ? [group] : [];
    });
}

export function menuPageContextForPath(current: string): MenuPageContext | null {
    for (const group of navigation) {
        const child = group.children?.find((item) => isActivePath(current, item.href));

        if (child) {
            return {
                titleKey: child.labelKey,
                descriptionKey: child.descriptionKey,
            };
        }

        if (group.href && isActivePath(current, group.href)) {
            return {
                titleKey: group.labelKey,
                descriptionKey: group.descriptionKey,
            };
        }
    }

    return null;
}

export function resolvePageTitle(t: (key: string) => string, current: string, explicitTitle?: string): string {
    if (explicitTitle) {
        return explicitTitle;
    }

    const context = menuPageContextForPath(current);

    return context ? t(context.titleKey) : t('menu.dashboard');
}

export function resolvePageDescription(
    t: (key: string) => string,
    current: string,
    explicitDescription?: string,
): string | undefined {
    if (explicitDescription) {
        return explicitDescription;
    }

    const context = menuPageContextForPath(current);

    return context?.descriptionKey ? t(context.descriptionKey) : undefined;
}

export function titleKeyForPath(current: string): string {
    return menuPageContextForPath(current)?.titleKey ?? 'menu.dashboard';
}

export const reports = [
    {
        labelKey: 'menu.customer_reports',
        descriptionKey: 'menu.customer_reports_description',
        href: '/reports/customers',
        icon: Users,
    },
    {
        labelKey: 'menu.service_request_reports',
        descriptionKey: 'menu.service_request_reports_description',
        href: '/reports/service-requests',
        icon: ClipboardList,
    },
    {
        labelKey: 'menu.top_up_reports',
        descriptionKey: 'menu.top_up_reports_description',
        href: '/reports/top-ups',
        icon: CreditCard,
    },
    {
        labelKey: 'menu.ledger_health',
        descriptionKey: 'menu.ledger_health_description',
        href: '/reports/ledger-health',
        icon: Activity,
    },
    {
        labelKey: 'menu.eod_reports',
        descriptionKey: 'menu.eod_reports_description',
        href: '/reports/eod',
        icon: CalendarDays,
    },
    {
        labelKey: 'menu.financial_summary',
        descriptionKey: 'menu.financial_summary_description',
        href: '/reports/financial-summary',
        icon: DollarSign,
    },
    {
        labelKey: 'menu.billing_reports',
        descriptionKey: 'menu.billing_reports_description',
        href: '/reports/billing',
        icon: Banknote,
    },
];
