import type { Metadata } from 'next';
import { AuthCard } from '@/components/ui/FormField';
import { ForgotPasswordForm } from '@/features/auth/components/ForgotPasswordForm';

export const metadata: Metadata = { title: 'Forgot password' };

export default function ForgotPasswordPage() {
  return (
    <AuthCard title="Forgot your password?" subtitle="We will email you a reset link">
      <ForgotPasswordForm />
    </AuthCard>
  );
}
