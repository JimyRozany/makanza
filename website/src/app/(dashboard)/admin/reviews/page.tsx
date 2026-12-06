'use client';

import { AdminNav, AdminReviews } from '@/features/admin/sections';

export default function Page() {
  return (
    <section>
      <AdminNav current="reviews" />
      <AdminReviews />
    </section>
  );
}
