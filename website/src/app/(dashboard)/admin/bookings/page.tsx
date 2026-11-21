'use client';

import { AdminNav, AdminBookings } from '@/features/admin/sections';

export default function Page() {
  return (
    <section>
      <AdminNav current="bookings" />
      <AdminBookings />
    </section>
  );
}
