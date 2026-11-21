'use client';

import { AdminNav, AdminRefunds } from '@/features/admin/sections';

export default function Page() {
  return (
    <section>
      <AdminNav current="refunds" />
      <AdminRefunds />
    </section>
  );
}
