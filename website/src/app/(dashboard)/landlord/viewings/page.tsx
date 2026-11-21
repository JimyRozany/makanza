'use client';

import { Appointments } from '@/features/dashboard/Appointments';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="landlord" current="viewings" />
      <Appointments role="landlord" />
    </section>
  );
}
