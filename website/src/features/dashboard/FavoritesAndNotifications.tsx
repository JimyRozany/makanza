'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import Link from 'next/link';
import { listFavorites, listNotifications, markAllNotificationsRead, markNotificationRead, removeFavorite } from '@/lib/api/phase5';
import { useT } from './i18n';
import { btnGhost, Card, QueryState } from './ui';

export function Favorites() {
  const { t, lang } = useT();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['favorites'], queryFn: listFavorites });
  const rm = useMutation({ mutationFn: removeFavorite, onSuccess: () => void qc.invalidateQueries({ queryKey: ['favorites'] }) });
  return (
    <QueryState loading={q.isLoading} error={q.error} empty={!q.data?.data.length} onRetry={() => void q.refetch()}>
      <ul className="space-y-3">
        {q.data?.data.map((f) => (
          <Card key={f.id}>
            <div className="flex items-center justify-between gap-2">
              {f.listing && f.available ? <Link className="font-medium underline" href={`/${lang}/listings/${f.listing.slug}`}>{f.listing.title}</Link>
                : <span className="text-zinc-500">{f.listing?.title ?? '—'} · {t('unavailable')}</span>}
              <button className={btnGhost} disabled={rm.isPending} onClick={() => rm.mutate(f.listing_id)}>{t('save2')}</button>
            </div>
          </Card>
        ))}
      </ul>
    </QueryState>
  );
}

export function Notifications() {
  const { t } = useT();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['notifications'], queryFn: listNotifications });
  const refresh = () => void qc.invalidateQueries({ queryKey: ['notifications'] });
  const one = useMutation({ mutationFn: markNotificationRead, onSuccess: refresh });
  const all = useMutation({ mutationFn: markAllNotificationsRead, onSuccess: refresh });
  return (
    <QueryState loading={q.isLoading} error={q.error} empty={!q.data?.data.length} onRetry={() => void q.refetch()}>
      <div className="mb-3 flex items-center justify-between text-sm">
        <span>{q.data?.meta.unread_count ?? 0} {t('unread')}</span>
        <button className={btnGhost} disabled={all.isPending || !q.data?.meta.unread_count} onClick={() => all.mutate()}>{t('markAllRead')}</button>
      </div>
      <ul className="space-y-3">
        {q.data?.data.map((n) => (
          <Card key={n.id}>
            <p className={n.read_at ? 'text-zinc-500' : 'font-semibold'}>{n.title}</p>
            <p className="text-sm">{n.body}</p>
            {!n.read_at && <button className="mt-1 text-xs underline" disabled={one.isPending} onClick={() => one.mutate(n.id)}>✓</button>}
          </Card>
        ))}
      </ul>
    </QueryState>
  );
}
