import { router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircleIcon,
    ArrowDownIcon,
    CheckIcon,
    ChevronDownIcon,
    ClockIcon,
    LockKeyholeIcon,
    SendIcon,
    UserCheckIcon,
    XIcon,
} from 'lucide-react';
import type { FormEvent, KeyboardEvent } from 'react';
import { Fragment, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/useTranslation';
import { cn } from '@/lib/utils';
import type { PageProps } from '@/types';

import { Avatar } from './ConversationList';
import type { Conversation, QuickReply } from './types';

type ReplyLanguage = 'en' | 'my' | 'zh';

type ConversationThreadProps = {
    conversation: Conversation | null;
    insertedMessage?: string;
    onInsertedMessageConsumed: () => void;
    canReply: boolean;
    canManage: boolean;
    quickReplies: QuickReply[];
};

type PendingMessage = {
    id: string;
    conversationId: number;
    lastMessageIdBeforeSend: number;
    text: string;
    status: 'sending' | 'failed';
    created_at: string;
};

const dateKey = (iso: string) => {
    const d = new Date(iso);
    return `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`;
};

function Divider({ label, tone = 'muted' }: { label: string; tone?: 'muted' | 'primary' }) {
    return (
        <div className="flex items-center gap-3 py-1" role="separator">
            <span className="h-px flex-1 bg-border" />
            <span
                className={cn('text-[10px] font-medium', tone === 'primary' ? 'text-primary' : 'text-muted-foreground')}
            >
                {label}
            </span>
            <span className="h-px flex-1 bg-border" />
        </div>
    );
}

function formatDayLabel(iso: string, locale: string, t: (key: string) => string): string {
    const d = new Date(iso);
    const pad = (n: number) => String(n).padStart(2, '0');
    const date = `${d.getFullYear()}/${pad(d.getMonth() + 1)}/${pad(d.getDate())}`;
    const weekday = d.toLocaleDateString(locale === 'my' ? 'en-US' : locale, { weekday: 'short' });

    const now = new Date();
    const yesterday = new Date();
    yesterday.setDate(now.getDate() - 1);

    if (dateKey(iso) === dateKey(now.toISOString())) return `Today, ${date} (${weekday})`;
    if (dateKey(iso) === dateKey(yesterday.toISOString())) return `Yesterday, ${date} (${weekday})`;
    return `${date} (${weekday})`;
}

function MessageStatusIcon({ status, onRetry }: { status: 'sending' | 'sent' | 'failed'; onRetry?: () => void }) {
    if (status === 'sending') {
        return <ClockIcon className="size-3 shrink-0 text-muted-foreground" aria-label="Sending" />;
    }
    if (status === 'failed') {
        return (
            <button type="button" onClick={onRetry} aria-label="Retry" className="shrink-0 text-danger">
                <AlertCircleIcon className="size-3.5" />
            </button>
        );
    }
    return <CheckIcon className="size-3.5 shrink-0 text-primary" aria-label="Sent" />;
}

const formatDateTime = (date: string) => {
    return new Date(date).toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
};

function localizedReply(reply: QuickReply, language: ReplyLanguage): string {
    if (language === 'my') return reply.response_my;
    if (language === 'zh') return reply.response_zh;

    return reply.response_en;
}

export function ConversationThread({
    conversation,
    insertedMessage,
    onInsertedMessageConsumed,
    canReply,
    canManage,
    quickReplies,
}: ConversationThreadProps) {
    const { t, locale } = useTranslation();
    const { auth } = usePage<PageProps>().props;
    const form = useForm({ message: '' });
    const closeForm = useForm({ message: '', conversation: '' });
    const acceptForm = useForm({ conversation: '' });
    const messagesContainerRef = useRef<HTMLDivElement | null>(null);
    const composerInputRef = useRef<HTMLTextAreaElement | null>(null);
    const previousConversationIdRef = useRef<number | null>(null);
    const previousLastMessageIdRef = useRef<number | undefined>(undefined);
    const wasNearBottomRef = useRef(true);
    const pendingAgentSendRef = useRef(false);
    const [sendFailed, setSendFailed] = useState(false);
    const [showScrollToBottom, setShowScrollToBottom] = useState(false);
    const [closeDialogOpen, setCloseDialogOpen] = useState(false);
    const [quickReplyPanelDismissed, setQuickReplyPanelDismissed] = useState(false);
    const [expandedQuickReplyId, setExpandedQuickReplyId] = useState<number | null>(null);
    const [closingLanguage, setClosingLanguage] = useState<ReplyLanguage>(
        conversation?.language === 'my' || conversation?.language === 'zh'
            ? conversation.language
            : locale === 'my' || locale === 'zh'
              ? locale
              : 'en',
    );
    const closingReplies = useMemo(() => quickReplies.filter((reply) => reply.category === 'closing'), [quickReplies]);
    const [selectedClosingReplyId, setSelectedClosingReplyId] = useState<number | undefined>(closingReplies[0]?.id);
    const selectedClosingReply = closingReplies.find((reply) => reply.id === selectedClosingReplyId);
    const quickReplyMatch = form.data.message.match(/^\/(\S*)$/);
    const quickReplyPanelOpen = Boolean(quickReplyMatch && !quickReplyPanelDismissed);
    const quickReplyQuery = quickReplyMatch?.[1].toLowerCase() ?? '';
    const quickReplyLanguage: ReplyLanguage =
        conversation?.language === 'en' || conversation?.language === 'my' || conversation?.language === 'zh'
            ? conversation.language
            : locale === 'my' || locale === 'zh'
              ? locale
              : 'en';
    const lastMessageId = conversation?.messages.at(-1)?.id;
    const messageCount = conversation?.messages.length ?? 0;
    const [pendingMessages, setPendingMessages] = useState<PendingMessage[]>([]);
    const conversationPending = pendingMessages.filter((m) => m.conversationId === conversation?.id);
    const [lastReadId, setLastReadId] = useState<number | null>(null);

    useLayoutEffect(() => {
        if (!conversation) return;

        const agentMessages = conversation.messages.filter((message) => message.sender_type === 'agent');
        if (agentMessages.length === 0) return;

        setPendingMessages((current) => {
            const matchedMessageIds = new Set<number>();
            const next = current.filter((pending) => {
                if (pending.conversationId !== conversation.id) return true;

                const matchingMessage = agentMessages.find(
                    (message) =>
                        message.id > pending.lastMessageIdBeforeSend &&
                        !matchedMessageIds.has(message.id) &&
                        message.message === pending.text,
                );
                if (!matchingMessage) return true;

                matchedMessageIds.add(matchingMessage.id);
                return false;
            });

            return next.length === current.length ? current : next;
        });
    }, [conversation?.id, conversation?.messages]);

    useEffect(() => {
        if (!insertedMessage) return;

        form.setData('message', insertedMessage);
        onInsertedMessageConsumed();
        setLastReadId(conversation?.messages.at(-1)?.id ?? null);
    }, [insertedMessage, onInsertedMessageConsumed, conversation?.id]);

    useLayoutEffect(() => {
        const textarea = composerInputRef.current;
        if (!textarea) return;

        textarea.style.height = 'auto';
        textarea.style.height = `${Math.min(textarea.scrollHeight, 120)}px`;
    }, [form.data.message]);

    useLayoutEffect(() => {
        const container = messagesContainerRef.current;
        if (container && conversationPending.length > 0) {
            container.scrollTop = container.scrollHeight;
        }
    }, [conversationPending.length]);

    useLayoutEffect(() => {
        const conversationId = conversation?.id ?? null;
        const switchedConversation = previousConversationIdRef.current !== conversationId;
        const receivedMessage = previousLastMessageIdRef.current !== lastMessageId;
        const container = messagesContainerRef.current;

        if (
            container &&
            (switchedConversation || (receivedMessage && (wasNearBottomRef.current || pendingAgentSendRef.current)))
        ) {
            container.scrollTop = container.scrollHeight;
            wasNearBottomRef.current = true;
            setShowScrollToBottom(false);
        }

        previousConversationIdRef.current = conversationId;
        previousLastMessageIdRef.current = lastMessageId;

        if (receivedMessage) {
            pendingAgentSendRef.current = false;
        }
    }, [conversation?.id, lastMessageId, messageCount]);

    if (!conversation)
        return (
            <main className="flex min-h-0 items-center justify-center overflow-hidden p-6 text-sm text-muted-foreground">
                {t('support.chat_conversations.select_conversation')}
            </main>
        );

    const filteredQuickReplies = quickReplies.filter((reply) => {
        const categoryLabel = t(`support.quick_replies.categories.${reply.category}`);

        return [reply.keyword, reply.category, categoryLabel].some((value) =>
            value.toLowerCase().includes(quickReplyQuery),
        );
    });

    const selectQuickReply = (reply: QuickReply) => {
        form.setData('message', localizedReply(reply, quickReplyLanguage));
        setQuickReplyPanelDismissed(true);
        setExpandedQuickReplyId(null);
        composerInputRef.current?.focus();
    };

    const scrollToLatestMessage = () => {
        const container = messagesContainerRef.current;
        if (!container) return;

        container.scrollTo({ top: container.scrollHeight, behavior: 'smooth' });
        wasNearBottomRef.current = true;
    };

    const handleComposerKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        if (!quickReplyPanelOpen || event.nativeEvent.isComposing) return;

        if (event.key === 'Escape') {
            event.preventDefault();
            setQuickReplyPanelDismissed(true);
        } else if (event.key === 'Enter' || event.key === 'Tab') {
            const firstReply = filteredQuickReplies[0];
            if (!firstReply) return;

            event.preventDefault();
            selectQuickReply(firstReply);
        }
    };

    const postMessage = (localId: string, conversationId: number, text: string) => {
        router.post(
            `/support/conversations/${conversationId}/messages`,
            { message: text },
            {
                preserveScroll: true,
                onSuccess: () => setPendingMessages((list) => list.filter((m) => m.id !== localId)),
                onError: () =>
                    setPendingMessages((list) => list.map((m) => (m.id === localId ? { ...m, status: 'failed' } : m))),
            },
        );
    };

    const sendMessage = () => {
        const text = form.data.message.trim();
        if (!canReply || quickReplyPanelOpen || !text) return;

        const localId = `local-${Date.now()}-${Math.random().toString(36).slice(2)}`;
        setPendingMessages((list) => [
            ...list,
            {
                id: localId,
                conversationId: conversation.id,
                lastMessageIdBeforeSend: conversation.messages.reduce(
                    (latestId, message) => Math.max(latestId, message.id),
                    0,
                ),
                text,
                status: 'sending',
                created_at: new Date().toISOString(),
            },
        ]);
        form.reset();
        postMessage(localId, conversation.id, text);
    };

    const retryMessage = (pending: PendingMessage) => {
        setPendingMessages((list) => list.map((m) => (m.id === pending.id ? { ...m, status: 'sending' } : m)));
        postMessage(pending.id, pending.conversationId, pending.text);
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        sendMessage();
    };

    const closeConversation = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!closeForm.data.message.trim()) return;

        closeForm.transform((data) => ({ message: data.message.trim() }));
        closeForm.post(`/support/conversations/${conversation.id}/close`, {
            preserveScroll: true,
            onSuccess: () => {
                setCloseDialogOpen(false);
                closeForm.reset();
            },
        });
    };

    const isLive =
        conversation.status === 'with_agent' ||
        (conversation.status === 'open' && (conversation.channel !== 'staff' || conversation.agent !== null));
    const currentAgentId = auth.user?.id;

    const isAssignedToAnotherAgent =
        conversation.agent !== null && Number(conversation.agent.id) !== Number(currentAgentId);

    const canAcceptConversation = canReply && conversation.status === 'waiting_agent' && !conversation.agent;

    const acceptConversation = () => {
        acceptForm.post(`/support/conversations/${conversation.id}/accept`, {
            preserveScroll: true,
        });
    };

    const openCloseDialog = () => {
        closeForm.setData('message', selectedClosingReply ? localizedReply(selectedClosingReply, closingLanguage) : '');
        closeForm.clearErrors();
        setCloseDialogOpen(true);
    };

    const selectClosingLanguage = (value: string) => {
        if (value !== 'en' && value !== 'my' && value !== 'zh') return;

        setClosingLanguage(value);
        if (selectedClosingReply) {
            closeForm.setData('message', localizedReply(selectedClosingReply, value));
            closeForm.clearErrors();
        }
    };

    return (
        <main className="flex min-h-0 min-w-0 flex-col overflow-hidden bg-background">
            <header className="flex items-center justify-between gap-3 border-b border-border px-4 py-3">
                <div className="flex min-w-0 items-center gap-3">
                    {/* Avatar + status dot */}
                    <span className="relative shrink-0">
                        <Avatar name={conversation.user?.name ?? t('support.chat_conversations.guest')} />
                        <span
                            className={cn(
                                'absolute bottom-0 right-0 size-2.5 rounded-full border-2 border-background',
                                conversation.status === 'closed'
                                    ? 'bg-muted-foreground/40'
                                    : conversation.status === 'waiting_agent'
                                      ? 'bg-amber-400'
                                      : 'bg-emerald-400',
                            )}
                        />
                    </span>

                    <div className="min-w-0">
                        <h2 className="truncate text-sm font-semibold">
                            {conversation.user?.name ?? t('support.chat_conversations.guest')}
                        </h2>
                        <p className="flex items-center gap-1.5 text-[10px] text-muted-foreground">
                            <span className="shrink-0">#{conversation.id}</span>
                            <span className="truncate">
                                {conversation.agent?.username ?? t('support.chat_conversations.unassigned')}
                            </span>
                            <span
                                className={cn(
                                    'hidden shrink-0 rounded-full px-2 py-0.5 font-medium lg:inline',
                                    conversation.status === 'closed'
                                        ? 'bg-muted text-muted-foreground'
                                        : conversation.status === 'waiting_agent'
                                          ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300'
                                          : 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
                                )}
                            >
                                {t(
                                    `support.chat_conversations.${conversation.status === 'waiting_agent' ? 'pending' : conversation.status === 'with_agent' ? 'open' : conversation.status}`,
                                )}
                            </span>
                        </p>
                    </div>
                </div>

                <div className="flex shrink-0 items-center gap-2">
                    {canAcceptConversation ? (
                        <Button type="button" size="sm" disabled={acceptForm.processing} onClick={acceptConversation}>
                            <UserCheckIcon />
                            <span className="hidden lg:inline">{t('support.chat_conversations.accept')}</span>
                        </Button>
                    ) : null}
                    {canManage && canReply && isLive && !isAssignedToAnotherAgent ? (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={openCloseDialog}
                            aria-label={t('support.chat_conversations.close')}
                            title={t('support.chat_conversations.close')}
                            className="max-lg:size-8 max-lg:p-0"
                        >
                            <LockKeyholeIcon />
                            <span className="hidden lg:inline">{t('support.chat_conversations.close')}</span>
                        </Button>
                    ) : null}
                </div>
            </header>
            <div className="relative min-h-0 flex-1 overflow-hidden">
                <div
                    ref={messagesContainerRef}
                    onScroll={(event) => {
                        const container = event.currentTarget;
                        const distanceFromBottom =
                            container.scrollHeight - container.scrollTop - container.clientHeight;
                        const isNearBottom = distanceFromBottom <= 80;

                        wasNearBottomRef.current = isNearBottom;
                        setShowScrollToBottom(!isNearBottom);
                    }}
                    className="absolute inset-0 space-y-4 overflow-y-auto overflow-x-hidden bg-muted/10 p-4 sm:p-6"
                >
                    {conversation.messages.length === 0 ? (
                        <div className="flex h-full flex-col items-center justify-center text-center">
                            <p className="text-sm font-medium text-foreground">
                                {t('support.chat_conversations.empty_conversation_title')}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {t('support.chat_conversations.empty_conversation_description')}
                            </p>
                        </div>
                    ) : (
                        conversation.messages.map((message, index) => {
                            const isAgent = message.sender_type === 'agent';
                            const previous = conversation.messages[index - 1];
                            const showDay = !previous || dateKey(previous.created_at) !== dateKey(message.created_at);
                            const showLastRead = lastReadId !== null && previous?.id === lastReadId && !isAgent;
                            return (
                                <Fragment key={message.id}>
                                    {showDay ? <Divider label={formatDayLabel(message.created_at, locale, t)} /> : null}
                                    {showLastRead ? <Divider label="Last read" tone="primary" /> : null}
                                    <div
                                        className={cn(
                                            'flex min-w-0 items-end gap-2',
                                            isAgent ? 'justify-end' : 'justify-start',
                                        )}
                                    >
                                        {!isAgent ? (
                                            <Avatar
                                                name={conversation.user?.name ?? t('support.chat_conversations.guest')}
                                                small
                                            />
                                        ) : null}
                                        <div
                                            className={cn(
                                                'flex min-w-0 max-w-[82%] flex-col sm:max-w-[70%]',
                                                isAgent ? 'items-end' : 'items-start',
                                            )}
                                        >
                                            <div
                                                className={cn(
                                                    'max-w-full rounded-xl px-3.5 py-2.5 text-xs leading-relaxed',
                                                    'whitespace-pre-wrap break-words',
                                                    isAgent
                                                        ? 'rounded-br-sm bg-primary text-primary-foreground'
                                                        : 'rounded-bl-sm bg-muted text-foreground',
                                                )}
                                            >
                                                {message.attachment_url ? (
                                                    <img
                                                        src={message.attachment_url}
                                                        alt={t('support.chat_conversations.attachment')}
                                                        className={cn(
                                                            'max-h-80 max-w-full rounded-md object-contain',
                                                            message.message && 'mb-2',
                                                        )}
                                                    />
                                                ) : null}
                                                {message.message ||
                                                    (!message.attachment_url &&
                                                        t('support.chat_conversations.attachment'))}
                                            </div>
                                            <div className="mt-1 flex w-fit flex-nowrap items-center justify-end gap-1 whitespace-nowrap">
                                                <time
                                                    dateTime={message.created_at}
                                                    className="text-[10px] leading-none whitespace-nowrap text-muted-foreground"
                                                >
                                                    {formatDateTime(message.created_at)}
                                                </time>
                                                {isAgent ? <MessageStatusIcon status="sent" /> : null}
                                            </div>
                                        </div>
                                    </div>
                                </Fragment>
                            );
                        })
                    )}
                    {conversationPending.map((pending) => (
                        <div key={pending.id} className="flex min-w-0 items-end justify-end gap-2">
                            <div className="flex min-w-0 max-w-[82%] flex-col items-end sm:max-w-[70%]">
                                <div className="max-w-full rounded-xl rounded-br-sm bg-primary px-3.5 py-2.5 text-xs leading-relaxed whitespace-pre-wrap text-primary-foreground [overflow-wrap:anywhere]">
                                    {pending.text}
                                </div>

                                <div className="mt-1 flex w-fit flex-nowrap items-center justify-end gap-1 whitespace-nowrap">
                                    <time
                                        dateTime={pending.created_at}
                                        className="text-[10px] leading-none whitespace-nowrap text-muted-foreground"
                                    >
                                        {formatDateTime(pending.created_at)}
                                    </time>
                                    <MessageStatusIcon status={pending.status} onRetry={() => retryMessage(pending)} />
                                </div>
                            </div>
                        </div>
                    ))}
                </div>
                {showScrollToBottom ? (
                    <Button
                        type="button"
                        size="icon"
                        className="absolute right-4 bottom-4 z-10 rounded-full shadow-md"
                        onClick={scrollToLatestMessage}
                    >
                        <ArrowDownIcon />
                    </Button>
                ) : null}
            </div>
            {acceptForm.errors.conversation ? (
                <p className="border-t border-border px-4 py-2 text-xs text-danger" role="alert">
                    {acceptForm.errors.conversation}
                </p>
            ) : null}
            {isLive && isAssignedToAnotherAgent ? (
                <p className="border-t border-border bg-muted/30 px-4 py-3 text-center text-xs text-muted-foreground">
                    {t('support.chat_conversations.already_chatting')}
                </p>
            ) : canReply && isLive ? (
                <form onSubmit={submit} className="relative border-t border-border p-3 sm:p-4">
                    {quickReplyPanelOpen ? (
                        <div className="absolute inset-x-0 bottom-full z-20 flex max-h-[45vh] flex-col overflow-hidden border-t border-border bg-background shadow-[0_-8px_24px_rgba(0,0,0,0.12)]">
                            <div className="flex shrink-0 items-center justify-between border-b border-border bg-background px-3 py-2">
                                <h3
                                    className={cn(
                                        'font-normal',
                                        locale === 'my'
                                            ? 'pt-2 pb-1 text-[11px] leading-[4]!'
                                            : 'text-[13px] leading-normal',
                                    )}
                                >
                                    {t('support.quick_replies.panel_title')}
                                </h3>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="size-7 shrink-0"
                                    aria-label={t('common.close')}
                                    onClick={() => setQuickReplyPanelDismissed(true)}
                                >
                                    <XIcon />
                                </Button>
                            </div>
                            <div className="min-h-0 flex-1 space-y-1 overflow-y-auto p-2">
                                {filteredQuickReplies.map((reply) => {
                                    const expanded = expandedQuickReplyId === reply.id;

                                    return (
                                        <div
                                            key={reply.id}
                                            className="flex min-w-0 items-start gap-1 rounded-md hover:bg-muted/50"
                                        >
                                            <button
                                                type="button"
                                                onMouseDown={(event) => event.preventDefault()}
                                                onClick={() => selectQuickReply(reply)}
                                                className="min-w-0 flex-1 p-2 text-left"
                                            >
                                                <span className="block truncate text-[13px] font-normal leading-[1.8]">
                                                    /{reply.keyword}
                                                </span>
                                                <span
                                                    className={cn(
                                                        'mt-1 block whitespace-pre-wrap break-words text-[11px] leading-[1.9] text-muted-foreground',
                                                        !expanded && 'line-clamp-2',
                                                    )}
                                                >
                                                    {localizedReply(reply, quickReplyLanguage)}
                                                </span>
                                            </button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="mt-1 size-7 shrink-0"
                                                aria-label={reply.keyword}
                                                aria-expanded={expanded}
                                                onMouseDown={(event) => event.preventDefault()}
                                                onClick={() => setExpandedQuickReplyId(expanded ? null : reply.id)}
                                            >
                                                <ChevronDownIcon
                                                    className={cn('transition-transform', expanded && 'rotate-180')}
                                                />
                                            </Button>
                                        </div>
                                    );
                                })}
                                {filteredQuickReplies.length === 0 ? (
                                    <p className="px-2 py-4 text-center text-xs text-muted-foreground">
                                        {quickReplies.length === 0
                                            ? t('support.quick_replies.panel_empty')
                                            : t('support.quick_replies.no_matching_replies')}
                                    </p>
                                ) : null}
                            </div>
                        </div>
                    ) : null}
                    <div className="flex items-end gap-2 rounded-lg border border-border bg-background p-2 focus-within:ring-2 focus-within:ring-ring/30">
                        <Textarea
                            ref={composerInputRef}
                            value={form.data.message}
                            rows={1}
                            maxLength={2000}
                            onChange={(event) => {
                                form.setData('message', event.target.value);
                                form.clearErrors('message');
                                setSendFailed(false);
                                setQuickReplyPanelDismissed(false);
                            }}
                            onKeyDown={handleComposerKeyDown}
                            placeholder={t('support.chat_conversations.type_message')}
                            className="max-h-[120px] min-h-8 flex-1 resize-none border-0 bg-transparent px-1 py-1.5 shadow-none focus-visible:ring-0"
                        />
                        <Button type="submit" size="sm" disabled={quickReplyPanelOpen || !form.data.message.trim()}>
                            <SendIcon />{' '}
                            {form.processing
                                ? t('support.chat_conversations.sending')
                                : t('support.chat_conversations.send')}
                        </Button>
                    </div>
                    {sendFailed || form.errors.message ? (
                        <div className="mt-2 flex items-center justify-between gap-3 text-xs text-danger" role="alert">
                            <span>{t('support.chat_conversations.failed_to_send')}</span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={sendMessage}
                                disabled={form.processing}
                            >
                                {t('support.chat_conversations.retry')}
                            </Button>
                        </div>
                    ) : null}
                    <p className="mt-1 text-right text-[10px] text-muted-foreground">{form.data.message.length}/2000</p>
                </form>
            ) : !isLive ? (
                <p className="border-t border-border bg-muted/30 px-4 py-3 text-center text-xs text-muted-foreground">
                    {t(
                        conversation.status === 'waiting_agent'
                            ? 'support.chat_conversations.accept_to_reply'
                            : 'support.chat_conversations.in_chat_flow',
                    )}
                </p>
            ) : null}
            <Dialog open={closeDialogOpen} onOpenChange={setCloseDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('support.chat_conversations.close')}</DialogTitle>
                        <DialogDescription>
                            {t('support.chat_conversations.close_description').replace(':id', String(conversation.id))}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={closeConversation} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="closing-language">{t('support.quick_replies.language')}</Label>
                            <Select value={closingLanguage} onValueChange={selectClosingLanguage}>
                                <SelectTrigger id="closing-language">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="en">{t('support.quick_replies.english')}</SelectItem>
                                    <SelectItem value="my">{t('support.quick_replies.myanmar')}</SelectItem>
                                    <SelectItem value="zh">{t('support.quick_replies.chinese')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="closing-message">{t('support.chat_conversations.final_message')}</Label>
                            <Textarea
                                value={closeForm.data.message}
                                maxLength={2000}
                                onChange={(event) => {
                                    closeForm.setData('message', event.target.value);
                                    closeForm.clearErrors('message');
                                }}
                                aria-invalid={Boolean(closeForm.errors.message)}
                                required
                            />
                            {closeForm.errors.message ? (
                                <p className="text-xs text-danger" role="alert">
                                    {closeForm.errors.message}
                                </p>
                            ) : null}
                            {closeForm.errors.conversation ? (
                                <p className="text-xs text-danger" role="alert">
                                    {closeForm.errors.conversation}
                                </p>
                            ) : null}
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={closeForm.processing}
                                onClick={() => setCloseDialogOpen(false)}
                            >
                                {t('support.chat_conversations.cancel')}
                            </Button>
                            <Button type="submit" disabled={closeForm.processing || !closeForm.data.message.trim()}>
                                <LockKeyholeIcon />
                                {closeForm.processing
                                    ? t('support.chat_conversations.closing')
                                    : t('support.chat_conversations.send_and_close')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </main>
    );
}
