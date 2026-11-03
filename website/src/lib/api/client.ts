import { ApiErrorResponse } from '@/types/api';

const API_BASE_URL =
  typeof window === 'undefined'
    ? process.env.API_INTERNAL_URL || 'http://localhost:8000/api/v1'
    : process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000/api/v1';

export class ApiClientError extends Error {
  public readonly code: string;
  public readonly statusCode: number;
  public readonly errors?: Record<string, string[]>;
  public readonly requestId?: string;

  constructor(errorResponse: ApiErrorResponse, statusCode: number) {
    super(errorResponse.message);
    this.name = 'ApiClientError';
    this.code = errorResponse.code;
    this.statusCode = statusCode;
    this.errors = errorResponse.errors;
    this.requestId = errorResponse.request_id;
  }
}

/**
 * Sanctum SPA auth: Laravel sets an XSRF-TOKEN cookie and requires its (URL-decoded) value back
 * in the X-XSRF-TOKEN header on state-changing requests. fetch() does not do this automatically.
 */
export function getXsrfToken(cookieString?: string): string | null {
  const source = cookieString ?? (typeof document !== 'undefined' ? document.cookie : '');
  const match = source.split('; ').find((part) => part.startsWith('XSRF-TOKEN='));
  if (!match) return null;
  try {
    return decodeURIComponent(match.slice('XSRF-TOKEN='.length));
  } catch {
    return null;
  }
}

const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

export async function apiClient<T>(endpoint: string, options: RequestInit = {}): Promise<T> {
  const url = `${API_BASE_URL}${endpoint.startsWith('/') ? endpoint : `/${endpoint}`}`;

  const defaultHeaders: HeadersInit = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  };

  const method = (options.method || 'GET').toUpperCase();
  const xsrf =
    typeof window !== 'undefined' && !SAFE_METHODS.includes(method) ? getXsrfToken() : null;
  if (xsrf) (defaultHeaders as Record<string, string>)['X-XSRF-TOKEN'] = xsrf;

  const response = await fetch(url, {
    ...options,
    credentials: 'include',
    headers: {
      ...defaultHeaders,
      ...options.headers,
    },
  });

  if (!response.ok) {
    let errorData: ApiErrorResponse;
    try {
      errorData = await response.json();
    } catch {
      errorData = {
        message: response.statusText || 'Unknown server error',
        code: 'server_error',
        request_id: response.headers.get('X-Request-Id') || '',
      };
    }
    throw new ApiClientError(errorData, response.status);
  }

  if (response.status === 204) {
    return {} as T;
  }

  return response.json() as Promise<T>;
}
