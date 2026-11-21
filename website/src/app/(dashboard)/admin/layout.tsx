import { Suspense, type ReactNode } from 'react';
import { DashboardProviders } from '@/features/dashboard/i18n';
import { DashboardFallback, DashboardShell } from '@/features/auth/components/DashboardShell';

export default function Layout({ children }: { children: ReactNode }) {
  return (
    <Suspense fallback={<DashboardFallback />}>
      <DashboardShell role="platform_owner" title="Administration">
        <DashboardProviders>{children}</DashboardProviders>
      </DashboardShell>
    </Suspense>
  );
}
