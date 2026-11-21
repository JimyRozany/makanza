'use client';

import Link from 'next/link';
import type { BookingItem, CommissionItem, PaymentItem, RefundItem, RentalItem } from '@/lib/api/phase5';
import { AdminTable } from './AdminTable';

const note = { key: 'note', placeholder: 'Note' };
const today = () => new Date().toISOString().slice(0, 10);

export const AdminNav = ({ current }: { current: string }) => (
  <nav className="mb-4 flex flex-wrap gap-3 text-sm" aria-label="Admin">
    {['bookings', 'rentals', 'payments', 'refunds', 'commissions'].map((k) => (
      <Link key={k} href={`/admin/${k}`} aria-current={current === k ? 'page' : undefined}
        className={current === k ? 'font-semibold underline' : 'text-zinc-600 dark:text-zinc-400'}>{k}</Link>
    ))}
  </nav>
);

export const AdminBookings = () => (
  <AdminTable<BookingItem> resource="bookings" title={(b) => b.listing?.title ?? '—'}
    summary={(b) => `${b.student?.name ?? ''} · ${new Date(b.created_at).toLocaleDateString()}`}
    actions={[
      { label: 'Accept', path: 'accept', when: (b) => b.status === 'pending', input: note },
      { label: 'Reject', path: 'reject', when: (b) => b.status === 'pending', input: note, danger: true },
      { label: 'Cancel', path: 'cancel', when: (b) => ['pending', 'accepted'].includes(b.status), input: note, danger: true },
    ]} />
);

export const AdminRentals = () => (
  <AdminTable<RentalItem> resource="rentals" title={(r) => r.listing?.title ?? '—'}
    summary={(r) => `${r.start_date} → ${r.end_date} · ${r.price.amount} ${r.price.currency}`}
    actions={[
      { label: 'End', path: 'end', when: (r) => r.status === 'active', input: note },
      { label: 'Cancel', path: 'cancel', when: (r) => ['upcoming', 'active'].includes(r.status), body: () => ({ reason_code: 'admin' }), input: note, danger: true },
    ]} />
);

export const AdminPayments = () => (
  <AdminTable<PaymentItem> resource="rent-payments" title={(p) => `${p.amount.amount} ${p.amount.currency}`}
    summary={(p) => `Rental #${p.rental_id} · due ${p.period.due_date} · ${p.collected_via_platform ? 'platform' : 'direct'}`}
    actions={[
      { label: 'Mark platform-collected', path: 'mark-platform-collected', when: (p) => !p.collected_via_platform && p.status !== 'paid' },
      { label: 'Record payment', path: 'record', when: (p) => ['due', 'overdue', 'pending_confirmation'].includes(p.status), body: () => ({ method: 'cash', paid_at: today() }) },
    ]} />
);

export const AdminRefunds = () => (
  <AdminTable<RefundItem> resource="refunds" title={(r) => `${r.amount.amount} ${r.amount.currency}`}
    summary={(r) => `Payment #${r.rent_payment_id} · ${r.reason}`}
    actions={[
      { label: 'Approve', path: 'approve', when: (r) => r.status === 'requested', input: note },
      { label: 'Reject', path: 'reject', when: (r) => r.status === 'requested', input: { ...note, required: true }, danger: true },
      { label: 'Mark processed', path: 'process', when: (r) => r.status === 'approved', input: { key: 'reference', placeholder: 'Reference' } },
    ]} />
);

export const AdminCommissions = () => (
  <AdminTable<CommissionItem> resource="commissions" title={(c) => `${c.amount.amount} ${c.amount.currency} · ${c.payer_type}`}
    summary={(c) => `Rental #${c.rental_id}${c.due_date ? ` · due ${c.due_date}` : ''}`}
    actions={[
      { label: 'Mark collected', path: 'collect', when: (c) => ['due'].includes(c.status), input: note },
      { label: 'Waive', path: 'waive', when: (c) => ['due'].includes(c.status), input: { key: 'reason', placeholder: 'Reason', required: true }, danger: true },
    ]} />
);
