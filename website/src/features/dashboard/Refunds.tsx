'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { listRefunds, requestRefund } from '@/lib/api/phase5';
import { useT } from './i18n';
import { btn, Card, errMsg, field, QueryState, StatusBadge } from './ui';

export function RefundRequest({ paymentId }: { paymentId: number }) {
  const { t } = useT();
  const qc = useQueryClient();
  const [amount, setAmount] = useState('');
  const [reason, setReason] = useState('');
  const m = useMutation({
    mutationFn: () => requestRefund(paymentId, amount, reason),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['refunds'] }),
  });
  return (
    <form className="mt-2 flex flex-wrap items-end gap-2" onSubmit={(e) => { e.preventDefault(); m.mutate(); }}>
      <input required inputMode="decimal" pattern="\d+(\.\d{1,2})?" placeholder={t('amount')} aria-label={t('amount')} className={`${field} w-24`} value={amount} onChange={(e) => setAmount(e.target.value)} />
      <input required maxLength={500} placeholder={t('reason')} aria-label={t('reason')} className={`${field} flex-1`} value={reason} onChange={(e) => setReason(e.target.value)} />
      <button className={btn} disabled={m.isPending || m.isSuccess}>{m.isSuccess ? t('saved') : t('requestRefund')}</button>
      {m.isError && <p role="alert" className="w-full text-sm text-red-700">{errMsg(m.error, t('error'))}</p>}
    </form>
  );
}

export function Refunds() {
  const q = useQuery({ queryKey: ['refunds'], queryFn: listRefunds });
  return (
    <QueryState loading={q.isLoading} error={q.error} empty={!q.data?.data.length} onRetry={() => void q.refetch()}>
      <ul className="space-y-3">
        {q.data?.data.map((r) => (
          <Card key={r.id}>
            <div className="flex items-center justify-between"><span className="font-medium">{r.amount.amount} {r.amount.currency}</span><StatusBadge status={r.status} /></div>
            <p className="text-sm">{r.reason}</p>
            {r.decision_note && <p className="text-sm text-zinc-500">{r.decision_note}</p>}
          </Card>
        ))}
      </ul>
    </QueryState>
  );
}
