'use client';

import { Notifications } from '@/features/dashboard/FavoritesAndNotifications';
import { SubNav } from '@/features/dashboard/ui';

export default function Page() {
  return (
    <section>
      <SubNav role="landlord" current="notifications" />
      <Notifications />
    </section>
  );
}
