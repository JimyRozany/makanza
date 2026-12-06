'use client';

import { SupportCases } from '@/features/dashboard/SupportCases';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="tenant" current="support" />
      <SupportCases role="tenant" />
    </section>
  );
}
