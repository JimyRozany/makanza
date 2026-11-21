'use client';

import { useQuery } from '@tanstack/react-query';
import { listRentals, type Role } from '@/lib/api/phase5';
import { useT } from './i18n';
import { Contracts } from './Contracts';
import { Card, QueryState, StatusBadge } from './ui';

export function Rentals({ role }: { role: Role }) {
  const { t } = useT();
  const q = useQuery({ queryKey: ['rentals', role], queryFn: () => listRentals(role) });
  return (
    <QueryState loading={q.isLoading} error={q.error} empty={!q.data?.data.length} onRetry={() => void q.refetch()}>
      <ul className="space-y-3">
        {q.data?.data.map((r) => (
          <Card key={r.id}>
            <div className="flex items-center justify-between"><span className="font-medium">{r.listing?.title ?? '—'}</span><StatusBadge status={r.status} /></div>
            <p className="text-sm text-zinc-600 dark:text-zinc-400">{r.start_date} → {r.end_date}</p>
            <p className="text-sm">{t('price')}: {r.price.amount} {r.price.currency} / {r.rental_period}</p>
            <p className="text-sm">{role === 'landlord' ? `${t('student')}: ${r.student?.name ?? '—'}` : `${t('owner')}: ${r.owner?.name ?? '—'}`}</p>
            <Contracts role={role} rentalId={r.id} />
          </Card>
        ))}
      </ul>
    </QueryState>
  );
}
