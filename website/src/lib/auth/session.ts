import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import type { User, UserRole } from '@/types/auth';
import { decideDashboardAccess } from './access';

// Server-only module (imports next/headers). Never import from a client component.

const API_URL = process.env.API_INTERNAL_URL || 'http://localhost:8000/api/v1';
const SITE_URL = process.env.NEXT_PUBLIC_SITE_URL || 'http://localhost:3000';

/**
 * Reads the current user on the server by forwarding the browser's cookies to Laravel.
 * Sanctum only treats a request as a stateful SPA request when Origin/Referer match
 * SANCTUM_STATEFUL_DOMAINS, so we send the website origin explicitly.
 * Returns null when not authenticated. Not cached: account suspension must apply immediately.
 */
export async function getCurrentUser(): Promise<User | null> {
  const cookieHeader = (await cookies()).toString();
  if (!cookieHeader) return null;

  const response = await fetch(`${API_URL}/me`, {
    cache: 'no-store',
    headers: {
      Accept: 'application/json',
      Cookie: cookieHeader,
      Origin: SITE_URL,
      Referer: `${SITE_URL}/`,
    },
  });

  if (response.status === 401 || response.status === 403) return null;
  if (!response.ok) throw new Error(`Failed to load session (HTTP ${response.status})`);

  const body = (await response.json()) as { data: User };
  return body.data;
}

/** Returns the user or redirects to the right place. Must run inside a <Suspense> boundary. */
export async function requireRole(role: UserRole): Promise<User> {
  const user = await getCurrentUser();
  const decision = decideDashboardAccess(user, role);
  if (!decision.allowed) redirect(decision.redirectTo);
  return user as User;
}
