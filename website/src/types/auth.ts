export type UserRole = 'tenant' | 'landlord' | 'platform_owner';

export interface LandlordProfileData {
  display_name: string;
  bio?: string | null;
  contact_phone?: string | null;
  contact_email?: string | null;
  verification_status: 'unverified' | 'pending' | 'verified' | 'rejected';
}

export interface User {
  id: number;
  name: string;
  email: string;
  role: UserRole | string;
  roles: string[];
  permissions: string[];
  email_verified: boolean;
  phone?: string | null;
  locale: string;
  avatar_path?: string | null;
  status: 'active' | 'pending' | 'suspended' | 'blocked' | 'deactivated';
  landlord_profile?: LandlordProfileData | null;
  created_at: string;
}

export interface AuthSession {
  user: User | null;
  isAuthenticated: boolean;
}
