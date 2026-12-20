import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MantineProvider } from '@mantine/core';
import { Notifications } from '@mantine/notifications';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { vi } from 'vitest';
import { mockApi, type ApiCall } from '@/test/api-mock';
import { theme } from '@/theme';
import type { PurchaseRequest, PurchaseRequestItem, SimilarStockRow } from '@/types/api';
import { StockModal } from './RequestItemsTab';

const request = { id: 1, can: { reserve: true } } as unknown as PurchaseRequest;
const item = {
  id: 5, name: 'Printer HP 1010', specifications: null, catalog_item_id: 10, catalog_item: { id: 10, code: 'P-10', name: 'Printer HP 1010', specifications_text: null },
  unit_id: 3, unit: { id: 3, name: 'dona', short_name: 'dona' }, quantity: '10', reserved_quantity: '0',
} as unknown as PurchaseRequestItem;

const row = (o: Partial<SimilarStockRow>): SimilarStockRow => ({
  catalog_item_id: 20, code: 'P-20', name: 'Printer HP 1020', unit: 'dona', unit_id: 3, warehouse_id: 2, warehouse: 'Markaziy ombor',
  available_quantity: '15.000', score: 80, same_unit: true, ...o,
});

const exact = { catalog_item_id: 10, warehouses: [{ warehouse_id: 1, warehouse: 'Asosiy ombor', quantity: '5.000', reserved_quantity: '0.000', available_quantity: '5.000' }], total_available: '5.000', checked_at: null };

function setup(results: SimilarStockRow[] | (() => SimilarStockRow[]), extra: Parameters<typeof mockApi>[0] = {}) {
  const api = mockApi({
    'POST /purchase-requests/1/items/5/stock-check': { data: { data: exact } },
    'GET /purchase-requests/1/items/5/similar-stock': (config) => ({
      data: { data: { query: (config.params as { q?: string } | undefined)?.q ?? 'printer hp 1010', results: typeof results === 'function' ? results() : results } },
    }),
    'POST /purchase-requests/1/items/5/reserve': { data: {} },
    ...extra,
  });
  render(
    <MantineProvider theme={theme}>
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } })}>
        <Notifications />
        <StockModal request={request} item={item} onClose={vi.fn()} onChanged={vi.fn()} />
      </QueryClientProvider>
    </MantineProvider>,
  );
  return api;
}

const similarCalls = (calls: ApiCall[]) => calls.filter((c) => c.method === 'GET' && c.url.endsWith('/similar-stock'));

describe('StockModal o‘xshash TMBlar', () => {
  it('o‘xshash qatorlarni va boshlang‘ich qidiruv matnini ko‘rsatadi', async () => {
    setup([row({})]);
    expect(await screen.findByText('Printer HP 1020')).toBeInTheDocument();
    expect(screen.getByText('Markaziy ombor')).toBeInTheDocument();
    expect(screen.getByText(/15 dona/)).toBeInTheDocument();
    expect(screen.getByText('80%')).toBeInTheDocument();
    await waitFor(() => expect(screen.getByLabelText('Qidiruv')).toHaveValue('printer hp 1010'));
  });

  it('qidiruv matni o‘zgarsa debounce’dan keyin ?q= bilan qayta so‘raydi', async () => {
    const api = setup([row({})]);
    await screen.findByText('Printer HP 1020');
    const user = userEvent.setup();
    const input = screen.getByLabelText('Qidiruv');
    await user.clear(input);
    await user.type(input, 'kartrij');
    await waitFor(() => expect(similarCalls(api.calls).some((c) => (c.params as { q?: string })?.q === 'kartrij')).toBe(true));
  });

  it('boshqa birlikdagi va qoldig‘i 0 bo‘lgan qator radiosi o‘chirilgan', async () => {
    setup([row({ catalog_item_id: 21, name: 'Boshqa birlik', same_unit: false }), row({ catalog_item_id: 22, name: 'Qoldiqsiz', available_quantity: '0.000' }), row({ catalog_item_id: 23, name: 'Yaxshi' })]);
    await screen.findByText('Yaxshi');
    expect(screen.getByRole('radio', { name: 'Boshqa birlik — Markaziy ombor' })).toBeDisabled();
    expect(screen.getByRole('radio', { name: 'Qoldiqsiz — Markaziy ombor' })).toBeDisabled();
    expect(screen.getByRole('radio', { name: 'Yaxshi — Markaziy ombor' })).toBeEnabled();
  });

  it('o‘xshash qator tanlansa rezervda catalog_item_id yuboriladi', async () => {
    const api = setup([row({})]);
    await screen.findByText('Printer HP 1020');
    const user = userEvent.setup();
    await user.click(screen.getByRole('radio', { name: 'Printer HP 1020 — Markaziy ombor' }));
    await user.click(screen.getByRole('checkbox'));
    await user.click(screen.getByRole('button', { name: 'Band qilish' }));
    await waitFor(() => expect(api.called('POST', '/purchase-requests/1/items/5/reserve')).toBe(true));
    const post = api.calls.find((c) => c.url.endsWith('/reserve'))!;
    expect(post.data).toMatchObject({ warehouse_id: 2, catalog_item_id: 20, match_confirmed: true });
  });

  it('aniq moslik tanlansa catalog_item_id yuborilmaydi', async () => {
    const api = setup([row({})]);
    await screen.findByText('Printer HP 1020');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('radio', { name: 'Asosiy ombor' }));
    await user.click(screen.getByRole('checkbox'));
    await user.click(screen.getByRole('button', { name: 'Band qilish' }));
    await waitFor(() => expect(api.called('POST', '/purchase-requests/1/items/5/reserve')).toBe(true));
    const post = api.calls.find((c) => c.url.endsWith('/reserve'))!;
    expect(post.data).toMatchObject({ warehouse_id: 1 });
    expect(post.data).not.toHaveProperty('catalog_item_id');
  });

  it('natija bo‘lmasa xabar chiqadi', async () => {
    setup([]);
    expect(await screen.findByText('O‘xshash TMB topilmadi')).toBeInTheDocument();
  });

  it('aniq moslik belgilangandan so‘ng o‘xshash qator tanlansa belgi tushadi va Band qilish o‘chiq', async () => {
    setup([row({})]);
    await screen.findByText('Printer HP 1020');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('radio', { name: 'Asosiy ombor' }));
    await user.click(screen.getByRole('checkbox'));
    expect(screen.getByRole('checkbox')).toBeChecked();
    await user.click(screen.getByRole('radio', { name: 'Printer HP 1020 — Markaziy ombor' }));
    expect(screen.getByRole('checkbox')).not.toBeChecked();
    expect(screen.getByRole('button', { name: 'Band qilish' })).toBeDisabled();
    expect(screen.getByText(/so‘rovdagi band emas/)).toBeInTheDocument();
  });

  it('qidiruv natijasidan tanlangan qator chiqib ketsa blok yashirinadi va qator qaytsa tanlanmaydi', async () => {
    let rows = [row({})];
    setup(() => rows);
    await screen.findByText('Printer HP 1020');
    const user = userEvent.setup();
    await user.click(screen.getByRole('radio', { name: 'Printer HP 1020 — Markaziy ombor' }));
    expect(screen.getByRole('button', { name: 'Band qilish' })).toBeInTheDocument();
    rows = [];
    await user.type(screen.getByLabelText('Qidiruv'), 'a');
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Band qilish' })).not.toBeInTheDocument());
    rows = [row({})];
    await user.type(screen.getByLabelText('Qidiruv'), 'b');
    await screen.findByText('Printer HP 1020');
    expect(screen.queryByRole('button', { name: 'Band qilish' })).not.toBeInTheDocument();
    expect(screen.getByRole('radio', { name: 'Printer HP 1020 — Markaziy ombor' })).not.toBeChecked();
  });
});
