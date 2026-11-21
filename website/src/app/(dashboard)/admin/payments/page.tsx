'use client';

import { AdminNav, AdminPayments } from '@/features/admin/sections';

export default function Page() {
  return (
    <section>
      <AdminNav current="payments" />
      <AdminPayments />
    </section>
  );
}
