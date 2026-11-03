import { describe, it, expect, vi, beforeEach } from 'vitest';
import { apiClient, ApiClientError } from '@/lib/api/client';

describe('apiClient', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('fetches successfully and parses JSON data', async () => {
    const mockData = { status: 'ok', timestamp: '2026-11-03T00:00:00Z' };

    global.fetch = vi.fn().mockResolvedValue({
      ok: true,
      status: 200,
      json: async () => mockData,
      headers: new Headers(),
    });

    const result = await apiClient<typeof mockData>('/health');
    expect(result).toEqual(mockData);
    expect(global.fetch).toHaveBeenCalledWith(
      'http://localhost:8000/api/v1/health',
      expect.objectContaining({
        credentials: 'include',
        headers: expect.objectContaining({
          Accept: 'application/json',
        }),
      }),
    );
  });

  it('throws ApiClientError with error code and request_id on non-ok status', async () => {
    const errorPayload = {
      message: 'Resource not found.',
      code: 'not_found',
      request_id: 'test-uuid-999',
    };

    global.fetch = vi.fn().mockResolvedValue({
      ok: false,
      status: 404,
      json: async () => errorPayload,
      headers: new Headers({ 'X-Request-Id': 'test-uuid-999' }),
    });

    try {
      await apiClient('/non-existent');
      expect.unreachable('Should have thrown an error');
    } catch (err) {
      expect(err).toBeInstanceOf(ApiClientError);
      const apiErr = err as ApiClientError;
      expect(apiErr.statusCode).toBe(404);
      expect(apiErr.code).toBe('not_found');
      expect(apiErr.requestId).toBe('test-uuid-999');
      expect(apiErr.message).toBe('Resource not found.');
    }
  });
});
