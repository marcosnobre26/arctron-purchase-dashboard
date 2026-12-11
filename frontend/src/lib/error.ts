import { ApiRequestError } from '../api/client';

export function errorMessage(error: unknown): string {
  if (error instanceof ApiRequestError) {
    const parts = [error.message];
    const details = error.envelope?.details;
    if (details) {
      for (const [key, value] of Object.entries(details)) {
        parts.push(`${key}: ${value}`);
      }
    }
    return parts.join(' — ');
  }
  return error instanceof Error ? error.message : 'Erro inesperado.';
}
