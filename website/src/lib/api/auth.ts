import { apiClient } from './client';
import { ApiSuccessResponse } from '@/types/api';
import { User } from '@/types/auth';
import { LoginFormData, RegisterFormData, ResetPasswordFormData } from '@/schemas/auth';

const BACKEND_URL =
  typeof window === 'undefined'
    ? process.env.API_INTERNAL_URL?.replace(/\/api\/v1\/?$/, '') || 'http://localhost:8000'
    : process.env.NEXT_PUBLIC_API_URL?.replace(/\/api\/v1\/?$/, '') || 'http://localhost:8000';

export async function getCsrfCookie(): Promise<void> {
  if (typeof window === 'undefined') return;

  await fetch(`${BACKEND_URL}/sanctum/csrf-cookie`, {
    credentials: 'include',
    headers: {
      Accept: 'application/json',
    },
  });
}

export async function loginUser(data: LoginFormData): Promise<ApiSuccessResponse<User>> {
  await getCsrfCookie();
  return apiClient<ApiSuccessResponse<User>>('/login', {
    method: 'POST',
    body: JSON.stringify(data),
  });
}

export async function registerUser(data: RegisterFormData): Promise<ApiSuccessResponse<User>> {
  await getCsrfCookie();
  return apiClient<ApiSuccessResponse<User>>('/register', {
    method: 'POST',
    body: JSON.stringify(data),
  });
}

export async function logoutUser(): Promise<void> {
  await apiClient<void>('/logout', {
    method: 'POST',
  });
}

export async function getMe(): Promise<ApiSuccessResponse<User>> {
  return apiClient<ApiSuccessResponse<User>>('/me', {
    method: 'GET',
  });
}

interface MessageResponse {
  data: { message: string };
}

export async function forgotPassword(email: string): Promise<MessageResponse> {
  await getCsrfCookie();
  return apiClient<MessageResponse>('/forgot-password', {
    method: 'POST',
    body: JSON.stringify({ email }),
  });
}

export async function resetPassword(payload: ResetPasswordFormData): Promise<MessageResponse> {
  await getCsrfCookie();
  return apiClient<MessageResponse>('/reset-password', {
    method: 'POST',
    body: JSON.stringify(payload),
  });
}

export async function resendVerificationEmail(): Promise<MessageResponse> {
  return apiClient<MessageResponse>('/email/verification-notification', { method: 'POST' });
}

export interface VerifyEmailParams {
  id: string;
  hash: string;
  expires: string;
  signature: string;
}

/** Forwards the signed link parts from the email to the API (signature is validated by Laravel). */
export async function verifyEmail(params: VerifyEmailParams): Promise<MessageResponse> {
  const { id, hash, expires, signature } = params;
  const query = new URLSearchParams({ expires, signature }).toString();
  return apiClient<MessageResponse>(
    `/email/verify/${encodeURIComponent(id)}/${encodeURIComponent(hash)}?${query}`,
    { method: 'GET' },
  );
}
