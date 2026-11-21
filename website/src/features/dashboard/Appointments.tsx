'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { appointmentAction, listAppointments, type AppointmentItem, type Role } from '@/lib/api/phase5';
import { useT } from './i18n';
import { btn, btnGhost, Card, errMsg, QueryState, StatusBadge } from './ui';

function Row({ a, role }: { a: AppointmentItem; role: Role }) {
  const { t } = useT();
  const qc = useQueryClient();
  const m = useMutation({
    mutationFn: (x: 'confirm' | 'cancel' | 'complete' | 'no-show') => appointmentAction(role, a.id, x),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['appointments', role] }),
  });
  return (
    <Card>
      <div className="flex items-center justify-between gap-2">
        <span className="font-medium">{a.listing?.title ?? '—'}</span><StatusBadge status={a.status} />
      </div>
      <p className="text-sm text-zinc-600 dark:text-zinc-400">{new Date(a.starts_at).toLocaleString()} → {new Date(a.ends_at).toLocaleTimeString()}</p>
      {role === 'landlord' && a.tenant && <p className="text-sm">{t('student')}: {a.tenant.name}</p>}
      {a.note && <p className="text-sm">{a.note}</p>}
      <div className="mt-2 flex flex-wrap gap-2">
        {a.status === 'proposed' && <button className={btn} disabled={m.isPending} onClick={() => m.mutate('confirm')}>{t('accept')}</button>}
        {['proposed', 'confirmed'].includes(a.status) && <button className={btnGhost} disabled={m.isPending} onClick={() => m.mutate('cancel')}>{t('cancel')}</button>}
        {role === 'landlord' && a.status === 'confirmed' && (<>
          <button className={btn} disabled={m.isPending} onClick={() => m.mutate('complete')}>{t('complete2')}</button>
          <button className={btnGhost} disabled={m.isPending} onClick={() => m.mutate('no-show')}>{t('noShow')}</button>
        </>)}
      </div>
      {m.isError && <p role="alert" className="mt-2 text-sm text-red-700">{errMsg(m.error, t('error'))}</p>}
    </Card>
  );
}

export function Appointments({ role }: { role: Role }) {
  const q = useQuery({ queryKey: ['appointments', role], queryFn: () => listAppointments(role) });
  return (
    <QueryState loading={q.isLoading} error={q.error} empty={!q.data?.data.length} onRetry={() => void q.refetch()}>
      <ul className="space-y-3">{q.data?.data.map((a) => <Row key={a.id} a={a} role={role} />)}</ul>
    </QueryState>
  );
}
