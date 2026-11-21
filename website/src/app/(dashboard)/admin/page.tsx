import type { Metadata } from 'next';
import { AdminNav } from '@/features/admin/sections';

export const metadata: Metadata = { title: 'Administration' };

export default function Page() {
  return (
    <section>
      <AdminNav current="" />
      <h1 className="text-xl font-semibold text-zinc-900 dark:text-zinc-100">Platform overview</h1>
      <p className="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
        Manage bookings, rentals, payments, refunds and commissions.
      </p>
    </section>
  );
}
