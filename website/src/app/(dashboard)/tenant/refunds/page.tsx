'use client';

import { Refunds } from '@/features/dashboard/Refunds';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="tenant" current="refunds" />
      <Refunds />
    </section>
  );
}
