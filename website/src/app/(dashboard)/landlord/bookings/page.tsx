'use client';

import { Bookings } from '@/features/dashboard/Bookings';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="landlord" current="bookings" />
      <Bookings role="landlord" />
    </section>
  );
}
