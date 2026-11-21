'use client';

import { Rentals } from '@/features/dashboard/Rentals';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="landlord" current="rentals" />
      <Rentals role="landlord" />
    </section>
  );
}
