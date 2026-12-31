import { useEffect, useState } from 'react';
import { useForm } from '@inertiajs/react';
import {
    ArrowRightIcon,
    CalendarIcon,
    EyeIcon,
    FileTextIcon,
    ImageIcon,
    MapPinIcon,
    NavigationIcon,
    PhoneIcon,
    PinIcon,
    UserIcon,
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
import { cn, formatDate } from '@/lib/utils';
import { CopyValueButton } from '@/components/CopyValueButton';
import { REQUEST_STATUS } from '@/lib/CommonNameConst';
import { formatPhoneInternational } from '@/lib/phone';

const reverseGeocodeCache = new Map<string, string>();

export type RelocationRequest = {
    id: number;
    status: string;
    ticket_number: string | null;
    created_at: string;
    preferred_date: string | null;
    contact_name: string;
    contact_phone: string;
    image_url: string | null;
    details?: string | null;
    current_address: string;
    new_address: string;
    longitude?: string | number | null;
    latitude?: string | number | null;
    location_description?: string | null;
    service_type: string | null;
    broadband_account_number: string | null;
    user: {
        name: string;
        phone: string;
    };
};

type AddressCardProps = {
    label: string;
    value: string;
    accent?: boolean;
    showCopy?: boolean;
};

function AddressCard({ label, value, accent = false, showCopy = true }: AddressCardProps) {
    return (
        <div
            className={cn(
                'flex h-full min-w-0 flex-col rounded-xl border p-3.5',
                accent ? 'border-primary/20 bg-primary/5' : 'border-border/60 bg-muted/20',
            )}
        >
            <p className="mb-1 text-[10px] font-semibold uppercase tracking-[0.1em] text-muted-foreground">{label}</p>

            <div
                className={cn(
                    'flex items-start gap-1.5 text-sm font-medium leading-5',
                    accent ? 'text-primary' : 'text-foreground',
                )}
            >
                <MapPinIcon className="mt-0.5 size-3.5 shrink-0" />
                <span className="min-w-0">{value}</span>
                {showCopy && <CopyValueButton value={value} label={label} />}
            </div>
        </div>
    );
}

function coordinateText(value: string | number | null | undefined): string {
    if (value === null || value === undefined) {
        return '';
    }

    return String(value).trim();
}

function reverseGeocodeAddress(data: unknown): string | null {
    if (typeof data !== 'object' || data === null) {
        return null;
    }

    const payload = data as { data?: { address?: unknown }; address?: unknown };
    const address = payload.data?.address ?? payload.address;

    return typeof address === 'string' && address.trim() ? address.trim() : null;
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

export function RelocationRequestDetailDialog({
    open,
    onOpenChange,
    request,
    statuses,
    canUpdate,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    request: RelocationRequest | null;
    statuses: string[];
    canUpdate: boolean;
}) {
    const { t, locale } = useTranslation();
    const [previewImage, setPreviewImage] = useState<string | null>(null);
    const nextStatus =
        request?.status === REQUEST_STATUS.UNDER_REVIEW ? REQUEST_STATUS.APPROVED : REQUEST_STATUS.UNDER_REVIEW;
    const { data, setData, patch } = useForm({ status: nextStatus });
    const nextButton = request?.status === REQUEST_STATUS.UNDER_REVIEW ? 'approve' : 'review';
    const latitudeText = coordinateText(request?.latitude);
    const longitudeText = coordinateText(request?.longitude);
    const latitude = latitudeText ? Number(latitudeText) : null;
    const longitude = longitudeText ? Number(longitudeText) : null;
    const hasCoordinates =
        latitude !== null &&
        longitude !== null &&
        Number.isFinite(latitude) &&
        Number.isFinite(longitude) &&
        latitude >= -90 &&
        latitude <= 90 &&
        longitude >= -180 &&
        longitude <= 180;
    const storedName = request?.location_description?.trim() || null;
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

                console.error('Unable to look up the relocation location.', error);
                setLocationLookup({ coordinateKey, status: 'error' });
            }
        })();

        return () => controller.abort();
    }, [open, hasCoordinates, latitude, longitude, coordinateKey, locale, storedName]);

    if (!request) {
        return null;
    }

    const handleStatusUpdate = () => {
        if (!request || !data.status) return;

        patch(`/service-requests/relocations/${request.id}/status`, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    const ticket = request.ticket_number?.trim() || '';
    const imageUrl = request.image_url?.trim() || null;
    const serviceType = ['CG', 'CG Router'].includes(request.service_type?.trim() || '')
        ? t('relocation_requests.cg_router')
        : request.service_type?.trim() || '—';

    const dialog = (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('relocation_requests.request_details_title')}
            description={t('relocation_requests.request_details_description')}
            icon={NavigationIcon}
            size="xl"
        >
            {request ? (
                <div className="mt-1 space-y-4 overflow-y-auto p-2">
                    <div className="rounded-xl border border-primary/20 bg-primary/5 p-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="min-w-0 space-y-1">
                                <p className="text-xs font-medium text-muted-foreground">
                                    {t('broadband_application.ticket_number')}
                                </p>
                                <div className="flex min-w-0 items-center gap-1.5">
                                    <span className="break-all font-mono text-sm font-medium">{ticket || '—'}</span>
                                    {ticket && (
                                        <CopyValueButton
                                            value={ticket}
                                            label={t('broadband_application.ticket_number')}
                                        />
                                    )}
                                </div>
                            </div>
                            <div className="flex flex-col items-start gap-2 text-xs text-muted-foreground sm:items-end">
                                <span className="rounded-full bg-background px-2.5 py-1 font-medium text-foreground">
                                    {serviceType}
                                </span>
                                <span className="inline-flex items-center gap-1">
                                    <CalendarIcon className="size-3.5" />
                                    <span className="font-medium text-foreground">
                                        {formatDate(request.created_at)}
                                    </span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <ServiceRequestInfoCard
                            icon={UserIcon}
                            title={t('broadband_application.app_user')}
                            fields={[
                                { label: t('customers.name'), value: request.user.name },
                                {
                                    label: t('requests.phone'),
                                    value: formatPhoneInternational(request.user.phone),
                                    copy: request.user.phone,
                                    copyLabel: t('requests.copy_phone'),
                                    copyFormat: 'phone',
                                    isCancelled: request.status === 'cancelled',
                                },
                                {
                                    label: t('requests.broadband_account'),
                                    value: request.broadband_account_number,
                                    copy: request.broadband_account_number,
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
                                    value: formatPhoneInternational(request.contact_phone),
                                    copy: request.contact_phone,
                                    copyLabel: t('requests.copy_phone'),
                                    copyFormat: 'phone',
                                    isCancelled: request.status === 'cancelled',
                                },
                            ]}
                        />
                    </div>

                    <div className="rounded-2xl border border-border/60 p-4">
                        <div className="mb-4">
                            <ServiceRequestSectionHeading
                                icon={NavigationIcon}
                                title={t('relocation_requests.service_transfer')}
                            />
                        </div>
                        <p className="mb-4 flex items-center gap-1.5 text-xs text-muted-foreground">
                            <CalendarIcon className="size-3.5" />
                            <span>{t('relocation_requests.preferred_date')}:</span>
                            <span className="font-medium text-foreground">{formatDate(request.preferred_date)}</span>
                        </p>

                        <div className="grid gap-3 sm:grid-cols-[1fr_auto_1fr] sm:items-center">
                            <AddressCard
                                label={t('relocation_requests.current_location')}
                                value={request.current_address}
                                showCopy={request.status !== 'cancelled'}
                            />
                            <div className="hidden sm:flex">
                                <div className="flex size-9 items-center justify-center rounded-full border border-primary/20 bg-primary/5 text-primary">
                                    <ArrowRightIcon className="size-4" />
                                </div>
                            </div>
                            <AddressCard
                                label={t('relocation_requests.new_location')}
                                value={request.new_address}
                                accent
                                showCopy={request.status !== 'cancelled'}
                            />
                        </div>
                    </div>

                    <div className="rounded-xl border border-border/60 bg-muted/20 p-4">
                        <div className="mb-3">
                            <ServiceRequestSectionHeading icon={PinIcon} title={t('broadband_application.location')} />
                        </div>
                        <div className="space-y-3">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Field
                                    label={t('regions.latitude')}
                                    value={latitudeText || '—'}
                                    copy={latitudeText || null}
                                    copyLabel={t('requests.copy_latitude')}
                                    mono
                                />
                                <Field
                                    label={t('regions.longitude')}
                                    value={longitudeText || '—'}
                                    copy={longitudeText || null}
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
                    </div>

                    {imageUrl ? (
                        <div className="rounded-xl border border-border/60 bg-muted/20 p-4">
                            <div className="mb-3">
                                <ServiceRequestSectionHeading icon={ImageIcon} title={t('requests.images')} />
                            </div>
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
                        </div>
                    ) : null}

                    {request.details?.trim() ? (
                        <div className="rounded-xl border border-border/60 bg-muted/20 p-3.5">
                            <div className="mb-2">
                                <ServiceRequestSectionHeading icon={FileTextIcon} title={t('requests.note')} />
                            </div>

                            <div className="max-h-48 overflow-y-auto rounded-lg border border-border/40 bg-background/60 px-3 py-2.5 pr-2">
                                <p className="whitespace-pre-wrap text-sm leading-6 text-foreground">
                                    {request.details}
                                </p>
                            </div>
                        </div>
                    ) : null}

                    <div className="mt-4 flex flex-col gap-2 rounded-xl border border-border/60 bg-muted/10 p-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-2">
                            <span className="text-xs text-muted-foreground">{t('requests.current_status')}:</span>
                            <StatusBadge status={request.status} />
                        </div>

                        {canUpdate && request.status !== 'cancelled' && nextStatus !== REQUEST_STATUS.UNDER_REVIEW && (
                            <Button
                                type="button"
                                size="sm"
                                onClick={handleStatusUpdate}
                                className="h-9 px-4 text-xs font-semibold"
                            >
                                {t(`status.${nextButton}`)}
                            </Button>
                        )}
                    </div>
                </div>
            ) : null}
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
                        className="z-[91] flex h-[min(90dvh,720px)] w-[calc(100%-2rem)] max-w-[880px] items-center justify-center overflow-hidden border-0 bg-black p-0 text-white shadow-none sm:max-w-[880px]"
                    >
                        <DialogTitle className="sr-only">{t('requests.images')}</DialogTitle>
                        <img src={previewImage} alt={t('requests.images')} className="h-full w-full object-contain" />
                    </DialogContent>
                </Dialog>
            ) : null}
        </>
    );
}
