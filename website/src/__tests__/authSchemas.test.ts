import { describe, it, expect } from 'vitest';
import { registerSchema, resetPasswordSchema, forgotPasswordSchema } from '@/schemas/auth';

const validRegister = {
  name: 'Sara Ali',
  email: 'sara@example.com',
  role: 'tenant' as const,
  phone: '',
  password: 'SecurePass123!',
  password_confirmation: 'SecurePass123!',
};

describe('registerSchema', () => {
  it('accepts a valid tenant and landlord payload', () => {
    expect(registerSchema.safeParse(validRegister).success).toBe(true);
    expect(registerSchema.safeParse({ ...validRegister, role: 'landlord' }).success).toBe(true);
  });

  it('rejects platform_owner as a self-registration role', () => {
    expect(registerSchema.safeParse({ ...validRegister, role: 'platform_owner' }).success).toBe(
      false,
    );
  });

  it('requires matching passwords and reports the confirmation field', () => {
    const result = registerSchema.safeParse({
      ...validRegister,
      password_confirmation: 'different',
    });
    expect(result.success).toBe(false);
    if (!result.success) expect(result.error.issues[0].path).toEqual(['password_confirmation']);
  });

  it('rejects short passwords and invalid emails', () => {
    expect(
      registerSchema.safeParse({
        ...validRegister,
        password: 'short',
        password_confirmation: 'short',
      }).success,
    ).toBe(false);
    expect(registerSchema.safeParse({ ...validRegister, email: 'nope' }).success).toBe(false);
  });
});

describe('forgot/reset schemas', () => {
  it('validates email for forgot password', () => {
    expect(forgotPasswordSchema.safeParse({ email: 'a@b.co' }).success).toBe(true);
    expect(forgotPasswordSchema.safeParse({ email: 'x' }).success).toBe(false);
  });

  it('requires a token and matching passwords for reset', () => {
    const base = {
      token: 't',
      email: 'a@b.co',
      password: 'longenough1',
      password_confirmation: 'longenough1',
    };
    expect(resetPasswordSchema.safeParse(base).success).toBe(true);
    expect(resetPasswordSchema.safeParse({ ...base, token: '' }).success).toBe(false);
    expect(resetPasswordSchema.safeParse({ ...base, password_confirmation: 'other' }).success).toBe(
      false,
    );
  });
});
