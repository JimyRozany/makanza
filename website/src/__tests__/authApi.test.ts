import { describe, it, expect, vi, beforeEach } from 'vitest';
import {
  forgotPassword,
  resetPassword,
  verifyEmail,
  resendVerificationEmail,
} from '@/lib/api/auth';

function mockFetch(body: unknown = { data: { message: 'ok' } }, status = 200) {
  const fn = vi
    .fn()
    .mockResolvedValue({
      ok: status < 400,
      status,
      json: async () => body,
      headers: new Headers(),
    });
  global.fetch = fn as unknown as typeof fetch;
  return fn;
}

describe('auth api', () => {
  beforeEach(() => vi.restoreAllMocks());

  it('forgotPassword posts the email', async () => {
    const fn = mockFetch();
    await forgotPassword('a@b.co');
    const [url, init] = fn.mock.calls[0];
    expect(url).toBe('http://localhost:8000/api/v1/forgot-password');
    expect(init.method).toBe('POST');
    expect(JSON.parse(init.body)).toEqual({ email: 'a@b.co' });
  });

  it('resetPassword posts token, email and password pair', async () => {
    const fn = mockFetch();
    const payload = {
      token: 'tok',
      email: 'a@b.co',
      password: 'longenough1',
      password_confirmation: 'longenough1',
    };
    await resetPassword(payload);
    expect(JSON.parse(fn.mock.calls[0][1].body)).toEqual(payload);
  });

  it('verifyEmail forwards id, hash and signed query to the API route', async () => {
    const fn = mockFetch();
    await verifyEmail({ id: '7', hash: 'abc', expires: '1700000000', signature: 'sig' });
    expect(fn.mock.calls[0][0]).toBe(
      'http://localhost:8000/api/v1/email/verify/7/abc?expires=1700000000&signature=sig',
    );
    expect(fn.mock.calls[0][1].method).toBe('GET');
  });

  it('verifyEmail encodes path segments so a crafted link cannot change the route', async () => {
    const fn = mockFetch();
    await verifyEmail({ id: '../admin', hash: 'a/b', expires: '1', signature: 's' });
    expect(fn.mock.calls[0][0]).toContain('/email/verify/..%2Fadmin/a%2Fb?');
  });

  it('resendVerificationEmail posts to the notification endpoint', async () => {
    const fn = mockFetch();
    await resendVerificationEmail();
    expect(fn.mock.calls[0][0]).toBe(
      'http://localhost:8000/api/v1/email/verification-notification',
    );
  });
});
