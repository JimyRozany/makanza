'use client';

import { Rentals } from '@/features/dashboard/Rentals';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="tenant" current="rentals" />
      <Rentals role="tenant" />
    </section>
  );
}
