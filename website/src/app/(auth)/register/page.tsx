import type { Metadata } from 'next';
import { AuthCard } from '@/components/ui/FormField';
import { RegisterForm } from '@/features/auth/components/RegisterForm';

export const metadata: Metadata = { title: 'Create account' };

export default function RegisterPage() {
  return (
    <AuthCard title="Create your account" subtitle="Rent a property or list your own">
      <RegisterForm />
    </AuthCard>
  );
}
