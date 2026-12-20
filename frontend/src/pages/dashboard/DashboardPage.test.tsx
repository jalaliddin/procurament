import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { mockApi } from '@/test/api-mock';
import { makeUser, renderApp } from '@/test/render';
import type { DashboardData, DashboardKpi } from '@/types/api';

type Sections = DashboardData['sections'];

const ALL: Sections = { plans: true, requests: true, procurement: true, stock: true };
const NONE: Sections = { plans: false, requests: false, procurement: false, stock: false };

const KPI: DashboardKpi = {
  plans_count: 3, plans_amount: '565060000.00', plans_approved_amount: '495260000.00',
  requests_total: 12, requests_amount: '199760000.00', requests_in_approval: 2, requests_awaiting_management: 1,
  assignments_sent: 6, assignments_new: 1, assignments_in_progress: 3, assignments_completed: 2, assignments_overdue: 0,
  stock_positions: 6, stock_warehouses: 2, stock_value: '36365000.00',
};

const LOOKUPS = {
  organizations: [], departments: [], warehouses: [], units: [], categories: [], request_statuses: [], annual_plan_statuses: [],
  item_types: [], stock_movement_types: [], assignment_statuses: [], stage_statuses: [], organization_types: [], document_types: [], approval_stages: [],
};

function showDashboard(sections: Sections, kpi: Partial<DashboardKpi> = {}) {
  const data: DashboardData = { year: 2026, today: '2026-12-20', sections, kpi: { ...KPI, ...kpi }, charts: {} };
  mockApi({
    'GET /auth/me': { data: { data: makeUser(['dashboard.view']) } },
    'GET /nav-counts': { data: { data: { notifications: 0, inbox: 0 } } },
    'GET /lookups': { data: { data: LOOKUPS } },
    'GET /dashboard': { data: { data } },
  });
  renderApp('/');
}

describe('Dashboard', () => {
  it('barcha bo‘limlar guruhlarga bo‘lingan', async () => {
    showDashboard(ALL);

    const hero = await screen.findByRole('region', { name: 'Talab qilingan summa' });
    expect(within(hero).getByText('565,1 mln')).toBeInTheDocument();
    for (const name of ['Yillik talabnomalar', 'Xarid so‘rovlari', 'SSC xarid topshiriqlari', 'Ombor']) {
      expect(screen.getByRole('region', { name })).toBeInTheDocument();
    }
    // Hero’dagi summa guruh ichida takrorlanmaydi
    const plans = screen.getByRole('region', { name: 'Yillik talabnomalar' });
    expect(within(plans).queryByText('Talab qilingan summa')).not.toBeInTheDocument();
  });

  it('faqat so‘rovlar ruxsati bor rol', async () => {
    showDashboard({ ...NONE, requests: true });

    const hero = await screen.findByRole('region', { name: 'So‘rovlar summasi' });
    expect(within(hero).getByText('199,8 mln')).toBeInTheDocument();
    expect(screen.getByRole('region', { name: 'Xarid so‘rovlari' })).toBeInTheDocument();
    for (const name of ['Yillik talabnomalar', 'SSC xarid topshiriqlari', 'Ombor']) {
      expect(screen.queryByRole('region', { name })).not.toBeInTheDocument();
    }
  });

  it('bo‘limsiz rol uchun sahifa bo‘sh guruhlarsiz ochiladi', async () => {
    showDashboard(NONE);

    // Sarlavha yuklanish paytida ham chiqadi: avval ma’lumot kelib, loader yo‘qolishini kutamiz
    await waitFor(() => expect(document.querySelector('.mantine-Loader-root')).toBeNull());
    expect(screen.getByRole('heading', { name: 'Xush kelibsiz, Test Foydalanuvchi' })).toBeInTheDocument();
    expect(screen.getAllByLabelText('Yil', { selector: 'input' })).toHaveLength(1);
    expect(screen.queryAllByRole('region')).toHaveLength(0);
  });

  it('muddati o‘tganlar qizil urg‘u oladi', async () => {
    showDashboard(ALL, { assignments_overdue: 2 });
    const tile = (await screen.findByText('Muddati kechikayotgan')).closest('[data-tone]');
    expect(tile).toHaveAttribute('data-tone', 'critical');
  });

  it('qo‘shimcha filtrlar «Filtr» tugmasi bilan ochiladi', async () => {
    showDashboard(ALL);
    await screen.findByRole('region', { name: 'Talab qilingan summa' });
    // Mantine Select yorlig‘i ro‘yxatga ham bog‘langan, shuning uchun faqat input olinadi
    expect(screen.getByLabelText('Yil', { selector: 'input' })).toBeVisible();
    // Yopiq Collapse bolalarini display:none bilan DOM’da saqlashi mumkin — ko‘rinishi tekshiriladi
    for (const el of screen.queryAllByLabelText('Tashkilot', { selector: 'input' })) expect(el).not.toBeVisible();

    await userEvent.click(screen.getByRole('button', { name: 'Filtr' }));
    await waitFor(() => expect(screen.getByLabelText('Tashkilot', { selector: 'input' })).toBeVisible());
  });

  it('muddati o‘tgan bo‘lmasa urg‘u yo‘q', async () => {
    showDashboard(ALL, { assignments_overdue: 0 });
    const label = await screen.findByText('Muddati kechikayotgan');
    expect(label.closest('[data-tone="critical"]')).toBeNull();
  });
});
