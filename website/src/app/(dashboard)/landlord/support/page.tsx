'use client';

import { SupportCases } from '@/features/dashboard/SupportCases';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="landlord" current="support" />
      <SupportCases role="landlord" />
    </section>
  );
}
