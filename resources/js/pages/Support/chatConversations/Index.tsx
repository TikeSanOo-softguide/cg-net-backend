import { Head, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { ChatCustomer } from './NewChatDialog';
import { useCan } from '@/hooks/useCan';
import { PageContent } from '@/components/PageContent';
import { PageHeader } from '@/components/PageHeader';
import { useTranslation } from '@/hooks/useTranslation';
import { cn } from '@/lib/utils';
import { ConversationList } from './ConversationList';
import { ConversationThread } from './ConversationThread';
import { NewChatDialog } from './NewChatDialog';
import { QuickRepliesPanel } from './QuickRepliesPanel';
import type { ChatFilters, Conversation, ConversationSummary, QuickReply } from './types';

type IndexProps = {
    conversations: ConversationSummary[];
    totalConversationCount: number;
    selectedConversation: Conversation | null;
    quickReplies: QuickReply[];
    quickReplyCategories: string[];
    filters: ChatFilters;
};

export default function Index({
    conversations,
    totalConversationCount,
    selectedConversation,
    quickReplies,
    quickReplyCategories,
    filters,
}: IndexProps) {
    const { t } = useTranslation();
    const can = useCan();
    const canReply = can('support.create');
    const canManage = can('support.update');
    const showQuickReplies = canReply;
    const [message, setMessage] = useState('');
    const clearInsertedMessage = useCallback(() => setMessage(''), []);
    const [newChatOpen, setNewChatOpen] = useState(false);
    const [chatCustomers, setChatCustomers] = useState<ChatCustomer[]>([]);
    const [chatCustomersLoading, setChatCustomersLoading] = useState(canReply);
    const [chatCustomersFailed, setChatCustomersFailed] = useState(false);
    const markingReadConversationIds = useRef(new Set<number>());

    useEffect(() => {
        if (!canReply) return;

        const controller = new AbortController();
        const loadCustomers = async () => {
            try {
                const response = await fetch('/support/conversations/customers/search?search=', {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });

                if (!response.ok) {
                    throw new Error(`Customer list request failed with status ${response.status}`);
                }

                const result = (await response.json()) as { customers: ChatCustomer[] };
                setChatCustomers(result.customers);
            } catch (error) {
                if (error instanceof DOMException && error.name === 'AbortError') return;

                setChatCustomersFailed(true);
            } finally {
                if (!controller.signal.aborted) {
                    setChatCustomersLoading(false);
                }
            }
        };

        void loadCustomers();

        return () => controller.abort();
    }, [canReply]);

    useEffect(() => {
        if (
            !selectedConversation?.notification_unread ||
            !selectedConversation.notification_reference_id ||
            markingReadConversationIds.current.has(selectedConversation.notification_reference_id)
        ) {
            return;
        }

        const conversationId = selectedConversation.notification_reference_id;
        markingReadConversationIds.current.add(conversationId);
        router.put(
            `/dashboard/notifications/reference/chat_conversation/${conversationId}/read`,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                onFinish: () => markingReadConversationIds.current.delete(conversationId),
            },
        );
    }, [selectedConversation?.notification_reference_id, selectedConversation?.notification_unread]);

    useEffect(() => {
        if (!selectedConversation) return;

        const interval = window.setInterval(() => {
            if (document.visibilityState !== 'visible') return;

            router.get(
                '/support/conversations',
                {
                    conversation: selectedConversation.id,
                    search: filters.search,
                    status: filters.status,
                },
                {
                    only: ['selectedConversation'],
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        }, 5000);

        return () => window.clearInterval(interval);
    }, [selectedConversation?.id, filters.search, filters.status]);

    return (
        <>
            <Head
                title={`${t('support.chat_conversations.app_name')} | ${t('support.chat_conversations.page_title')}`}
            />
            <PageContent className="h-full min-h-0 gap-3 overflow-hidden">
                <PageHeader />
                <div
                    className={cn(
                        'grid min-h-0 flex-1 overflow-hidden rounded-lg border border-border bg-background shadow-sm lg:grid-rows-none',
                        // mobile rows
                        'grid-rows-[auto_minmax(0,1fr)]',
                        // desktop columns
                        showQuickReplies
                            ? 'lg:grid-cols-[minmax(12rem,0.8fr)_minmax(0,2fr)_minmax(14rem,1fr)]'
                            : 'lg:grid-cols-[minmax(12rem,0.8fr)_minmax(0,2fr)]',
                    )}
                >
                    <ConversationList
                        conversations={conversations}
                        totalConversationCount={totalConversationCount}
                        filters={filters}
                        selectedId={selectedConversation?.id}
                        canCreate={canReply}
                        onCreate={() => setNewChatOpen(true)}
                    />
                    <ConversationThread
                        conversation={selectedConversation}
                        insertedMessage={message}
                        onInsertedMessageConsumed={clearInsertedMessage}
                        canReply={canReply}
                        canManage={canManage}
                        quickReplies={quickReplies}
                    />
                    {showQuickReplies ? (
                        <div className="hidden lg:contents">
                            <QuickRepliesPanel
                                quickReplies={quickReplies}
                                categories={quickReplyCategories}
                                conversation={selectedConversation}
                                onUse={setMessage}
                            />
                        </div>
                    ) : null}
                </div>
            </PageContent>
            <NewChatDialog
                open={newChatOpen}
                onOpenChange={setNewChatOpen}
                customers={chatCustomers}
                customersLoading={chatCustomersLoading}
                customersFailed={chatCustomersFailed}
            />
        </>
    );
}
