import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { mockApi } from '@/test/api-mock';
import { makeUser, renderApp } from '@/test/render';
import type { AppNotification } from '@/types/api';

const notification: AppNotification = {
  id: '0b6f2a7e-1111-4c1e-9d1f-2d6a4b9e0001',
  event: 'request.returned',
  title: 'So‘rov qaytarildi',
  body: null,
  number: 'PR-2026-000004',
  subject_title: 'Qo‘shimcha monitorlar',
  status_label: 'Qaytarilgan',
  actor: 'Toshmatov Jasur',
  comment: 'Avval ombordan rezerv qiling',
  link: '/purchase-requests/4',
  read_at: null,
  created_at: '2026-12-19T09:40:00Z',
};

describe('Bildirishnomalar: yuklanish, xato va amal holatlari', () => {
  it('API xatosida xato holatini ko‘rsatadi va «Qayta urinish» bilan qayta yuklaydi', async () => {
    let attempts = 0;
    mockApi({
      'GET /auth/me': { data: { data: makeUser(['dashboard.view']) } },
      'GET /nav-counts': { data: { data: { notifications: 1, inbox: 0 } } },
      'GET /notifications': () => (++attempts === 1
        ? { status: 500, data: { message: 'Server xatosi', code: 'server_error' } }
        : { data: { data: [notification], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1, from: 1, to: 1 } } }),
    });
    renderApp('/notifications');

    expect(await screen.findByText('Ma’lumotlarni yuklab bo‘lmadi')).toBeInTheDocument();
    await userEvent.setup().click(screen.getByRole('button', { name: 'Qayta urinish' }));

    expect(await screen.findByText('So‘rov qaytarildi')).toBeInTheDocument();
    expect(screen.getByText('«Avval ombordan rezerv qiling»')).toBeInTheDocument();
    expect(attempts).toBe(2);
  });

  it('bildirishnoma bosilganda o‘qilgan deb belgilanadi va hujjatga o‘tadi', async () => {
    const api = mockApi({
      'GET /auth/me': { data: { data: makeUser(['dashboard.view', 'purchase_requests.view']) } },
      'GET /nav-counts': { data: { data: { notifications: 1, inbox: 0 } } },
      'GET /notifications': { data: { data: [notification], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1, from: 1, to: 1 } } },
      [`POST /notifications/${notification.id}/read`]: { data: { data: { ok: true } } },
    });
    const { router } = renderApp('/notifications');

    await userEvent.setup().click(await screen.findByRole('button', { name: 'So‘rov qaytarildi' }));

    await waitFor(() => expect(router.state.location.pathname).toBe('/purchase-requests/4'));
    expect(api.called('POST', `/notifications/${notification.id}/read`)).toBe(true);
  });
});
