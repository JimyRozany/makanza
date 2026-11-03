import { Suspense, type ReactNode } from 'react';
import { DashboardFallback, DashboardShell } from '@/features/auth/components/DashboardShell';

export default function Layout({ children }: { children: ReactNode }) {
  return (
    <Suspense fallback={<DashboardFallback />}>
      <DashboardShell role="platform_owner" title="Administration">
        {children}
      </DashboardShell>
    </Suspense>
  );
}
