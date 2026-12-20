import { screen } from '@testing-library/react';
import { mockApi } from '@/test/api-mock';
import { emptyPage, makeUser, renderApp } from '@/test/render';

describe('Xarid so‘rovlari ro‘yxati', () => {
  it('?status= parametri boshlang‘ich filtr sifatida serverga yuboriladi', async () => {
    const api = mockApi({
      'GET /auth/me': { data: { data: makeUser(['dashboard.view', 'purchase_requests.view']) } },
      'GET /nav-counts': { data: { data: { notifications: 0, inbox: 0 } } },
      'GET /lookups': { data: { data: {} } },
      'GET /purchase-requests': { data: emptyPage },
    });
    renderApp('/purchase-requests?status=procurement_agreed');

    await screen.findByRole('heading', { name: 'Xarid so‘rovlari' });
    const listCalls = api.calls.filter((c) => c.method === 'GET' && c.url === '/purchase-requests');
    expect(listCalls.length).toBeGreaterThan(0);
    expect(JSON.stringify(listCalls[0].params)).toContain('procurement_agreed');
  });
});
