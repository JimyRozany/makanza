'use client';

import { AdminMaintenance, AdminNav } from '@/features/admin/sections';

export default function Page() {
  return (
    <section>
      <AdminNav current="maintenance" />
      <AdminMaintenance />
    </section>
  );
}
