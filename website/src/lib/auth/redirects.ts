import { User, UserRole } from '@/types/auth';

export function getDashboardPathForRole(role?: UserRole | string): string {
  switch (role) {
    case 'platform_owner':
      return '/admin';
    case 'landlord':
      return '/landlord';
    case 'tenant':
    default:
      return '/tenant';
  }
}

export function getDashboardPathForUser(user?: User | null): string {
  if (!user) {
    return '/login';
  }
  return getDashboardPathForRole(user.role);
}
