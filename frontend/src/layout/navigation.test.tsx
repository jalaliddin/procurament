import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { mockApi } from '@/test/api-mock';
import { emptyPage, makeUser, renderApp } from '@/test/render';

const STAFF = ['dashboard.view', 'catalog.view', 'annual_plans.view', 'annual_plans.create', 'stock.lookup', 'stock.reserve',
  'purchase_requests.view', 'purchase_requests.create', 'procurement.view'];
const AUDITOR = ['dashboard.view', 'organizations.view', 'departments.view', 'users.view', 'roles.view', 'catalog.view',
  'annual_plans.view', 'warehouses.view', 'stock.view', 'purchase_requests.view', 'procurement.view', 'reports.view',
  'reports.export', 'audit.view', 'scope.all'];

function withUser(permissions: string[]) {
  return mockApi({
    'GET /auth/me': { data: { data: makeUser(permissions) } },
    'GET /nav-counts': { data: { data: { notifications: 3, inbox: 0 } } },
    'GET /notifications': { data: emptyPage },
    'GET /reports': { data: { data: [] } },
  });
}

async function sidebar() {
  const nav = await screen.findByRole('navigation');
  return within(nav);
}

describe('Rolga qarab navigatsiya', () => {
  it('bo‘lim xodimi faqat o‘z bo‘limlarini ko‘radi', async () => {
    withUser(STAFF);
    renderApp('/notifications');
    const menu = await sidebar();

    expect(await menu.findByText('Xarid so‘rovlari')).toBeInTheDocument();
    expect(menu.getByText('Yillik talabnomalar')).toBeInTheDocument();
    expect(menu.queryByText('Hisobotlar')).not.toBeInTheDocument();
    expect(menu.queryByText('Boshqaruv')).not.toBeInTheDocument();
    expect(menu.queryByText('Kelishuv va tasdiqlash')).not.toBeInTheDocument();
    expect(menu.queryByText('Ombor')).not.toBeInTheDocument();
  });

  it('auditor hisobotlar va audit jurnalini ko‘radi', async () => {
    withUser(AUDITOR);
    renderApp('/notifications');
    const menu = await sidebar();

    expect(await menu.findByText('Hisobotlar')).toBeInTheDocument();
    expect(menu.getByText('Boshqaruv')).toBeInTheDocument();
    expect(menu.getByText('Ombor')).toBeInTheDocument();
  });

  it('ruxsatsiz sahifa URL orqali ochilsa «Ruxsat yo‘q» ko‘rsatiladi', async () => {
    withUser(STAFF);
    renderApp('/reports');
    expect(await screen.findByRole('heading', { name: 'Ruxsat yo‘q' })).toBeInTheDocument();
  });

  it('o‘qilmagan bildirishnomalar soni menyuda ko‘rinadi', async () => {
    withUser(STAFF);
    renderApp('/notifications');
    const menu = await sidebar();
    const item = (await menu.findByText('Bildirishnomalar')).closest('a')!;
    expect(await within(item).findByText('3')).toBeInTheDocument();
  });

  it('tizim nomi sidebar tepasida', async () => {
    withUser(STAFF);
    renderApp('/notifications');
    const menu = await sidebar();
    expect(await menu.findByText('Procurement')).toBeInTheDocument();
  });

  it('mobil menyuni sidebar ichidan yopish mumkin', async () => {
    withUser(STAFF);
    renderApp('/notifications');
    const menu = await sidebar();
    // jsdom kengligi 1024px (desktop): burger’lar yashirin, shuning uchun label bo‘yicha olinadi va fireEvent bilan bosiladi
    const closeButton = await menu.findByLabelText('Menyuni yopish');
    const isOpen = () => closeButton.querySelector('[data-opened]') !== null;
    expect(isOpen()).toBe(false);

    fireEvent.click(screen.getByLabelText('Menyu'));
    await waitFor(() => expect(isOpen()).toBe(true));
    fireEvent.click(closeButton);
    await waitFor(() => expect(isOpen()).toBe(false));
  });

  it('tizimga kirmagan foydalanuvchi login sahifasiga yo‘naltiriladi', async () => {
    mockApi({ 'GET /auth/me': { status: 401, data: { message: 'Tizimga kirish talab qilinadi', code: 'unauthenticated' } } });
    const { router } = renderApp('/purchase-requests');
    expect(await screen.findByRole('button', { name: 'Kirish' })).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/login');
  });
});
