import { useEffect, useMemo, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { LoaderCircleIcon, MessageSquarePlusIcon, SearchIcon, XIcon } from 'lucide-react';

import { FormDialog } from '@/components/FormDialog';
import { PhoneDisplay } from '@/components/customer/PhoneDisplay';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/useTranslation';
import { Avatar } from './ConversationList';

export type ChatCustomer = {
    id: number;
    name: string;
    phone: string;
};

type NewChatDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    customers: ChatCustomer[];
    customersLoading: boolean;
    customersFailed: boolean;
};

export function NewChatDialog({
    open,
    onOpenChange,
    customers,
    customersLoading,
    customersFailed,
}: NewChatDialogProps) {
    const { t } = useTranslation();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('support.chat_conversations.new_chat')}
            description={t('support.chat_conversations.new_chat_description')}
            icon={MessageSquarePlusIcon}
        >
            {open ? (
                <NewChatDialogBody
                    customers={customers}
                    customersLoading={customersLoading}
                    customersFailed={customersFailed}
                    onClose={() => onOpenChange(false)}
                />
            ) : null}
        </FormDialog>
    );
}

function NewChatDialogBody({
    customers: initialCustomers,
    customersLoading,
    customersFailed,
    onClose,
}: {
    customers: ChatCustomer[];
    customersLoading: boolean;
    customersFailed: boolean;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ customer_id: 0 });
    const [search, setSearch] = useState('');
    const [searchResults, setSearchResults] = useState<ChatCustomer[] | null>(null);
    const [searching, setSearching] = useState(false);
    const [searchFailed, setSearchFailed] = useState(false);
    const [startingId, setStartingId] = useState<number | null>(null);

    useEffect(() => {
        const query = search.trim();
        if (!query) {
            setSearchResults(null);
            setSearching(false);
            setSearchFailed(false);

            return;
        }

        const controller = new AbortController();
        setSearching(true);
        setSearchFailed(false);
        const timeout = window.setTimeout(async () => {
            try {
                const response = await fetch(
                    `/support/conversations/customers/search?search=${encodeURIComponent(query)}`,
                    {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    },
                );

                if (!response.ok) {
                    throw new Error(`Customer search failed with status ${response.status}`);
                }

                const result = (await response.json()) as { customers: ChatCustomer[] };
                setSearchResults(result.customers);
            } catch (error) {
                if (error instanceof DOMException && error.name === 'AbortError') return;

                setSearchFailed(true);
                setSearchResults([]);
            } finally {
                if (!controller.signal.aborted) {
                    setSearching(false);
                }
            }
        }, 250);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [search]);

    const customers = search.trim() ? (searchResults ?? []) : initialCustomers;
    const loading = search.trim() ? searching : customersLoading;
    const failed = search.trim() ? searchFailed : customersFailed;

    const groups = useMemo(() => {
        const sorted = [...customers].sort((a, b) => a.name.localeCompare(b.name));
        const map = new Map<string, ChatCustomer[]>();

        for (const customer of sorted) {
            const first = customer.name.trim().charAt(0).toUpperCase();
            const letter = /[A-Z]/.test(first) ? first : '#';
            map.set(letter, [...(map.get(letter) ?? []), customer]);
        }

        return Array.from(map.entries());
    }, [customers]);

    const startConversation = (customer: ChatCustomer) => {
        if (form.processing) return;

        setStartingId(customer.id);
        form.transform(() => ({ customer_id: customer.id }));
        form.post('/support/conversations', {
            preserveScroll: true,
            onSuccess: onClose,
            onFinish: () => setStartingId(null),
        });
    };

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            {/* Search */}
            <div className="shrink-0 p-4 pb-2 sm:p-5 sm:pb-2">
                <div className="relative">
                    <SearchIcon className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        value={search}
                        onChange={(event) => {
                            setSearch(event.target.value);
                            form.clearErrors('customer_id');
                        }}
                        placeholder={t('support.chat_conversations.search_customers')}
                        autoComplete="off"
                        autoFocus
                        className="h-9 pl-9 pr-9 text-xs"
                    />
                    {search ? (
                        <button
                            type="button"
                            aria-label={t('common.clear')}
                            onClick={() => setSearch('')}
                            className="absolute right-2 top-1/2 inline-flex size-6 -translate-y-1/2 items-center justify-center rounded text-muted-foreground transition-colors hover:bg-primary/10 hover:text-primary"
                        >
                            <XIcon className="size-3.5" strokeWidth={2} />
                        </button>
                    ) : null}
                </div>
                {form.errors.customer_id ? (
                    <p role="alert" className="mt-2 text-sm text-danger">
                        {form.errors.customer_id}
                    </p>
                ) : null}
            </div>

            {/* Customer list */}
            <div className="min-h-0 flex-1 overflow-y-auto px-4 pb-4 sm:px-5">
                {loading ? (
                    <p className="flex items-center gap-2 py-4 text-sm text-muted-foreground">
                        <LoaderCircleIcon className="size-4 animate-spin" />
                        {t('support.chat_conversations.searching_customers')}
                    </p>
                ) : failed ? (
                    <p role="alert" className="py-4 text-sm text-danger">
                        {t('support.chat_conversations.customer_search_failed')}
                    </p>
                ) : groups.length === 0 ? (
                    <p className="py-4 text-sm text-muted-foreground">
                        {t('support.chat_conversations.no_matching_customers')}
                    </p>
                ) : (
                    groups.map(([letter, items]) => (
                        <section key={letter}>
                            <h3 className="sticky top-0 z-10 bg-background py-2 text-xs font-semibold text-muted-foreground">
                                {letter}
                            </h3>
                            <ul>
                                {items.map((customer) => (
                                    <li key={customer.id}>
                                        <button
                                            type="button"
                                            onClick={() => startConversation(customer)}
                                            disabled={form.processing}
                                            className="flex w-full items-center gap-3 rounded-lg px-1 py-2.5 text-left transition-colors hover:bg-muted/60 disabled:opacity-60"
                                        >
                                            <Avatar name={customer.name} />
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm font-semibold">
                                                    {customer.name}
                                                </span>
                                                <PhoneDisplay phone={customer.phone} className="text-xs" />
                                            </span>
                                            {startingId === customer.id ? (
                                                <LoaderCircleIcon className="size-4 shrink-0 animate-spin text-muted-foreground" />
                                            ) : null}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))
                )}
            </div>
        </div>
    );
}
