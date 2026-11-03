'use client';

import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import Link from 'next/link';
import { resetPasswordSchema, ResetPasswordFormData } from '@/schemas/auth';
import { resetPassword } from '@/lib/api/auth';
import { applyApiErrors } from '@/lib/api/formErrors';
import { Alert, FormField, SubmitButton } from '@/components/ui/FormField';

export function ResetPasswordForm({ token, email }: { token: string; email: string }) {
  const [done, setDone] = useState(false);
  const [globalError, setGlobalError] = useState<string | null>(null);
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<ResetPasswordFormData>({
    resolver: zodResolver(resetPasswordSchema),
    defaultValues: { token, email, password: '', password_confirmation: '' },
  });

  const onSubmit = async (data: ResetPasswordFormData) => {
    setGlobalError(null);
    try {
      await resetPassword(data);
      setDone(true);
    } catch (err) {
      setGlobalError(
        applyApiErrors(err, setError, ['email', 'password', 'password_confirmation', 'token']),
      );
    }
  };

  if (done) {
    return (
      <>
        <Alert tone="success">Your password has been reset. You can now sign in.</Alert>
        <Link
          href="/login"
          className="block text-center text-blue-600 hover:underline dark:text-blue-400 font-medium"
        >
          Go to sign in
        </Link>
      </>
    );
  }

  return (
    <>
      {globalError && <Alert tone="error">{globalError}</Alert>}
      {errors.token && (
        <Alert tone="error">This reset link is invalid. Please request a new one.</Alert>
      )}
      <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
        <input type="hidden" {...register('token')} />
        <FormField
          id="email"
          label="Email address"
          type="email"
          autoComplete="email"
          error={errors.email?.message}
          {...register('email')}
        />
        <FormField
          id="password"
          label="New password"
          type="password"
          autoComplete="new-password"
          error={errors.password?.message}
          {...register('password')}
        />
        <FormField
          id="password_confirmation"
          label="Confirm new password"
          type="password"
          autoComplete="new-password"
          error={errors.password_confirmation?.message}
          {...register('password_confirmation')}
        />
        <SubmitButton pending={isSubmitting} label="Reset password" pendingLabel="Resetting..." />
      </form>
    </>
  );
}
