'use client';

import { Maintenance } from '@/features/dashboard/Maintenance';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="tenant" current="maintenance" />
      <Maintenance role="tenant" />
    </section>
  );
}
