'use client';

import { AdminNav, AdminSupport } from '@/features/admin/sections';

export default function Page() {
  return (
    <section>
      <AdminNav current="support" />
      <AdminSupport />
    </section>
  );
}
