import axios, { AxiosError, type AxiosAdapter, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios';
import { api } from '@/api/client';

export interface MockReply {
  status?: number;
  data?: unknown;
}
type Handler = MockReply | ((config: InternalAxiosRequestConfig) => MockReply | Promise<MockReply>);

export interface ApiCall {
  method: string;
  url: string;
  params?: unknown;
  data?: unknown;
}

/**
 * API’ni axios adapter darajasida almashtiradi: interceptor’lar (CSRF, 401, ApiError) haqiqiy holicha ishlaydi.
 * Kalit: "GET /auth/me", "POST /auth/login". Topilmagan so‘rov 404 qaytaradi va calls’da qayd etiladi.
 */
export function mockApi(custom: Record<string, Handler>) {
  const routes: Record<string, Handler> = { 'GET /sanctum/csrf-cookie': { status: 204 }, ...custom };
  const calls: ApiCall[] = [];
  const adapter: AxiosAdapter = async (config) => {
    const method = (config.method ?? 'get').toUpperCase();
    const url = (config.url ?? '').replace(/^\/api\/v1/, '');
    calls.push({ method, url, params: config.params, data: typeof config.data === 'string' ? safeJson(config.data) : config.data });

    const handler = routes[`${method} ${url}`];
    const reply: MockReply = handler === undefined
      ? { status: 404, data: { message: `Mock yo‘q: ${method} ${url}`, code: 'not_found' } }
      : typeof handler === 'function' ? await handler(config) : handler;

    const response: AxiosResponse = { data: reply.data ?? {}, status: reply.status ?? 200, statusText: '', headers: {}, config, request: {} };
    if (response.status >= 400) {
      throw new AxiosError(`Request failed with status code ${response.status}`, 'ERR_BAD_RESPONSE', config, {}, response);
    }
    return response;
  };

  api.defaults.adapter = adapter;
  axios.defaults.adapter = adapter;
  // CSRF cookie bor deb hisoblanadi (POST oldidan /sanctum/csrf-cookie chaqirilmaydi)
  document.cookie = 'XSRF-TOKEN=test-token; path=/';

  return {
    calls,
    called: (method: string, url: string) => calls.some((c) => c.method === method && c.url === url),
  };
}

function safeJson(value: string): unknown {
  try {
    return JSON.parse(value);
  } catch {
    return value;
  }
}
