'use client';

import { AdminNav, AdminRentals } from '@/features/admin/sections';

export default function Page() {
  return (
    <section>
      <AdminNav current="rentals" />
      <AdminRentals />
    </section>
  );
}
