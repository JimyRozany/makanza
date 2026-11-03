'use client';

import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import Link from 'next/link';
import { forgotPasswordSchema, ForgotPasswordFormData } from '@/schemas/auth';
import { forgotPassword } from '@/lib/api/auth';
import { applyApiErrors } from '@/lib/api/formErrors';
import { Alert, FormField, SubmitButton } from '@/components/ui/FormField';

export function ForgotPasswordForm() {
  const [message, setMessage] = useState<string | null>(null);
  const [globalError, setGlobalError] = useState<string | null>(null);
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<ForgotPasswordFormData>({
    resolver: zodResolver(forgotPasswordSchema),
    defaultValues: { email: '' },
  });

  const onSubmit = async (data: ForgotPasswordFormData) => {
    setGlobalError(null);
    try {
      const response = await forgotPassword(data.email);
      setMessage(response.data.message);
    } catch (err) {
      setGlobalError(applyApiErrors(err, setError, ['email']));
    }
  };

  return (
    <>
      {globalError && <Alert tone="error">{globalError}</Alert>}
      {message ? (
        <Alert tone="success">{message}</Alert>
      ) : (
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
          <FormField
            id="email"
            label="Email address"
            type="email"
            autoComplete="email"
            error={errors.email?.message}
            {...register('email')}
          />
          <SubmitButton pending={isSubmitting} label="Send reset link" pendingLabel="Sending..." />
        </form>
      )}
      <p className="mt-6 text-center text-sm">
        <Link
          href="/login"
          className="text-blue-600 hover:underline dark:text-blue-400 font-medium"
        >
          Back to sign in
        </Link>
      </p>
    </>
  );
}
