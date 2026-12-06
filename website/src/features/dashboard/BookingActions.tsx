'use client';

import { useMutation } from '@tanstack/react-query';
import { useState } from 'react';
import { addFavorite, createBooking, removeFavorite } from '@/lib/api/phase5';
import { ContactOwner } from './ContactOwner';
import { DashboardProviders, useT } from './i18n';
import { ProposeViewing } from './ProposeViewing';
import { btn, btnGhost, errMsg, field } from './ui';

function Inner({ listingId }: { listingId: number }) {
  const { t } = useT();
  const [message, setMessage] = useState('');
  const [fav, setFav] = useState(false);
  const book = useMutation({ mutationFn: () => createBooking(listingId, message) });
  const favM = useMutation({
    mutationFn: () => (fav ? removeFavorite(listingId) : addFavorite(listingId)),
    onSuccess: () => setFav((v) => !v),
  });
  const err = book.error ?? favM.error;
  const unauth = err && (err as { statusCode?: number }).statusCode === 401;
  return (
    <div className="mt-4 space-y-2">
      <textarea aria-label={t('message')} placeholder={t('message')} maxLength={1000} className={`${field} w-full`} value={message} onChange={(e) => setMessage(e.target.value)} />
      <div className="flex gap-2">
        <button className={btn} disabled={book.isPending || book.isSuccess} onClick={() => book.mutate()}>{book.isSuccess ? t('booked') : t('book')}</button>
        <button className={btnGhost} disabled={favM.isPending} aria-pressed={fav} onClick={() => favM.mutate()}>{fav ? '♥' : '♡'} {t('favorites')}</button>
      </div>
      <ProposeViewing role="tenant" listingId={listingId} />
      <ContactOwner listingId={listingId} />
      {err && <p role="alert" className="text-sm text-red-700">{unauth ? t('signIn') : errMsg(err, t('error'))}</p>}
    </div>
  );
}

/** UX only: Laravel enforces the student role, profile requirements and duplicate protection. */
export const BookingActions = ({ listingId }: { listingId: number }) => (
  <DashboardProviders><Inner listingId={listingId} /></DashboardProviders>
);
