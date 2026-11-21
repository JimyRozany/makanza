'use client';

import { Payments } from '@/features/dashboard/Payments';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="landlord" current="payments" />
      <Payments role="landlord" />
    </section>
  );
}
