import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { MessageSquarePlusIcon, SearchIcon, XIcon } from 'lucide-react';

import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { useTranslation } from '@/hooks/useTranslation';
import { appTimezone, formatTime as formatAppTime } from '@/lib/utils';
import { useChatAlerts } from '@/hooks/useChatAlerts';

import type { ChatFilters, ConversationSummary } from './types';
import { ToolbarIconButton } from '@/components/data-table/toolbar';

type ConversationListProps = {
    conversations: ConversationSummary[];
    totalConversationCount: number;
    filters: ChatFilters;
    selectedId?: number;
    canCreate: boolean;
    onCreate: () => void;
};

const statusFilters = [
    { value: '', key: 'all' },
    { value: 'bot', key: 'bot' },
    { value: 'waiting_agent', key: 'pending' },
    { value: 'open', key: 'open' },
    { value: 'unread', key: 'unread' },
];

type ChatMessageCreatedEvent = {
    conversation_id: number;
    message: {
        sender_type: string;
        message: string | null;
        attachment_path: string | null;
    };
};

export function ConversationList({
    conversations,
    totalConversationCount,
    filters,
    selectedId,
    canCreate,
    onCreate,
}: ConversationListProps) {
    const { t } = useTranslation();
    const [search, setSearch] = useState(filters.search ?? '');
    const { notify, requestPermission } = useChatAlerts();
    const selectedIdRef = useRef(selectedId);
    selectedIdRef.current = selectedId;
    const guestLabel = t('support.chat_conversations.guest');
    const attachmentLabel = t('support.chat_conversations.attachment');
    const visit = (params: Record<string, string | undefined>) => {
        router.get(
            '/support/conversations',
            { ...filters, ...params },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    useEffect(() => {
        setSearch(filters.search ?? '');
    }, [filters.search]);

    useEffect(() => {
        const echo = window.Echo;
        if (!echo) return;

        const channels = conversations.map((conversation) => {
            const channelName = `chat.conversation.${conversation.id}`;
            const channel = echo.private(channelName);

            const onMessageCreated = (event: ChatMessageCreatedEvent) => {
                if (event.message.sender_type === 'customer') {
                    const conversation = conversations.find((item) => item.id === event.conversation_id);
                    const customerName = conversation?.user?.name ?? guestLabel;
                    const body = event.message.message ?? attachmentLabel;

                    notify(customerName, body, `/support/conversations?conversation=${event.conversation_id}`);
                }

                router.reload({
                    only: ['conversations', 'totalConversationCount'],
                });
            };
            channel.listen('.chat.message.created', onMessageCreated);

            return { channel, channelName, conversationId: conversation.id, onMessageCreated };
        });

        return () => {
            channels.forEach(({ channel, channelName, conversationId, onMessageCreated }) => {
                channel.stopListening('.chat.message.created', onMessageCreated);
                if (conversationId !== selectedIdRef.current) {
                    echo.leave(channelName);
                }
            });
        };
    }, [attachmentLabel, conversations, guestLabel, notify, selectedId]);

    const selectConversation = (conversationId: number) => {
        void requestPermission().catch((error: unknown) => {
            console.warn('Unable to request chat notification permission.', error);
        });
        router.get(
            '/support/conversations',
            {
                conversation: conversationId,
                search: filters.search,
                status: filters.status,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <aside className="flex min-h-0 min-w-0 flex-col overflow-hidden border-b border-border bg-background lg:border-b-0 lg:border-r">
            <div className="border-b border-border px-4 py-4">
                <div className="mb-3 flex items-center justify-between">
                    <h2 className="text-sm font-semibold text-foreground">
                        {t('support.chat_conversations.conversations')} ({totalConversationCount})
                    </h2>
                    {canCreate ? (
                        <ToolbarIconButton
                            label={t('support.chat_conversations.new_chat')}
                            icon={MessageSquarePlusIcon}
                            prominent
                            onClick={onCreate}
                        />
                    ) : null}
                </div>
                <div className="relative">
                    <SearchIcon className="pointer-events-none absolute left-3 top-1/2 size-3.5 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        value={search}
                        onChange={(event) => {
                            const value = event.target.value;
                            setSearch(value);
                            visit({ search: value || undefined });
                        }}
                        placeholder={t('support.chat_conversations.search_conversations')}
                        className="h-9 pl-9 pr-9 text-xs"
                    />
                    {search ? (
                        <button
                            type="button"
                            aria-label={t('common.clear')}
                            onClick={() => {
                                setSearch('');
                                visit({ search: undefined });
                            }}
                            className="absolute right-2 top-1/2 inline-flex size-6 -translate-y-1/2 items-center justify-center rounded text-muted-foreground transition-colors hover:bg-primary/10 hover:text-primary"
                        >
                            <XIcon className="size-3.5" strokeWidth={2} />
                        </button>
                    ) : null}
                </div>
                <div className="mt-3 flex gap-1 overflow-x-auto pb-0.5">
                    {statusFilters.map((status) => (
                        <button
                            key={status.value}
                            type="button"
                            onClick={() => visit({ status: status.value || undefined })}
                            className={cn(
                                'shrink-0 rounded-md px-2.5 py-1.5 text-[11px] font-medium transition-colors',
                                (filters.status ?? '') === status.value
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted text-muted-foreground hover:bg-muted/70',
                            )}
                        >
                            {t(`support.chat_conversations.${status.key}`)}
                        </button>
                    ))}
                </div>
            </div>
            <div className="flex gap-4 overflow-x-auto px-4 py-3 lg:hidden [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                {conversations.map((conversation) => {
                    const name = conversation.user?.name ?? t('support.chat_conversations.guest');
                    const selected = selectedId === conversation.id;

                    return (
                        <button
                            key={conversation.id}
                            type="button"
                            onClick={() => selectConversation(conversation.id)}
                            className="flex w-16 shrink-0 flex-col items-center gap-1.5"
                        >
                            <span className="relative">
                                <span
                                    className={cn(
                                        'flex size-12 items-center justify-center rounded-full bg-primary/10 text-sm font-semibold text-primary',
                                        selected && 'ring-2 ring-primary ring-offset-2 ring-offset-background',
                                    )}
                                >
                                    {name
                                        .split(' ')
                                        .map((part) => part[0])
                                        .join('')
                                        .slice(0, 2)
                                        .toUpperCase()}
                                </span>

                                {/* status dot */}
                                <span
                                    className={cn(
                                        'absolute bottom-0 right-0 size-3 rounded-full border-2 border-background',
                                        conversation.status === 'closed'
                                            ? 'bg-muted-foreground/40'
                                            : conversation.status === 'waiting_agent'
                                              ? 'bg-amber-400'
                                              : 'bg-emerald-400',
                                    )}
                                />

                                {/* unread badge */}
                                {conversation.unread_count > 0 ? (
                                    <span className="absolute -right-1 -top-1 flex min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] font-semibold leading-4 text-primary-foreground">
                                        {conversation.unread_count > 99 ? '99+' : conversation.unread_count}
                                    </span>
                                ) : null}
                            </span>

                            <span
                                className={cn(
                                    'w-full truncate text-center text-[11px]',
                                    selected ? 'font-semibold text-foreground' : 'text-muted-foreground',
                                )}
                            >
                                {name}
                            </span>
                        </button>
                    );
                })}

                {conversations.length === 0 ? (
                    <p className="w-full py-3 text-center text-xs text-muted-foreground">
                        {t('support.chat_conversations.no_conversations')}
                    </p>
                ) : null}
            </div>
            <div className="hidden min-h-0 flex-1 overflow-y-auto lg:block">
                {conversations.map((conversation) => (
                    <button
                        key={conversation.id}
                        type="button"
                        onClick={() => selectConversation(conversation.id)}
                        className={cn(
                            'flex w-full gap-3 border-b border-border px-4 py-3 text-left transition-colors hover:bg-muted/50',
                            selectedId === conversation.id && 'bg-primary/5 shadow-[inset_2px_0_0_hsl(var(--primary))]',
                        )}
                    >
                        <Avatar name={conversation.user?.name ?? t('support.chat_conversations.guest')} />
                        <span className="min-w-0 flex-1">
                            <span className="flex items-center justify-between gap-2">
                                <span className="truncate text-xs font-semibold text-foreground">
                                    {conversation.user?.name ?? t('support.chat_conversations.guest')}
                                </span>
                                <span className="shrink-0 text-[10px] text-muted-foreground">
                                    {formatTime(conversation.latest_message?.created_at ?? conversation.updated_at)}
                                </span>
                            </span>
                            <span className="mt-1 block truncate text-[11px] text-muted-foreground">
                                {conversation.latest_message?.message?.trim() ||
                                    (conversation.latest_message?.attachment_url ||
                                    conversation.latest_message?.attachment_path
                                        ? t('support.chat_conversations.sent_a_file')
                                        : t('support.chat_conversations.no_messages_yet'))}
                            </span>
                            <span className="mt-1.5 flex items-center gap-1.5 text-[10px]">
                                <StatusDot status={conversation.status} />
                                <span className="text-muted-foreground">{statusLabel(conversation.status, t)}</span>
                                {conversation.unread_count > 0 ? (
                                    <span className="ml-auto rounded-full bg-primary px-1.5 py-0.5 font-semibold text-primary-foreground">
                                        {conversation.unread_count}
                                    </span>
                                ) : null}
                            </span>
                        </span>
                    </button>
                ))}
                {conversations.length === 0 ? (
                    <p className="px-4 py-8 text-center text-xs text-muted-foreground">
                        {t('support.chat_conversations.no_conversations')}
                    </p>
                ) : null}
            </div>
        </aside>
    );
}

export function Avatar({ name, small = false }: { name: string; small?: boolean }) {
    const initials = name
        .split(' ')
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
    return (
        <span
            className={cn(
                'flex shrink-0 items-center justify-center rounded-full bg-primary/10 font-semibold text-primary',
                small ? 'size-7 text-[10px]' : 'size-8 text-[11px]',
            )}
        >
            {initials}
        </span>
    );
}

function StatusDot({ status }: { status: string }) {
    return (
        <span
            className={cn(
                'size-1.5 rounded-full',
                status === 'closed'
                    ? 'bg-muted-foreground/40'
                    : status === 'waiting_agent'
                      ? 'bg-amber-400'
                      : 'bg-emerald-400',
            )}
        />
    );
}

function statusLabel(status: string, t: (key: string) => string) {
    const key =
        status === 'waiting_agent' ? 'pending' : status === 'closed' ? 'closed' : status === 'bot' ? 'bot' : 'open';

    return t(`support.chat_conversations.${key}`);
}

export function formatTime(value: string | null | undefined) {
    return value ? formatAppTime(value) : '';
}

export function formatDateTime(value: string) {
    const trimmed = value.trim();
    const hasTimezone = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(trimmed);
    const date = new Date(
        !hasTimezone && /^\d{4}-\d{2}-\d{2}[T ]/.test(trimmed) ? `${trimmed.replace(' ', 'T')}Z` : trimmed,
    );

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    const parts = new Intl.DateTimeFormat('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
        timeZone: hasTimezone ? appTimezone() : 'UTC',
    }).formatToParts(date);
    const values = Object.fromEntries(parts.map(({ type, value: partValue }) => [type, partValue]));

    return `${values.day} ${values.month} ${values.year} ${values.hour}:${values.minute}:${values.second} ${values.dayPeriod.toLowerCase()}`;
}
