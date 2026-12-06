'use client';

import Link from 'next/link';
import type { ReactNode } from 'react';
import { ApiClientError } from '@/lib/api/client';
import { useT } from './i18n';

const tone: Record<string, string> = {
  pending: 'bg-amber-100 text-amber-900', accepted: 'bg-blue-100 text-blue-900', completed: 'bg-green-100 text-green-900',
  in_progress: 'bg-blue-100 text-blue-900', resolved: 'bg-green-100 text-green-900', open: 'bg-amber-100 text-amber-900', closed: 'bg-zinc-200 text-zinc-800',
  active: 'bg-green-100 text-green-900', paid: 'bg-green-100 text-green-900', due: 'bg-amber-100 text-amber-900',
  pending_confirmation: 'bg-blue-100 text-blue-900', overdue: 'bg-red-100 text-red-900', rejected: 'bg-red-100 text-red-900',
  cancelled: 'bg-zinc-200 text-zinc-800', ended: 'bg-zinc-200 text-zinc-800',
};

export const StatusBadge = ({ status }: { status: string }) => (
  <span className={`rounded px-2 py-0.5 text-xs font-medium ${tone[status] ?? 'bg-zinc-100 text-zinc-800'}`}>{status}</span>
);

export const errMsg = (e: unknown, fallback: string) =>
  e instanceof ApiClientError ? e.errors ? Object.values(e.errors)[0]?.[0] ?? e.message : e.message : fallback;

export function QueryState({ loading, error, empty, onRetry, children }: {
  loading: boolean; error: unknown; empty: boolean; onRetry: () => void; children: ReactNode;
}) {
  const { t } = useT();
  if (loading) return <p role="status" className="text-sm text-zinc-500">{t('loading')}</p>;
  if (error)
    return (
      <p role="alert" className="text-sm text-red-700">
        {errMsg(error, t('error'))}{' '}
        <button type="button" onClick={onRetry} className="underline">{t('retry')}</button>
      </p>
    );
  if (empty) return <p className="text-sm text-zinc-500">{t('empty')}</p>;
  return <>{children}</>;
}

export const Card = ({ children }: { children: ReactNode }) => (
  <li className="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">{children}</li>
);

export const btn = 'rounded bg-zinc-900 px-3 py-1.5 text-sm text-white disabled:opacity-50 dark:bg-zinc-100 dark:text-zinc-900';
export const btnGhost = 'rounded border border-zinc-300 px-3 py-1.5 text-sm disabled:opacity-50 dark:border-zinc-700';
export const field = 'rounded border border-zinc-300 bg-transparent px-2 py-1 text-sm dark:border-zinc-700';

export function SubNav({ role, current }: { role: 'tenant' | 'landlord'; current: string }) {
  const { t } = useT();
  const items = role === 'tenant'
    ? [['', 'overview'], ['bookings', 'bookings'], ['rentals', 'rentals'], ['maintenance', 'maintenance'], ['support', 'support'], ['viewings', 'viewings'], ['payments', 'payments'], ['refunds', 'refunds'], ['favorites', 'favorites'], ['notifications', 'notifications'], ['conversations', 'conversations']]
    : [['', 'overview'], ['bookings', 'bookings'], ['rentals', 'rentals'], ['maintenance', 'maintenance'], ['support', 'support'], ['viewings', 'viewings'], ['payments', 'payments'], ['notifications', 'notifications'], ['conversations', 'conversations']];
  return (
    <nav className="mb-4 flex flex-wrap gap-3 text-sm" aria-label="Dashboard">
      {items.map(([path, key]) => (
        <Link key={key} href={`/${role}${path ? `/${path}` : ''}`}
          aria-current={current === path ? 'page' : undefined}
          className={current === path ? 'font-semibold underline' : 'text-zinc-600 dark:text-zinc-400'}>
          {t(key as never)}
        </Link>
      ))}
    </nav>
  );
}
