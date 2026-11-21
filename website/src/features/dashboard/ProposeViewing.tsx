'use client';

import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { proposeAppointment, type Role } from '@/lib/api/phase5';
import { useT } from './i18n';
import { btn, errMsg, field } from './ui';

/** Used on the listing page (student) and on a booking row (owner, with booking_id). */
export function ProposeViewing({ role, listingId, bookingId }: { role: Role; listingId: number; bookingId?: number }) {
  const { t } = useT();
  const qc = useQueryClient();
  const [starts, setStarts] = useState('');
  const [ends, setEnds] = useState('');
  const m = useMutation({
    mutationFn: () => proposeAppointment(role, {
      listing_id: listingId, booking_id: bookingId,
      starts_at: new Date(starts).toISOString(), ends_at: new Date(ends).toISOString(),
    }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['appointments', role] }),
  });
  return (
    <form className="mt-2 flex flex-wrap items-end gap-2" onSubmit={(e) => { e.preventDefault(); m.mutate(); }}>
      <label className="text-xs">{t('starts')}<input required type="datetime-local" className={`${field} block`} value={starts} onChange={(e) => setStarts(e.target.value)} /></label>
      <label className="text-xs">{t('ends')}<input required type="datetime-local" className={`${field} block`} value={ends} onChange={(e) => setEnds(e.target.value)} /></label>
      <button className={btn} disabled={m.isPending || m.isSuccess}>{m.isSuccess ? t('saved') : t('startAppt')}</button>
      {m.isError && <p role="alert" className="w-full text-sm text-red-700">{errMsg(m.error, t('error'))}</p>}
    </form>
  );
}
