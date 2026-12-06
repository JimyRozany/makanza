'use client';

import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState } from 'react';
import {
  listConversations, listMessages, markConversationRead, MESSAGE_MAX_LENGTH, sendMessage,
  type ConversationItem,
} from '@/lib/api/messaging';
import { useT } from './i18n';
import { btn, errMsg, field, QueryState } from './ui';

const POLL_MS = 20_000;

function Thread({ conversation }: { conversation: ConversationItem }) {
  const { t, lang } = useT();
  const qc = useQueryClient();
  const [body, setBody] = useState('');
  const markedFor = useRef<number | null>(null);

  const q = useInfiniteQuery({
    queryKey: ['messages', conversation.id],
    queryFn: ({ pageParam }) => listMessages(conversation.id, pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.meta.next_cursor,
    refetchInterval: POLL_MS,
  });
  // The API returns newest first; render oldest at the top.
  const messages = (q.data?.pages.flatMap((p) => p.data) ?? []).slice().reverse();
  const newestIncoming = q.data?.pages[0]?.data.find((m) => !m.is_mine)?.id ?? null;

  const refreshLists = () => {
    void qc.invalidateQueries({ queryKey: ['messages', conversation.id] });
    void qc.invalidateQueries({ queryKey: ['conversations'] });
  };
  const read = useMutation({
    mutationFn: () => markConversationRead(conversation.id),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['conversations'] }),
  });
  const send = useMutation({
    mutationFn: (text: string) => sendMessage(conversation.id, text),
    onSuccess: () => { setBody(''); refreshLists(); },
  });

  const { mutate: markRead } = read;
  useEffect(() => {
    if (newestIncoming !== null && conversation.unread_count > 0 && markedFor.current !== newestIncoming) {
      markedFor.current = newestIncoming;
      markRead();
    }
  }, [newestIncoming, conversation.unread_count, markRead]);

  const trimmed = body.trim();
  return (
    <div className="flex flex-col gap-3">
      <QueryState loading={q.isLoading} error={q.error} empty={!messages.length} onRetry={() => void q.refetch()}>
        {q.hasNextPage && (
          <button type="button" className="text-xs underline" disabled={q.isFetchingNextPage} onClick={() => void q.fetchNextPage()}>
            {t('loadOlder')}
          </button>
        )}
        <ul className="flex max-h-96 flex-col gap-2 overflow-y-auto" aria-live="polite">
          {messages.map((m) => (
            <li key={m.id} className={`max-w-[85%] rounded-lg p-2 text-sm ${m.is_mine ? 'self-end bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'self-start bg-zinc-100 dark:bg-zinc-800'}`}>
              {/* Rendered as text (React escapes); never as HTML. */}
              <p className="whitespace-pre-wrap break-words">{m.body}</p>
              <p className="mt-1 text-[10px] opacity-70">{new Date(m.created_at).toLocaleString(lang)}</p>
            </li>
          ))}
        </ul>
      </QueryState>
      <form
        className="flex gap-2"
        onSubmit={(e) => { e.preventDefault(); if (trimmed && !send.isPending) send.mutate(trimmed); }}
      >
        <textarea
          aria-label={t('typeMessage')} placeholder={t('typeMessage')} rows={2} maxLength={MESSAGE_MAX_LENGTH}
          className={`${field} flex-1`} value={body} onChange={(e) => setBody(e.target.value)}
        />
        <button type="submit" className={btn} disabled={send.isPending || !trimmed}>{t('send')}</button>
      </form>
      {send.error && <p role="alert" className="text-sm text-red-700">{errMsg(send.error, t('error'))}</p>}
    </div>
  );
}

/** Shared by students and owners; the API only returns conversations the user participates in. */
export function Conversations() {
  const { t } = useT();
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const q = useQuery({ queryKey: ['conversations'], queryFn: listConversations, refetchInterval: POLL_MS });
  const items = q.data?.data ?? [];
  const selected = items.find((c) => c.id === selectedId) ?? null;

  return (
    <div className="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
      <QueryState loading={q.isLoading} error={q.error} empty={!items.length} onRetry={() => void q.refetch()}>
        <ul className="space-y-2">
          {items.map((c) => (
            <li key={c.id}>
              <button
                type="button" onClick={() => setSelectedId(c.id)} aria-current={c.id === selectedId ? 'true' : undefined}
                className={`w-full rounded-lg border p-3 text-start dark:border-zinc-800 ${c.id === selectedId ? 'border-zinc-900 dark:border-zinc-100' : 'border-zinc-200'}`}
              >
                <span className="flex items-center justify-between gap-2">
                  <span className="truncate font-medium">{c.counterpart?.name ?? '—'}</span>
                  {c.unread_count > 0 && (
                    <span className="rounded-full bg-red-600 px-2 text-xs text-white" aria-label={`${c.unread_count} ${t('unread')}`}>{c.unread_count}</span>
                  )}
                </span>
                {c.listing && <span className="block truncate text-xs text-zinc-500">{c.listing.title}</span>}
                {c.last_message && <span className="block truncate text-xs text-zinc-500">{c.last_message.body}</span>}
              </button>
            </li>
          ))}
        </ul>
      </QueryState>
      <div>
        {selected ? <Thread key={selected.id} conversation={selected} /> : items.length > 0 && (
          <p className="text-sm text-zinc-500">{t('selectConversation')}</p>
        )}
      </div>
    </div>
  );
}
