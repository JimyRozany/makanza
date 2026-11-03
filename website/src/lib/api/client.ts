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

export async function apiClient<T>(endpoint: string, options: RequestInit = {}): Promise<T> {
  const url = `${API_BASE_URL}${endpoint.startsWith('/') ? endpoint : `/${endpoint}`}`;

  const defaultHeaders: HeadersInit = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  };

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
