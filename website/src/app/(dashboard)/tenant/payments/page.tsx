'use client';

import { Payments } from '@/features/dashboard/Payments';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="tenant" current="payments" />
      <Payments role="tenant" />
    </section>
  );
}
