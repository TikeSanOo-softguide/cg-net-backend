import { useEffect, useState, type ReactNode } from 'react';
import { useForm } from '@inertiajs/react';
import {
    CalendarIcon,
    EyeIcon,
    FileTextIcon,
    HouseIcon,
    ImageIcon,
    PackageIcon,
    PhoneIcon,
    PinIcon,
    UserIcon,
    WifiIcon,
} from 'lucide-react';

import { FormDialog } from '@/components/FormDialog';
import {
    ServiceRequestInfoCard,
    ServiceRequestSectionHeading,
} from '@/components/service-requests/ServiceRequestInfoCard';
import { StatusBadge } from '@/components/StatusBadge';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/useTranslation';
import { CopyValueButton } from '@/components/CopyValueButton';
import { REQUEST_STATUS, type RequestStatus } from '@/lib/CommonNameConst';
import { formatPhoneInternational } from '@/lib/phone';
import { cn, formatDate } from '@/lib/utils';

const reverseGeocodeCache = new Map<string, string>();

export type BroadbandApplicationDetail = {
    id: number;
    contact_phone: string;
    address: string;
    quantity: number | null;
    longitude: string | null;
    latitude: string | null;
    note: string | null;
    status: string;
    contact_name: string;
    service_type: string | null;
    ticket_number: string | null;
    image_url: string | null;
    created_at: string;
    package_detail: {
        product_id?: string;
        product_name?: string;
        product_line?: string;
        product_speed?: string;
        product_price?: number | string;
        installation_fee?: number | string;
        month_cycle?: number | string;
        month_cycle_unit?: string;
        location_description?: string;
    } | null;
    user: {
        id: number;
        name: string;
        phone: string;
        broadband_account_number: string | null;
    } | null;
    admin: {
        id: number;
        username: string;
    } | null;
};

function storedLocationName(request: BroadbandApplicationDetail | null): string | null {
    const value = request?.package_detail?.location_description?.trim();

    return value ? value : null;
}

function reverseGeocodeAddress(data: unknown): string | null {
    if (typeof data !== 'object' || data === null) {
        return null;
    }

    const payload = data as { data?: { address?: unknown }; address?: unknown };
    const address = payload.data?.address ?? payload.address;

    return typeof address === 'string' && address.trim() ? address.trim() : null;
}

function Section({
    icon: Icon,
    title,
    children,
    className,
}: {
    icon: typeof UserIcon;
    title: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('rounded-xl border border-border/60 bg-muted/20 p-4', className)}>
            <div className="mb-3">
                <ServiceRequestSectionHeading icon={Icon} title={title} />
            </div>
            {children}
        </section>
    );
}

function Field({
    label,
    value,
    copy,
    copyLabel,
    mono = false,
}: {
    label: string;
    value: string;
    copy?: string | null;
    copyLabel?: string;
    mono?: boolean;
}) {
    const shown = value.trim() || '—';

    return (
        <div className="min-w-0">
            <p className="text-[11px] text-muted-foreground">{label}</p>
            <div className="mt-0.5 flex min-w-0 items-center gap-1">
                <p className={cn('min-w-0 text-sm font-medium break-words text-foreground', mono && 'font-mono')}>
                    {shown}
                </p>
                {copy && copyLabel ? <CopyValueButton value={copy} label={copyLabel} /> : null}
            </div>
        </div>
    );
}

export function BroadbandApplicationDetailDialog({
    open,
    onOpenChange,
    request,
    statuses,
    canUpdate,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    request: BroadbandApplicationDetail | null;
    statuses: string[];
    canUpdate: boolean;
}) {
    const { t, locale } = useTranslation();
    const [previewImage, setPreviewImage] = useState<string | null>(null);
    const nextStatus =
        request?.status === REQUEST_STATUS.UNDER_REVIEW ? REQUEST_STATUS.APPROVED : REQUEST_STATUS.UNDER_REVIEW;
    const { setData, patch, transform } = useForm<{ status: RequestStatus }>({ status: nextStatus });
    const latitude = request?.latitude?.trim() ? Number(request.latitude) : null;
    const longitude = request?.longitude?.trim() ? Number(request.longitude) : null;
    const hasCoordinates =
        latitude !== null &&
        longitude !== null &&
        Number.isFinite(latitude) &&
        Number.isFinite(longitude) &&
        latitude >= -90 &&
        latitude <= 90 &&
        longitude >= -180 &&
        longitude <= 180;
    const storedName = storedLocationName(request);
    const coordinateKey = storedName
        ? `stored:${request?.id ?? ''}:${storedName}`
        : hasCoordinates
          ? `${latitude},${longitude}`
          : '';
    const [locationLookup, setLocationLookup] = useState<{
        coordinateKey: string;
        status: 'loading' | 'success' | 'error';
        name?: string;
    } | null>(null);

    useEffect(() => {
        if (request) {
            setData('status', nextStatus);
        }
    }, [request?.id, request?.status, statuses]);

    useEffect(() => {
        setPreviewImage(null);
    }, [open, request?.id]);

    useEffect(() => {
        if (!open) {
            setLocationLookup(null);

            return;
        }

        if (storedName) {
            reverseGeocodeCache.set(coordinateKey, storedName);
            setLocationLookup({ coordinateKey, status: 'success', name: storedName });

            return;
        }

        if (!hasCoordinates || latitude === null || longitude === null) {
            setLocationLookup(null);

            return;
        }

        const cachedName = reverseGeocodeCache.get(coordinateKey);
        if (cachedName) {
            setLocationLookup({ coordinateKey, status: 'success', name: cachedName });

            return;
        }

        const controller = new AbortController();
        setLocationLookup({ coordinateKey, status: 'loading' });

        void (async () => {
            try {
                const url = new URL('/service-requests/installations/reverse-geocode', window.location.origin);
                url.searchParams.set('latitude', String(latitude));
                url.searchParams.set('longitude', String(longitude));

                const response = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                        'Accept-Language': locale,
                    },
                    signal: controller.signal,
                });

                if (!response.ok) {
                    throw new Error(`Reverse geocoding failed with status ${response.status}`);
                }

                const name = reverseGeocodeAddress(await response.json());
                if (!name) {
                    throw new Error('No location name was returned');
                }

                reverseGeocodeCache.set(coordinateKey, name);
                setLocationLookup({ coordinateKey, status: 'success', name });
            } catch (error) {
                if (controller.signal.aborted) {
                    return;
                }

                console.error('Unable to look up the installation location.', error);
                setLocationLookup({ coordinateKey, status: 'error' });
            }
        })();

        return () => controller.abort();
    }, [open, hasCoordinates, latitude, longitude, coordinateKey, locale, storedName]);

    if (!request) {
        return null;
    }

    const handleStatusUpdate = (status: RequestStatus) => {
        if (!request || !status) {
            return;
        }

        setData('status', status);
        transform(() => ({ status }));
        patch(`/service-requests/installations/${request.id}/status`, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    const detail = request.package_detail;
    const imageUrl = request.image_url?.trim() || null;
    const ticket = request.ticket_number?.trim() || '';
    const accountNumber = request.user?.broadband_account_number?.trim() || '';
    const appUserPhone = request.user?.phone ? formatPhoneInternational(request.user.phone) : '';
    const contactPhone = request.contact_phone ? formatPhoneInternational(request.contact_phone) : '';
    const serviceType = request.service_type?.trim() || '';
    const serviceLabel =
        serviceType === 'CG' || serviceType === 'CG Router' ? t('broadband_application.cg_router') : serviceType || '—';

    const dialog = (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('broadband_application.request_details_title')}
            description={t('broadband_application.request_details_description')}
            icon={WifiIcon}
            size="lg"
        >
            <div className="mt-1 max-h-[70vh] space-y-3 overflow-y-auto p-1">
                <div className="rounded-xl border border-primary/20 bg-primary/5 p-4">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="min-w-0 space-y-1">
                            <p className="text-xs font-medium text-muted-foreground">
                                {t('broadband_application.ticket_number')}
                            </p>
                            <div className="flex min-w-0 items-center gap-1.5">
                                <span className="break-all font-mono text-sm font-medium">{ticket || '—'}</span>
                                {ticket && (
                                    <CopyValueButton value={ticket} label={t('broadband_application.ticket_number')} />
                                )}
                            </div>
                        </div>
                        <div className="flex flex-col items-start gap-2 text-xs text-muted-foreground sm:items-end">
                            <span className="rounded-full bg-background px-2.5 py-1 font-medium text-foreground">
                                {serviceLabel}
                            </span>
                            <span className="inline-flex items-center gap-1">
                                <CalendarIcon className="size-3.5" />
                                <span className="font-medium text-foreground">{formatDate(request.created_at)}</span>
                            </span>
                        </div>
                    </div>
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    <ServiceRequestInfoCard
                        icon={UserIcon}
                        title={t('broadband_application.app_user')}
                        fields={[
                            { label: t('customers.name'), value: request.user?.name },
                            {
                                label: t('requests.phone'),
                                value: appUserPhone,
                                copy: appUserPhone,
                                copyLabel: t('requests.copy_phone'),
                            },
                            {
                                label: t('requests.broadband_account'),
                                value: accountNumber,
                                copy: accountNumber,
                                copyLabel: t('requests.copy_broadband_account'),
                            },
                        ]}
                    />
                    <ServiceRequestInfoCard
                        icon={PhoneIcon}
                        title={t('change_password.contact')}
                        fields={[
                            { label: t('customers.name'), value: request.contact_name },
                            {
                                label: t('requests.phone'),
                                value: contactPhone,
                                copy: contactPhone,
                                copyLabel: t('requests.copy_phone'),
                            },
                        ]}
                    />
                </div>

                <Section icon={PackageIcon} title={t('broadband_application.package')}>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label={t('broadband_application.package')} value={detail?.product_name?.trim() || '—'} />
                        <Field
                            label={t('broadband_application.network_provider')}
                            value={detail?.product_line?.trim() || '—'}
                        />
                        <Field label={t('broadband_application.speed')} value={speedLabel(detail?.product_speed)} />
                        <Field label={t('broadband_application.billing_period')} value={periodLabel(detail, t)} />
                        <Field
                            label={t('broadband_application.package_price')}
                            value={pointsLabel(detail?.product_price, t('billing_report.points'))}
                        />
                        <Field
                            label={t('broadband_application.installation_fee')}
                            value={pointsLabel(detail?.installation_fee, t('billing_report.points'))}
                        />
                        <Field
                            label={t('broadband_application.quantity')}
                            value={request.quantity == null ? '—' : String(request.quantity)}
                        />
                    </div>
                </Section>
                <Section icon={PinIcon} title={t('broadband_application.location')}>
                    <div className="space-y-3">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field
                                label={t('regions.latitude')}
                                value={request.latitude ?? '—'}
                                copy={request.latitude}
                                copyLabel={t('requests.copy_latitude')}
                                mono
                            />
                            <Field
                                label={t('regions.longitude')}
                                value={request.longitude ?? '—'}
                                copy={request.longitude}
                                copyLabel={t('requests.copy_longitude')}
                                mono
                            />
                        </div>
                        {open && (storedName || (hasCoordinates && latitude !== null && longitude !== null)) ? (
                            <div>
                                <p className="text-[11px] text-muted-foreground">
                                    {t('broadband_application.nearest_location')}
                                </p>
                                <p className="mt-0.5 text-sm font-medium text-foreground" aria-live="polite">
                                    {locationLookup?.coordinateKey === coordinateKey &&
                                    locationLookup.status === 'success'
                                        ? locationLookup.name
                                        : locationLookup?.coordinateKey === coordinateKey &&
                                            locationLookup.status === 'error'
                                          ? t('broadband_application.location_lookup_error')
                                          : t('broadband_application.location_lookup_loading')}
                                </p>
                            </div>
                        ) : null}
                        {open && hasCoordinates && latitude !== null && longitude !== null ? (
                            <div className="relative h-56 w-full overflow-hidden rounded-lg border">
                                <iframe
                                    title={t('broadband_application.location_map')}
                                    className="absolute inset-0 block h-full w-full border-0 max-[1100px]:h-[200%] max-[1100px]:w-[200%]"
                                    loading="lazy"
                                    src={`https://www.openstreetmap.org/export/embed.html?bbox=${longitude - 0.005}%2C${latitude - 0.005}%2C${longitude + 0.005}%2C${latitude + 0.005}&layer=mapnik&marker=${latitude}%2C${longitude}`}
                                />
                            </div>
                        ) : null}
                    </div>
                </Section>
                <Section icon={HouseIcon} title={t('requests.address')}>
                    <div className="space-y-3">
                        <div className="flex items-start gap-1">
                            <p className="text-sm leading-6 text-foreground">{request.address?.trim() || '—'}</p>
                            {request.address ? (
                                <CopyValueButton value={request.address} label={t('requests.copy_address')} />
                            ) : null}
                        </div>
                    </div>
                </Section>
                {imageUrl ? (
                    <Section icon={ImageIcon} title={t('requests.images')}>
                        <div className="w-full max-w-sm overflow-hidden rounded-lg border border-border/50 bg-background p-3">
                            <img src={imageUrl} alt="" className="h-[160px] w-full object-cover sm:h-[200px]" />
                            <div className="flex justify-end border-t border-border/40 pt-1">
                                <button
                                    type="button"
                                    onClick={() => setPreviewImage(imageUrl)}
                                    className="inline-flex items-center gap-1.5 rounded-md bg-background/80 px-3 py-1.5 text-xs font-medium text-primary shadow-sm transition-colors hover:bg-accent hover:underline focus:outline-none"
                                >
                                    <EyeIcon className="size-3.5" />
                                    {t('cms.banner.preview') || 'Preview'}
                                </button>
                            </div>
                        </div>
                    </Section>
                ) : null}
                {request.note?.trim() ? (
                    <Section icon={FileTextIcon} title={t('requests.note')}>
                        <p className="text-sm leading-6 whitespace-pre-wrap text-foreground">{request.note}</p>
                    </Section>
                ) : null}

                <div className="flex flex-col gap-3 rounded-xl border border-border/60 bg-muted/10 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="text-xs text-muted-foreground">{t('requests.current_status')}:</span>
                        <StatusBadge status={request.status} />
                        {request.status === 'approved' && request.admin ? (
                            <span className="text-[11px] text-muted-foreground">
                                {t('requests.approved_by')}: {request.admin.username}
                            </span>
                        ) : null}
                    </div>

                    {canUpdate && !['cancelled', 'rejected'].includes(request.status) && (
                        <div className="flex flex-wrap gap-2">
                            {request.status !== REQUEST_STATUS.APPROVED && (
                                <Button
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    onClick={() => handleStatusUpdate(REQUEST_STATUS.REJECTED)}
                                    className="h-9 px-4 text-xs font-semibold"
                                >
                                    {t('status.reject')}
                                </Button>
                            )}
                            {request.status === 'under_review' && (
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => handleStatusUpdate(REQUEST_STATUS.APPROVED)}
                                    className="h-9 px-4 text-xs font-semibold"
                                >
                                    {t('status.approve')}
                                </Button>
                            )}
                            {request.status === 'approved' && nextStatus !== REQUEST_STATUS.UNDER_REVIEW && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => handleStatusUpdate(REQUEST_STATUS.UNDER_REVIEW)}
                                    className="h-9 px-4 text-xs font-semibold"
                                >
                                    {t('status.review')}
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </FormDialog>
    );

    return (
        <>
            {dialog}
            {previewImage ? (
                <Dialog open onOpenChange={(isOpen) => !isOpen && setPreviewImage(null)}>
                    <DialogContent
                        overlayClassName="z-[90]"
                        dismissOnOutsideClick
                        dismissOnEscape
                        className="z-[91] flex h-[min(90dvh,720px)] w-[calc(100%-2rem)] max-w-[720px] items-center justify-center overflow-hidden border-0 bg-black p-0 text-white shadow-none sm:max-w-[720px]"
                    >
                        <DialogTitle className="sr-only">{t('requests.images')}</DialogTitle>
                        <img src={previewImage} alt={t('requests.images')} className="h-full w-full object-contain" />
                    </DialogContent>
                </Dialog>
            ) : null}
        </>
    );
}

function speedLabel(speed?: string): string {
    const value = speed?.trim() ?? '';
    if (!value) {
        return '—';
    }

    if (/mbps/i.test(value)) {
        return value;
    }

    const digits = value.match(/\d+/)?.[0];

    return digits ? `${digits} Mbps` : value;
}

function periodLabel(detail: BroadbandApplicationDetail['package_detail'], t: (key: string) => string): string {
    const cycle = Number(detail?.month_cycle);
    if (!Number.isFinite(cycle) || cycle <= 0) {
        return '—';
    }

    const unit = detail?.month_cycle_unit ?? '';
    const isDay = unit.includes('天') || /day/i.test(unit);
    const label = isDay
        ? t(cycle === 1 ? 'broadband_application.day' : 'broadband_application.days')
        : t(cycle === 1 ? 'broadband_application.month' : 'broadband_application.months');

    return `${cycle} ${label}`;
}

function pointsLabel(value: number | string | null | undefined, unit: string): string {
    if (value == null || value === '') {
        return '—';
    }

    if (typeof value !== 'number' && typeof value !== 'string') {
        return '—';
    }

    return `${String(value)} ${unit}`;
}
