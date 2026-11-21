'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { cancelTenantBooking, completeBooking, landlordBookingAction, listBookings, type BookingItem, type Role } from '@/lib/api/phase5';
import { ProposeViewing } from './ProposeViewing';
import { useT } from './i18n';
import { btn, btnGhost, Card, errMsg, field, QueryState, StatusBadge } from './ui';

function CompleteForm({ booking, onDone }: { booking: BookingItem; onDone: () => void }) {
  const { t } = useT();
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const m = useMutation({ mutationFn: () => completeBooking(booking.id, start, end), onSuccess: onDone });
  return (
    <form className="mt-2 flex flex-wrap items-end gap-2" onSubmit={(e) => { e.preventDefault(); m.mutate(); }}>
      <label className="text-xs">{t('startDate')}<input required type="date" className={`${field} block`} value={start} onChange={(e) => setStart(e.target.value)} /></label>
      <label className="text-xs">{t('endDate')}<input required type="date" className={`${field} block`} value={end} onChange={(e) => setEnd(e.target.value)} /></label>
      <button className={btn} disabled={m.isPending}>{t('complete')}</button>
      {m.isError && <p role="alert" className="w-full text-sm text-red-700">{errMsg(m.error, t('error'))}</p>}
    </form>
  );
}

function Row({ b, role }: { b: BookingItem; role: Role }) {
  const { t } = useT();
  const qc = useQueryClient();
  const refresh = () => { void qc.invalidateQueries({ queryKey: ['bookings', role] }); void qc.invalidateQueries({ queryKey: ['rentals', role] }); };
  const act = useMutation({
    mutationFn: (a: 'accept' | 'reject' | 'cancel') =>
      role === 'tenant' ? cancelTenantBooking(b.id) : landlordBookingAction(b.id, a),
    onSuccess: refresh,
  });
  return (
    <Card>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="font-medium">{b.listing?.title ?? '—'}</span>
        <StatusBadge status={b.status} />
      </div>
      {role === 'landlord' && b.student && <p className="text-sm text-zinc-600 dark:text-zinc-400">{t('student')}: {b.student.name}{b.student.university ? ` · ${b.student.university}` : ''}{b.student.phone ? ` · ${b.student.phone}` : ''}</p>}
      {b.message && <p className="mt-1 text-sm">{b.message}</p>}
      {b.expires_at && b.status === 'pending' && <p className="text-xs text-zinc-500">{t('expires')}: {new Date(b.expires_at).toLocaleString()}</p>}
      <div className="mt-2 flex flex-wrap gap-2">
        {role === 'tenant' && ['pending', 'accepted'].includes(b.status) && (
          <button className={btnGhost} disabled={act.isPending} onClick={() => act.mutate('cancel')}>{t('cancel')}</button>
        )}
        {role === 'landlord' && b.status === 'pending' && (<>
          <button className={btn} disabled={act.isPending} onClick={() => act.mutate('accept')}>{t('accept')}</button>
          <button className={btnGhost} disabled={act.isPending} onClick={() => act.mutate('reject')}>{t('reject')}</button>
        </>)}
        {role === 'landlord' && b.status === 'accepted' && (
          <button className={btnGhost} disabled={act.isPending} onClick={() => act.mutate('cancel')}>{t('cancel')}</button>
        )}
      </div>
      {role === 'landlord' && ['pending', 'accepted'].includes(b.status) && b.listing && <ProposeViewing role="landlord" listingId={b.listing.id} bookingId={b.id} />}
      {role === 'landlord' && b.status === 'accepted' && <CompleteForm booking={b} onDone={refresh} />}
      {act.isError && <p role="alert" className="mt-2 text-sm text-red-700">{errMsg(act.error, t('error'))}</p>}
    </Card>
  );
}

export function Bookings({ role }: { role: Role }) {
  const q = useQuery({ queryKey: ['bookings', role], queryFn: () => listBookings(role) });
  return (
    <QueryState loading={q.isLoading} error={q.error} empty={!q.data?.data.length} onRetry={() => void q.refetch()}>
      <ul className="space-y-3">{q.data?.data.map((b) => <Row key={b.id} b={b} role={role} />)}</ul>
    </QueryState>
  );
}
