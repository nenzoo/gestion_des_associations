import axios from 'axios';

const API_BASE_URL = (
  import.meta.env.VITE_API_URL || 'http://localhost:8000'
).replace(/\/+$/, '');

export const apiClient = axios.create({
  baseURL: API_BASE_URL,
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
});

apiClient.interceptors.request.use((config) => {
  if (config.data instanceof FormData) {
    if (typeof config.headers?.delete === 'function') {
      config.headers.delete('Content-Type');
    } else if (config.headers) {
      delete config.headers['Content-Type'];
    }
  }
  return config;
});

export async function ensureCsrfCookie() {
  await apiClient.get('/sanctum/csrf-cookie');
}

export function extractApiError(
  error,
  fallbackMessage = 'Une erreur est survenue. Merci de réessayer.'
) {
  const status = error?.response?.status ?? null;
  const data = error?.response?.data ?? null;
  const validationErrors =
    data && typeof data.errors === 'object' && data.errors !== null
      ? data.errors
      : null;

  let firstValidationMessage = null;
  let firstValidationField = null;
  if (validationErrors) {
    const entries = Object.entries(validationErrors);
    if (entries.length > 0) {
      const [fieldName, messages] = entries[0];
      firstValidationField = fieldName;
      if (Array.isArray(messages) && messages.length > 0) {
        firstValidationMessage = String(messages[0]);
      }
    }
  }

  const message =
    firstValidationMessage ||
    (typeof data?.message === 'string' && data.message.trim()
      ? data.message.trim()
      : null) ||
    (status === 419
      ? 'La session de sécurité CSRF a expiré. Recharge la page et réessaie.'
      : status === 401
      ? 'Authentification requise ou identifiants invalides.'
      : status === 403
      ? 'Accès refusé pour ton compte.'
      : fallbackMessage);

  return {
    ok: false,
    status,
    code: data?.code || (status === 401 ? 'UNAUTHENTICATED' : null),
    field: data?.field || firstValidationField || null,
    error: message,
    errors: validationErrors,
    data,
  };
}
