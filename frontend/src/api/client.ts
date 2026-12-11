import type { ApiErrorEnvelope } from './types';

export class ApiRequestError extends Error {
  readonly status: number;
  readonly envelope: ApiErrorEnvelope | null;

  constructor(status: number, envelope: ApiErrorEnvelope | null, message: string) {
    super(message);
    this.name = 'ApiRequestError';
    this.status = status;
    this.envelope = envelope;
  }
}

const API_URL = import.meta.env.VITE_API_URL.replace(/\/+$/, '');

export async function getJson<T>(path: string): Promise<T> {
  const response = await fetch(`${API_URL}${path}`);

  if (!response.ok) {
    let envelope: ApiErrorEnvelope | null = null;
    try {
      envelope = (await response.json()) as ApiErrorEnvelope;
    } catch {
      envelope = null;
    }

    throw new ApiRequestError(
      response.status,
      envelope,
      envelope?.message ?? `A requisição falhou com status ${response.status}.`,
    );
  }

  return (await response.json()) as T;
}
