'use client';

import { AdminNav, AdminCommissions } from '@/features/admin/sections';

export default function Page() {
  return (
    <section>
      <AdminNav current="commissions" />
      <AdminCommissions />
    </section>
  );
}
