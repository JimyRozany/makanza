import { describe, it, expect } from 'vitest';
import { decideDashboardAccess } from '@/lib/auth/access';
import type { User } from '@/types/auth';

const make = (over: Partial<User>): User => ({
  id: 1,
  name: 'T',
  email: 't@example.com',
  role: 'tenant',
  roles: ['tenant'],
  permissions: [],
  email_verified: true,
  locale: 'en',
  status: 'active',
  created_at: '2026-11-03T00:00:00Z',
  ...over,
});

describe('decideDashboardAccess', () => {
  it('sends guests to login', () => {
    expect(decideDashboardAccess(null, 'tenant')).toEqual({ allowed: false, redirectTo: '/login' });
  });

  it('allows the matching role', () => {
    expect(decideDashboardAccess(make({}), 'tenant')).toEqual({ allowed: true });
  });

  it('redirects a user to their own dashboard when the role does not match', () => {
    expect(decideDashboardAccess(make({ role: 'tenant' }), 'platform_owner')).toEqual({
      allowed: false,
      redirectTo: '/tenant',
    });
    expect(decideDashboardAccess(make({ role: 'landlord' }), 'tenant')).toEqual({
      allowed: false,
      redirectTo: '/landlord',
    });
    expect(decideDashboardAccess(make({ role: 'platform_owner' }), 'landlord')).toEqual({
      allowed: false,
      redirectTo: '/admin',
    });
  });

  it('does not allow suspended or deactivated users', () => {
    expect(decideDashboardAccess(make({ status: 'suspended' }), 'tenant')).toEqual({
      allowed: false,
      redirectTo: '/login',
    });
  });
});
