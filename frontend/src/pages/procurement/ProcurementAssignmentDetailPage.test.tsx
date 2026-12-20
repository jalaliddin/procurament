import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MantineProvider } from '@mantine/core';
import { DatesProvider } from '@mantine/dates';
import { Notifications } from '@mantine/notifications';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter, Route, Routes } from 'react-router';
import { mockApi } from '@/test/api-mock';
import { theme } from '@/theme';
import type { ProcurementAssignment } from '@/types/api';
import { ProcurementAssignmentDetailPage } from './ProcurementAssignmentDetailPage';

const base = {
  id: 5,
  number: 'TOP-5',
  status: 'new',
  status_label: 'Yangi',
  letter_date: null,
  due_date: null,
  delay_days: 0,
  total_amount: '1000',
  currency: 'UZS',
  accepted_at: null,
  completed_at: null,
  ssc_organization: { id: 3, name: 'SSC' },
  responsible: { id: 9, name: 'Ali' },
  request: { id: 7, number: 'SO-7', title: 'Noutbuklar', status_label: 'SSCda', status_color: 'blue', organization: null, department: null, requester: null },
  stages: [],
  edo_letter: { number: '12-345', date: '2026-12-01', files: [{ id: 1, title: 'x', original_name: 'xat.pdf', size: 1024, download_url: '/f/1' }] },
  can: { accept: true, change_responsible: true, manage: false, complete: false, regenerate_letter: false, attach: false, comment: false, view_request: false, return: true },
} as unknown as ProcurementAssignment;

function setup(overrides: Partial<ProcurementAssignment> = {}, extra: Parameters<typeof mockApi>[0] = {}) {
  const assignment = { ...base, ...overrides, can: { ...base.can, ...(overrides.can ?? {}) } };
  const api = mockApi({
    'GET /procurement-assignments/5': { data: { data: assignment } },
    'GET /ssc-users': { data: { data: [{ id: 9, name: 'Ali', position: null }] } },
    'POST /procurement-assignments/5/accept': { data: { data: assignment } },
    'PUT /procurement-assignments/5/responsible': { data: { data: assignment } },
    'POST /procurement-assignments/5/return': { data: { data: assignment } },
    ...extra,
  });
  render(
    <MantineProvider theme={theme}>
      <DatesProvider settings={{ locale: 'uz-latn', firstDayOfWeek: 1 }}>
        <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } })}>
          <Notifications />
          <MemoryRouter initialEntries={['/procurement/5']}>
            <Routes><Route path="/procurement/:id" element={<ProcurementAssignmentDetailPage />} /></Routes>
          </MemoryRouter>
        </QueryClientProvider>
      </DatesProvider>
    </MantineProvider>,
  );
  return api;
}

async function pickResponsible(user: ReturnType<typeof userEvent.setup>, dialog: HTMLElement) {
  const select = await within(dialog).findByRole('combobox', { name: /Mas’ul/ });
  await waitFor(() => expect(select).toBeEnabled());
  await user.click(select);
  await user.click(await screen.findByText('Ali', { selector: '.mantine-Select-option span' }));
}

describe('ProcurementAssignmentDetailPage', () => {
  it('EDO xati kartochkasi va faqat can.return bo‘lganda «Qaytarish» tugmasi ko‘rinadi', async () => {
    setup();
    expect(await screen.findByText('xat.pdf')).toBeInTheDocument();
    expect(screen.getByText('12-345')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Qaytarish' })).toBeInTheDocument();
  });

  it('can.return false bo‘lsa «Qaytarish» tugmasi yo‘q, edo_letter null bo‘lsa karta yo‘q', async () => {
    setup({ edo_letter: null, can: { return: false } as ProcurementAssignment['can'] });
    await screen.findByText('Noutbuklar');
    expect(screen.queryByRole('button', { name: 'Qaytarish' })).not.toBeInTheDocument();
    expect(screen.queryByText('xat.pdf')).not.toBeInTheDocument();
  });

  it('qabul qilishda checkbox belgilanmaguncha tugma o‘chiq va so‘rovga letter_verified: true ketadi', async () => {
    const api = setup();
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Qabul qilish' }));
    const dialog = await screen.findByRole('dialog');
    await pickResponsible(user, dialog);

    const submit = within(dialog).getByRole('button', { name: 'Qabul qilish' });
    expect(submit).toBeDisabled();
    await user.click(within(dialog).getByRole('checkbox', { name: 'EDO xati so‘rovga mos' }));
    expect(submit).toBeEnabled();
    await user.click(submit);

    await waitFor(() => expect(api.called('POST', '/procurement-assignments/5/accept')).toBe(true));
    const call = api.calls.find((c) => c.url === '/procurement-assignments/5/accept')!;
    expect(call.data).toMatchObject({ responsible_id: 9, letter_verified: true });
  });

  it('edo_letter bo‘lmasa checkbox yo‘q va so‘rovga letter_verified ketmaydi', async () => {
    const api = setup({ edo_letter: null });
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Qabul qilish' }));
    const dialog = await screen.findByRole('dialog');
    await pickResponsible(user, dialog);
    expect(within(dialog).queryByRole('checkbox')).not.toBeInTheDocument();
    const submit = within(dialog).getByRole('button', { name: 'Qabul qilish' });
    expect(submit).toBeEnabled();
    await user.click(submit);

    await waitFor(() => expect(api.called('POST', '/procurement-assignments/5/accept')).toBe(true));
    const call = api.calls.find((c) => c.url === '/procurement-assignments/5/accept')!;
    expect(call.data).toMatchObject({ responsible_id: 9 });
    expect(call.data).not.toHaveProperty('letter_verified');
  });

  it('SSC qaytargan topshiriqda «so‘rov bekor qilindi» emas, bo‘limga qaytarilgani aytiladi', async () => {
    setup({ status: 'cancelled', status_label: 'Bekor qilingan', request: { ...base.request, status: 'procurement_agreed' } as ProcurementAssignment['request'] });
    expect(await screen.findByText(/bo‘limga qaytarilgan/)).toBeInTheDocument();
    expect(screen.queryByText(/xarid so‘rovi bekor qilindi/)).not.toBeInTheDocument();
  });

  it('so‘rov ham bekor qilingan bo‘lsa eski matn ko‘rsatiladi', async () => {
    setup({ status: 'cancelled', status_label: 'Bekor qilingan', request: { ...base.request, status: 'cancelled' } as ProcurementAssignment['request'] });
    expect(await screen.findByText(/xarid so‘rovi bekor qilindi/)).toBeInTheDocument();
  });

  it('server letter_verified xatosi checkbox ostida ko‘rsatiladi', async () => {
    setup({}, {
      'POST /procurement-assignments/5/accept': { status: 422, data: { message: 'Xato', code: 'validation_failed', errors: { letter_verified: ['EDO xatini tasdiqlang'] } } },
    });
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Qabul qilish' }));
    const dialog = await screen.findByRole('dialog');
    await pickResponsible(user, dialog);
    await user.click(within(dialog).getByRole('checkbox', { name: 'EDO xati so‘rovga mos' }));
    await user.click(within(dialog).getByRole('button', { name: 'Qabul qilish' }));
    expect(await within(dialog).findByText('EDO xatini tasdiqlang')).toBeInTheDocument();
  });

  it('mas’ulni almashtirishda letter_verified yuborilmaydi va checkbox yo‘q', async () => {
    const api = setup();
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Amallar' }));
    await user.click(await screen.findByRole('menuitem', { name: 'Mas’ulni almashtirish' }));
    const dialog = await screen.findByRole('dialog');
    expect(within(dialog).queryByRole('checkbox')).not.toBeInTheDocument();
    const save = within(dialog).getByRole('button', { name: 'Saqlash' });
    await waitFor(() => expect(save).toBeEnabled());
    await user.click(save);

    await waitFor(() => expect(api.called('PUT', '/procurement-assignments/5/responsible')).toBe(true));
    const call = api.calls.find((c) => c.method === 'PUT')!;
    expect(call.data).not.toHaveProperty('letter_verified');
  });

  it('qaytarishda izohsiz tugma o‘chiq, izoh bilan { comment } yuboriladi', async () => {
    const api = setup();
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Qaytarish' }));
    const dialog = await screen.findByRole('dialog');
    const submit = within(dialog).getByRole('button', { name: 'Qaytarish' });
    expect(submit).toBeDisabled();
    await user.type(within(dialog).getByRole('textbox', { name: /Izoh/ }), 'Xat mos emas');
    expect(submit).toBeEnabled();
    await user.click(submit);

    await waitFor(() => expect(api.called('POST', '/procurement-assignments/5/return')).toBe(true));
    expect(api.calls.find((c) => c.url.endsWith('/return'))!.data).toEqual({ comment: 'Xat mos emas' });
  });
});
