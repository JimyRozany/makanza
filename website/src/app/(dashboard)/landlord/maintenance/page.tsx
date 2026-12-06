'use client';

import { Maintenance } from '@/features/dashboard/Maintenance';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="landlord" current="maintenance" />
      <Maintenance role="landlord" />
    </section>
  );
}
