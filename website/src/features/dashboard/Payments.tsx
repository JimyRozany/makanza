'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { confirmPayment, listPayments, reportPaid, type PaymentItem, type Role } from '@/lib/api/phase5';
import { useT } from './i18n';
import { RefundRequest } from './Refunds';
import { btn, Card, errMsg, field, QueryState, StatusBadge } from './ui';

function Row({ p, role }: { p: PaymentItem; role: Role }) {
  const { t } = useT();
  const qc = useQueryClient();
  const [method, setMethod] = useState('cash');
  const m = useMutation({
    mutationFn: () => (role === 'tenant' ? reportPaid(p.id, method) : confirmPayment(p.id)),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['payments', role] }),
  });
  const canReport = role === 'tenant' && ['due', 'overdue'].includes(p.status);
  const canConfirm = role === 'landlord' && ['due', 'overdue', 'pending_confirmation'].includes(p.status);
  return (
    <Card>
      <div className="flex items-center justify-between">
        <span className="font-medium">{p.amount.amount} {p.amount.currency}</span><StatusBadge status={p.status} />
      </div>
      <p className="text-sm text-zinc-600 dark:text-zinc-400">{t('due')}: {p.period.due_date} ({p.period.start} → {p.period.end})</p>
      {(canReport || canConfirm) && (
        <div className="mt-2 flex items-center gap-2">
          {canReport && (
            <select aria-label={t('method')} className={field} value={method} onChange={(e) => setMethod(e.target.value)}>
              <option value="cash">{t('cash')}</option><option value="bank_transfer">{t('bank')}</option>
            </select>
          )}
          <button className={btn} disabled={m.isPending} onClick={() => m.mutate()}>{canReport ? t('reportPaid') : t('confirm')}</button>
        </div>
      )}
      {role === 'tenant' && p.status === 'paid' && p.collected_via_platform && <RefundRequest paymentId={p.id} />}
      {m.isError && <p role="alert" className="mt-2 text-sm text-red-700">{errMsg(m.error, t('error'))}</p>}
    </Card>
  );
}

export function Payments({ role }: { role: Role }) {
  const q = useQuery({ queryKey: ['payments', role], queryFn: () => listPayments(role) });
  return (
    <QueryState loading={q.isLoading} error={q.error} empty={!q.data?.data.length} onRetry={() => void q.refetch()}>
      <ul className="space-y-3">{q.data?.data.map((p) => <Row key={p.id} p={p} role={role} />)}</ul>
    </QueryState>
  );
}
