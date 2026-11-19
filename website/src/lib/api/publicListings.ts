const apiBase = process.env.API_INTERNAL_URL || 'http://localhost:8000/api/v1';

export function publicApiUrl(path: string) {
  return `${apiBase.replace(/\/$/, '')}${path.startsWith('/') ? path : `/${path}`}`;
}
