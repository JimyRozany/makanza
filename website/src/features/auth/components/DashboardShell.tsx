import type { ReactNode } from 'react';
import { requireRole } from '@/lib/auth/session';
import type { UserRole } from '@/types/auth';
import { LogoutButton } from './LogoutButton';
import { VerifyEmailBanner } from './VerifyEmailBanner';

interface DashboardShellProps {
  role: UserRole;
  title: string;
  children: ReactNode;
}

/**
 * Server component. Reads the session (request-time data), so callers must render it inside
 * <Suspense>. Redirect/role checks here are UX only; Laravel authorizes every API request.
 */
export async function DashboardShell({ role, title, children }: DashboardShellProps) {
  const user = await requireRole(role);

  return (
    <div className="flex flex-1 flex-col bg-zinc-50 dark:bg-black">
      {!user.email_verified && <VerifyEmailBanner />}
      <header className="flex items-center justify-between border-b border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 px-4 py-3">
        <span className="font-semibold text-zinc-900 dark:text-zinc-100">{title}</span>
        <div className="flex items-center gap-4">
          <span className="text-sm text-zinc-600 dark:text-zinc-400">{user.name}</span>
          <LogoutButton />
        </div>
      </header>
      <div className="flex-1 p-4 sm:p-6">{children}</div>
    </div>
  );
}

export function DashboardFallback() {
  return (
    <div role="status" className="flex flex-1 items-center justify-center text-zinc-500">
      Loading your dashboard…
    </div>
  );
}
