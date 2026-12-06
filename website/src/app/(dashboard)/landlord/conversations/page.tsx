'use client';

import { Conversations } from '@/features/dashboard/Conversations';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="landlord" current="conversations" />
      <Conversations />
    </section>
  );
}
