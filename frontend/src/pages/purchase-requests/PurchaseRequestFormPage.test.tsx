import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { mockApi } from '@/test/api-mock';
import { emptyPage, makeUser, renderApp } from '@/test/render';

const STAFF = ['dashboard.view', 'annual_plans.view', 'purchase_requests.view', 'purchase_requests.create'];

describe('Xarid so‘rovi formasi', () => {
  it('majburiy maydonlar to‘ldirilmasa saqlamaydi va xatolarni ko‘rsatadi', async () => {
    const api = mockApi({
      'GET /auth/me': { data: { data: makeUser(STAFF) } },
      'GET /nav-counts': { data: { data: { notifications: 0, inbox: 0 } } },
      'GET /annual-plans': { data: emptyPage },
    });
    renderApp('/purchase-requests/new');

    // Tasdiqlangan talabnoma yo‘q — foydalanuvchiga sabab tushuntiriladi
    expect(await screen.findByText(/faqat tasdiqlangan yillik talabnoma asosida yaratiladi/)).toBeInTheDocument();

    await userEvent.setup().click(screen.getByRole('button', { name: 'Qoralamani saqlash' }));

    expect((await screen.findAllByText('Majburiy maydon')).length).toBeGreaterThanOrEqual(3);
    expect(api.called('POST', '/purchase-requests')).toBe(false);
  });

  it('so‘rov yaratish ruxsati bo‘lmasa forma ochilmaydi', async () => {
    mockApi({
      'GET /auth/me': { data: { data: makeUser(['dashboard.view', 'purchase_requests.view']) } },
      'GET /nav-counts': { data: { data: { notifications: 0, inbox: 0 } } },
    });
    renderApp('/purchase-requests/new');
    expect(await screen.findByRole('heading', { name: 'Ruxsat yo‘q' })).toBeInTheDocument();
  });
});
