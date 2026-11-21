'use client';

import { useQuery } from '@tanstack/react-query';
import { getDashboard, type Role } from '@/lib/api/phase5';
import { Card, QueryState } from './ui';

function flat(v: unknown, prefix = ''): [string, string][] {
  if (v === null || v === undefined) return [];
  if (typeof v !== 'object') return [[prefix, String(v)]];
  return Object.entries(v as Record<string, unknown>).flatMap(([k, x]) => flat(x, prefix ? `${prefix} · ${k}` : k));
}

export function Overview({ role }: { role: Role }) {
  const q = useQuery({ queryKey: ['dashboard', role], queryFn: () => getDashboard(role) });
  const rows = flat(q.data?.data).filter(([, v]) => v !== '0');
  return (
    <QueryState loading={q.isLoading} error={q.error} empty={!rows.length} onRetry={() => void q.refetch()}>
      <ul className="grid gap-3 sm:grid-cols-2">{rows.map(([k, v]) => <Card key={k}><p className="text-xs text-zinc-500">{k}</p><p className="text-lg font-semibold">{v}</p></Card>)}</ul>
    </QueryState>
  );
}
