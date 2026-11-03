import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { apiClient, getXsrfToken } from '@/lib/api/client';

describe('getXsrfToken', () => {
  it('returns the URL-decoded XSRF-TOKEN cookie value', () => {
    expect(getXsrfToken('a=1; XSRF-TOKEN=abc%3D%3D; b=2')).toBe('abc==');
  });
  it('returns null when the cookie is absent', () => {
    expect(getXsrfToken('a=1')).toBeNull();
  });
});

describe('apiClient XSRF header', () => {
  beforeEach(() => {
    vi.stubGlobal('window', {});
    vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=tok%2B1' });
    global.fetch = vi
      .fn()
      .mockResolvedValue({
        ok: true,
        status: 200,
        json: async () => ({}),
        headers: new Headers(),
      }) as unknown as typeof fetch;
  });
  afterEach(() => vi.unstubAllGlobals());

  it('sends X-XSRF-TOKEN on POST', async () => {
    await apiClient('/login', { method: 'POST', body: '{}' });
    const init = (global.fetch as ReturnType<typeof vi.fn>).mock.calls[0][1];
    expect(init.headers['X-XSRF-TOKEN']).toBe('tok+1');
  });

  it('does not send it on GET', async () => {
    await apiClient('/me');
    const init = (global.fetch as ReturnType<typeof vi.fn>).mock.calls[0][1];
    expect(init.headers['X-XSRF-TOKEN']).toBeUndefined();
  });
});
