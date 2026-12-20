import axios, { AxiosError, type AxiosRequestConfig } from 'axios';

/**
 * Yagona API client. Sanctum SPA: sessiya cookie + XSRF-TOKEN.
 * Barcha xatolar ApiError ko‘rinishiga keltiriladi.
 */
export const api = axios.create({
  baseURL: '/api/v1',
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
});

export class ApiError extends Error {
  status: number;
  code: string;
  errors: Record<string, string[]>;
  details: Record<string, unknown>;

  constructor(message: string, status: number, code = 'error', errors: Record<string, string[]> = {}, details: Record<string, unknown> = {}) {
    super(message);
    this.status = status;
    this.code = code;
    this.errors = errors;
    this.details = details;
  }
}

let csrfPromise: Promise<unknown> | null = null;

export function ensureCsrfCookie(force = false): Promise<unknown> {
  const hasCookie = document.cookie.split('; ').some((c) => c.startsWith('XSRF-TOKEN='));
  if (hasCookie && !force) return Promise.resolve();
  csrfPromise ??= axios.get('/sanctum/csrf-cookie', { withCredentials: true }).finally(() => {
    csrfPromise = null;
  });
  return csrfPromise;
}

api.interceptors.request.use(async (config) => {
  const method = (config.method ?? 'get').toLowerCase();
  if (!['get', 'head', 'options'].includes(method)) {
    await ensureCsrfCookie();
  }
  return config;
});

api.interceptors.response.use(
  (response) => response,
  async (error: AxiosError<{ message?: string; code?: string; errors?: Record<string, string[]> }>) => {
    const config = error.config as (AxiosRequestConfig & { _retried?: boolean }) | undefined;
    const status = error.response?.status ?? 0;

    // CSRF token eskirgan bo‘lsa — bir marta yangilab qayta urinamiz
    if (status === 419 && config && !config._retried) {
      config._retried = true;
      await ensureCsrfCookie(true);
      return api.request(config);
    }
    if (status === 401) {
      window.dispatchEvent(new CustomEvent('auth:unauthenticated'));
    }

    throw toApiError(error);
  },
);

export function toApiError(error: unknown): ApiError {
  if (error instanceof ApiError) return error;
  if (axios.isAxiosError(error)) {
    const data = error.response?.data as { message?: string; code?: string; errors?: Record<string, string[]>; details?: Record<string, unknown> } | Blob | undefined;
    const status = error.response?.status ?? 0;
    if (!error.response) {
      return new ApiError('Server bilan aloqa yo‘q. Internet aloqasini tekshiring.', 0, 'network_error');
    }
    if (data && !(data instanceof Blob) && typeof data === 'object') {
      return new ApiError(data.message ?? 'Xatolik yuz berdi', status, data.code, data.errors ?? {}, data.details ?? {});
    }
    return new ApiError('Xatolik yuz berdi', status);
  }
  return new ApiError(error instanceof Error ? error.message : 'Noma’lum xatolik', 0);
}

/** Blob javobdagi xatoni o‘qish (fayl yuklab olishda). */
export async function blobErrorMessage(error: unknown): Promise<string> {
  if (axios.isAxiosError(error) && error.response?.data instanceof Blob) {
    try {
      const json = JSON.parse(await error.response.data.text());
      return json.message ?? 'Faylni yuklab bo‘lmadi';
    } catch {
      return 'Faylni yuklab bo‘lmadi';
    }
  }
  return toApiError(error).message;
}

/** Faylni yuklab olish (auth cookie bilan) */
export async function downloadFile(url: string, params?: Record<string, unknown>, fallbackName = 'fayl'): Promise<void> {
  const response = await api.get(url, { params, responseType: 'blob' }).catch(async (e) => {
    throw new ApiError(await blobErrorMessage(e.cause ?? e), 400);
  });
  const disposition = String(response.headers['content-disposition'] ?? '');
  const match = /filename\*=UTF-8''([^;]+)|filename="?([^";]+)"?/i.exec(disposition);
  const name = match ? decodeURIComponent(match[1] ?? match[2]) : fallbackName;
  const href = URL.createObjectURL(response.data as Blob);
  const link = document.createElement('a');
  link.href = href;
  link.download = name;
  document.body.appendChild(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(href), 1000);
}

/** Faylni yangi oynada ochish (PDF ko‘rish) */
export async function openFile(url: string): Promise<void> {
  const response = await api.get(url, { responseType: 'blob' });
  const href = URL.createObjectURL(response.data as Blob);
  window.open(href, '_blank', 'noopener');
  setTimeout(() => URL.revokeObjectURL(href), 60_000);
}
