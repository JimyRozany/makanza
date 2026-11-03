'use client';

import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useRouter } from 'next/navigation';
import Link from 'next/link';
import { registerSchema, RegisterFormData } from '@/schemas/auth';
import { registerUser } from '@/lib/api/auth';
import { applyApiErrors } from '@/lib/api/formErrors';
import { getDashboardPathForUser } from '@/lib/auth/redirects';
import { Alert, FormField, SubmitButton } from '@/components/ui/FormField';

const FIELDS = ['name', 'email', 'role', 'phone', 'password', 'password_confirmation'] as const;

export function RegisterForm() {
  const router = useRouter();
  const [globalError, setGlobalError] = useState<string | null>(null);
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<RegisterFormData>({
    resolver: zodResolver(registerSchema),
    defaultValues: {
      name: '',
      email: '',
      role: 'tenant',
      phone: '',
      password: '',
      password_confirmation: '',
    },
  });

  const onSubmit = async (data: RegisterFormData) => {
    setGlobalError(null);
    try {
      const response = await registerUser(data);
      router.push(getDashboardPathForUser(response.data));
      router.refresh();
    } catch (err) {
      setGlobalError(applyApiErrors(err, setError, FIELDS));
    }
  };

  return (
    <>
      {globalError && <Alert tone="error">{globalError}</Alert>}
      <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
        <fieldset>
          <legend className="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1">
            I want to
          </legend>
          <div className="grid grid-cols-2 gap-2">
            {(
              [
                ['tenant', 'Rent a property'],
                ['landlord', 'List my property'],
              ] as const
            ).map(([value, label]) => (
              <label
                key={value}
                className="flex items-center gap-2 rounded-lg border border-zinc-300 dark:border-zinc-700 px-3 py-2 text-sm text-zinc-800 dark:text-zinc-200 has-[:checked]:border-blue-600 has-[:checked]:ring-1 has-[:checked]:ring-blue-600"
              >
                <input type="radio" value={value} {...register('role')} />
                {label}
              </label>
            ))}
          </div>
          {errors.role && (
            <p className="mt-1 text-xs text-red-600 dark:text-red-400">{errors.role.message}</p>
          )}
        </fieldset>

        <FormField
          id="name"
          label="Full name"
          autoComplete="name"
          error={errors.name?.message}
          {...register('name')}
        />
        <FormField
          id="email"
          label="Email address"
          type="email"
          autoComplete="email"
          error={errors.email?.message}
          {...register('email')}
        />
        <FormField
          id="phone"
          label="Phone (optional)"
          type="tel"
          autoComplete="tel"
          error={errors.phone?.message}
          {...register('phone')}
        />
        <FormField
          id="password"
          label="Password"
          type="password"
          autoComplete="new-password"
          error={errors.password?.message}
          {...register('password')}
        />
        <FormField
          id="password_confirmation"
          label="Confirm password"
          type="password"
          autoComplete="new-password"
          error={errors.password_confirmation?.message}
          {...register('password_confirmation')}
        />
        <SubmitButton
          pending={isSubmitting}
          label="Create account"
          pendingLabel="Creating account..."
        />
      </form>
      <p className="mt-6 text-center text-sm text-zinc-500 dark:text-zinc-400">
        Already have an account?{' '}
        <Link
          href="/login"
          className="text-blue-600 hover:underline dark:text-blue-400 font-medium"
        >
          Sign in
        </Link>
      </p>
    </>
  );
}
