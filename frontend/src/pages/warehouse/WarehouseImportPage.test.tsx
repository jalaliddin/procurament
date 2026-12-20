import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { mockApi } from '@/test/api-mock';
import { emptyPage, makeUser, renderApp } from '@/test/render';

const MANAGER = ['dashboard.view', 'warehouses.view', 'stock.view', 'stock.manage'];

const warehouse = { id: 5, organization_id: 1, name: 'Markaziy ombor', code: 'WH-1', address: null, manager_id: null, is_active: true, can_manage_stock: true, created_at: '2026-01-01T00:00:00Z' };

const batch = {
  id: 77, type: 'stock_report_1c', target_type: 'warehouse', target_id: 5, status: 'previewed', status_label: 'Tekshirildi', original_name: 'Склад.xls',
  total_rows: 2, valid_rows: 2, error_rows: 0, duplicate_rows: 0, imported_rows: 0, skipped_rows: 0, failed_rows: 0, duplicate_strategy: null,
  error_message: null, can_manage: true, created_at: '2026-12-20T10:00:00Z', completed_at: null, result: null,
  summary: {
    created: 1, increase: 0, decrease: 1, unchanged: 0, section: 'Sklad 2', report_date: '2026-09-14', sections_total: 2,
    zeroed_count: 1, zeroed: [{ code: 'KT-0001', name: 'Eski tovar', quantity: '3.000', reserved: '0.000' }], kept_count: 0, kept: [],
  },
};

describe('Ombor qoldiqlari importi (1C hisoboti)', () => {
  it('faylda bir nechta ombor bo‘lsa bo‘limni so‘raydi va tanlangan bo‘lim bilan qayta yuklaydi', async () => {
    const sections: (string | null)[] = [];
    const api = mockApi({
      'GET /auth/me': { data: { data: makeUser(MANAGER) } },
      'GET /nav-counts': { data: { data: { notifications: 0, inbox: 0 } } },
      'GET /warehouses/5': { data: { data: warehouse } },
      'GET /imports': { data: emptyPage },
      'GET /imports/77': { data: { data: batch } },
      'GET /imports/77/rows': { data: emptyPage },
      'POST /imports': (config) => {
        const form = config.data as FormData;
        sections.push(form.get('section') as string | null);
        return form.get('section') === null
          ? { status: 422, data: { message: 'Faylda 2 ta ombor bo‘limi bor. «Markaziy ombor» omboriga qaysi bo‘lim yozilishini tanlang.', code: 'section_required', details: { sections: [
            { index: 0, title: 'Kladovshchik-2', date: '2026-09-14', items: 612 },
            { index: 1, title: 'Sklad 2', date: '2026-09-14', items: 345 },
          ] } } }
          : { status: 201, data: { data: batch } };
      },
    });
    const user = userEvent.setup();
    renderApp('/warehouses/5/import');

    expect(await screen.findByText(/Qoldiq hisobotdagi miqdorga tenglashtiriladi/)).toBeInTheDocument();
    const input = document.querySelector('input[type="file"]') as HTMLInputElement;
    await user.upload(input, new File(['x'], 'Склад.xls', { type: 'application/vnd.ms-excel' }));

    expect(await screen.findByText(/omboriga qaysi bo‘lim yozilishini tanlang/)).toBeInTheDocument();
    const check = screen.getByRole('button', { name: 'Shu bo‘limni tekshirish' });
    expect(check).toBeDisabled();
    await user.click(screen.getByRole('radio', { name: /«Sklad 2» — 345 ta pozitsiya, 14\.09\.2026 holatiga/ }));
    await user.click(check);

    expect(await screen.findByText('«Sklad 2» bo‘limi, 14.09.2026 holatiga')).toBeInTheDocument();
    expect(screen.getByText('Hisobotda yo‘q — qoldig‘i 0 bo‘ladi: 1 ta')).toBeInTheDocument();
    expect(screen.getByText(/Eski tovar/)).toBeInTheDocument();
    await waitFor(() => expect(sections).toEqual([null, '1']));
    expect(api.called('POST', '/imports/77/confirm')).toBe(false);
  });
});
