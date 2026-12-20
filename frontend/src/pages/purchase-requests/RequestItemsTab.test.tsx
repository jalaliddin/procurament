import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MantineProvider } from '@mantine/core';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { vi } from 'vitest';
import { mockApi } from '@/test/api-mock';
import { theme } from '@/theme';
import type { PurchaseRequest, PurchaseRequestItem } from '@/types/api';
import { RequestItemsTab } from './RequestItemsTab';

const baseItem = {
  id: 5, annual_plan_item_id: 1, name: 'Printer HP 1010', specifications: null, catalog_item_id: null, catalog_item: null,
  unit: { id: 3, name: 'dona', short_name: 'dona' }, quantity: '10', reserved_quantity: '0', purchase_quantity: '10',
  stock_available_quantity: null, reservations: [],
} as unknown as PurchaseRequestItem;

function setup(item: PurchaseRequestItem, extra: Parameters<typeof mockApi>[0] = {}) {
  const request = { id: 1, items: [item], currency: 'UZS', can: { reserve: true, stock_check: true } } as unknown as PurchaseRequest;
  const api = mockApi({
    'POST /purchase-requests/1/items/5/stock-check': { data: { data: { catalog_item_id: null, warehouses: [], total_available: '0', checked_at: null } } },
    'GET /purchase-requests/1/items/5/similar-stock': { data: { data: { query: 'printer', results: [{
      catalog_item_id: 20, code: 'P-20', name: 'Printer HP 1020', unit: 'dona', unit_id: 3, warehouse_id: 2, warehouse: 'Markaziy ombor', available_quantity: '15.000', score: 80, same_unit: true,
    }] } } },
    ...extra,
  });
  render(
    <MantineProvider theme={theme}>
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <RequestItemsTab request={request} onChanged={vi.fn()} />
      </QueryClientProvider>
    </MantineProvider>,
  );
  return api;
}

describe('RequestItemsTab', () => {
  it('katalogsiz bandda ham ombor tugmasi bor va modalda o‘xshash qatorlar ochiladi', async () => {
    const api = setup(baseItem);
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Ombor / rezerv' }));
    expect(await screen.findByText('Printer HP 1020')).toBeInTheDocument();
    expect(await screen.findByText(/faol omborlarda mavjud emas/)).toBeInTheDocument();
    expect(api.called('POST', '/purchase-requests/1/items/5/stock-check')).toBe(false);
  });

  it('o‘xshash TMB so‘rovi xato bersa «topilmadi» emas, xato matni chiqadi', async () => {
    setup(baseItem, { 'GET /purchase-requests/1/items/5/similar-stock': { status: 500, data: { message: 'x' } } });
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Ombor / rezerv' }));
    expect(await screen.findByText('O‘xshash TMBlarni yuklab bo‘lmadi')).toBeInTheDocument();
    expect(screen.queryByText('O‘xshash TMB topilmadi')).not.toBeInTheDocument();
  });

  it('boshqa TMB band qilingan bo‘lsa chipda o‘rnini bosgan TMB nomi ko‘rinadi', () => {
    const item = {
      ...baseItem, catalog_item_id: 10, catalog_item: { id: 10, code: 'P-10', name: 'Printer HP 1010' }, stock_available_quantity: null,
      reservations: [{ id: 1, status: 'active', status_label: 'Faol', quantity: '3', issued_quantity: '0', warehouse: { id: 1, name: 'Asosiy ombor' }, catalog_item: { id: 20, code: 'P-20', name: 'Printer HP 1020', unit: 'dona' } }],
    } as unknown as PurchaseRequestItem;
    setup(item);
    expect(screen.getByText(/Printer HP 1020\)/)).toBeInTheDocument();
  });
});
