'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { createReview, listRentals, listReviews, type RentalItem, type Role } from '@/lib/api/phase5';
import { useT } from './i18n';
import { Contracts } from './Contracts';
import { Card, QueryState, StatusBadge, btn, errMsg, field } from './ui';
import { useState } from 'react';

function ReviewAction({ role, rental }: { role: Role; rental: RentalItem }) {
  const { t } = useT();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [rating, setRating] = useState(5);
  const [comment, setComment] = useState('');
  const own = useQuery({ queryKey: ['reviews'], queryFn: listReviews, enabled: ['active', 'ended'].includes(rental.status) });
  const existing = own.data?.data.find((review) =>
    review.rental_id === rental.id
    && (role === 'tenant'
      ? review.reviewable_type === 'property' && review.reviewable_id === rental.property?.id
      : review.reviewable_type === 'user' && review.reviewable_id === rental.student?.id),
  );
  const mutation = useMutation({
    mutationFn: () => createReview({
      rental_id: rental.id,
      reviewable_type: role === 'tenant' ? 'property' : 'user',
      reviewable_id: role === 'tenant' ? (rental.property?.id ?? 0) : (rental.student?.id ?? 0),
      rating,
      comment: comment || undefined,
    }),
    onSuccess: () => {
      setOpen(false);
      setComment('');
      void qc.invalidateQueries({ queryKey: ['reviews'] });
    },
  });

  if (!['active', 'ended'].includes(rental.status) || existing) return null;

  return (
    <div className="mt-3">
      {!open ? (
        <button type="button" className={btn} onClick={() => setOpen(true)}>{t('writeReview')}</button>
      ) : (
        <div className="flex flex-wrap items-end gap-2">
          <label className="text-sm">{t('rating')}
            <select className={`${field} block mt-1`} value={rating} onChange={(event) => setRating(Number(event.target.value))}>
              {[1, 2, 3, 4, 5].map((value) => <option key={value} value={value}>{value}</option>)}
            </select>
          </label>
          <label className="grow text-sm">{t('reviewComment')}
            <input className={`${field} mt-1`} value={comment} maxLength={2000} onChange={(event) => setComment(event.target.value)} />
          </label>
          <button type="button" className={btn} disabled={mutation.isPending} onClick={() => mutation.mutate()}>{t('send')}</button>
          <button type="button" className="text-xs underline" onClick={() => setOpen(false)}>{t('cancel')}</button>
          {mutation.isSuccess && <span className="text-sm text-emerald-700">{t('reviewSaved')}</span>}
          {mutation.isError && <span role="alert" className="text-sm text-red-700">{errMsg(mutation.error, t('error'))}</span>}
        </div>
      )}
    </div>
  );
}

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
            <ReviewAction role={role} rental={r} />
          </Card>
        ))}
      </ul>
    </QueryState>
  );
}
