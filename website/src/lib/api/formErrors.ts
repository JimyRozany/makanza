import type { FieldValues, Path, UseFormSetError } from 'react-hook-form';
import { ApiClientError } from './client';

/** Maps a Laravel validation error onto form fields; returns a global message for everything else. */
export function applyApiErrors<T extends FieldValues>(
  err: unknown,
  setError: UseFormSetError<T>,
  fields: readonly string[],
): string | null {
  if (!(err instanceof ApiClientError)) return 'An unexpected error occurred. Please try again.';

  if (err.statusCode === 429) return 'Too many attempts. Please wait a moment and try again.';

  let mapped = false;
  if (err.errors) {
    for (const [field, messages] of Object.entries(err.errors)) {
      if (fields.includes(field)) {
        setError(field as Path<T>, { message: messages[0] });
        mapped = true;
      }
    }
  }
  return mapped ? null : err.message || 'Something went wrong. Please try again.';
}
