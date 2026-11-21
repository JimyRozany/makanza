'use client';

import { Overview } from '@/features/dashboard/Overview';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="landlord" current="" />
      <Overview role="landlord" />
    </section>
  );
}
