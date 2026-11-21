import { Suspense, type ReactNode } from 'react';
import { DashboardProviders } from '@/features/dashboard/i18n';
import { DashboardFallback, DashboardShell } from '@/features/auth/components/DashboardShell';

export default function Layout({ children }: { children: ReactNode }) {
  return (
    <Suspense fallback={<DashboardFallback />}>
      <DashboardShell role="landlord" title="Owner dashboard">
        <DashboardProviders>{children}</DashboardProviders>
      </DashboardShell>
    </Suspense>
  );
}
