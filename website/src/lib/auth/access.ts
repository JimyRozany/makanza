import type { User, UserRole } from '@/types/auth';
import { getDashboardPathForUser } from './redirects';

export type AccessDecision = { allowed: true } | { allowed: false; redirectTo: string };

/**
 * Pure routing decision for dashboards. This is UX only: Laravel still enforces
 * authorization on every API call.
 */
export function decideDashboardAccess(user: User | null, requiredRole: UserRole): AccessDecision {
  if (!user) return { allowed: false, redirectTo: '/login' };
  if (user.status !== 'active') return { allowed: false, redirectTo: '/login' };
  if (user.role !== requiredRole) {
    return { allowed: false, redirectTo: getDashboardPathForUser(user) };
  }
  return { allowed: true };
}
