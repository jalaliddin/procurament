import { api, ApiError, toApiError } from '@/api/client';
import { mockApi } from '@/test/api-mock';
import axios, { AxiosError } from 'axios';

describe('API client xatolarni yagona ko‘rinishga keltiradi', () => {
  it('422 javobni maydon xatolari bilan ApiError’ga aylantiradi', async () => {
    mockApi({ 'POST /purchase-requests': { status: 422, data: { message: 'Validatsiya xatosi', code: 'validation_error', errors: { title: ['Majburiy'] } } } });
    const error = await api.post('/purchase-requests', {}).catch((e: unknown) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({ status: 422, code: 'validation_error', errors: { title: ['Majburiy'] } });
  });

  it('401 da sessiya tugagani haqida hodisa yuboradi', async () => {
    mockApi({ 'GET /purchase-requests': { status: 401, data: { message: 'Tizimga kirish talab qilinadi', code: 'unauthenticated' } } });
    const listener = vi.fn();
    window.addEventListener('auth:unauthenticated', listener);
    await api.get('/purchase-requests').catch(() => undefined);
    window.removeEventListener('auth:unauthenticated', listener);
    expect(listener).toHaveBeenCalledTimes(1);
  });

  it('419 (CSRF eskirgan) da tokenni yangilab bir marta qayta urinadi', async () => {
    let attempts = 0;
    const mock = mockApi({
      'POST /comments': () => (++attempts === 1 ? { status: 419, data: { message: 'CSRF', code: 'csrf' } } : { data: { ok: true } }),
      'GET /sanctum/csrf-cookie': { status: 204 },
    });
    const response = await api.post('/comments', { body: 'x' });
    expect(response.data).toEqual({ ok: true });
    expect(attempts).toBe(2);
    expect(mock.called('GET', '/sanctum/csrf-cookie')).toBe(true);
  });

  it('tarmoq xatosini tushunarli xabarga aylantiradi', () => {
    const error = toApiError(new AxiosError('Network Error', 'ERR_NETWORK', { headers: new axios.AxiosHeaders() }));
    expect(error.status).toBe(0);
    expect(error.code).toBe('network_error');
    expect(error.message).toContain('Server bilan aloqa yo‘q');
  });
});
