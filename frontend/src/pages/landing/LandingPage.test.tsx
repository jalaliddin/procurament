import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { mockApi } from '@/test/api-mock';
import { emptyPage, makeUser, renderApp } from '@/test/render';

const HERO = 'Xaridlar talabnomadan yetkazib berishgacha bitta tizimda';

function asGuest() {
  return mockApi({ 'GET /auth/me': { status: 401, data: { message: 'Tizimga kirish talab qilinadi', code: 'unauthenticated' } } });
}

function asUser() {
  return mockApi({
    'GET /auth/me': { data: { data: makeUser(['dashboard.view', 'purchase_requests.view']) } },
    'GET /nav-counts': { data: { data: { notifications: 0, inbox: 0 } } },
    'GET /notifications': { data: emptyPage },
  });
}

describe('Landing sahifa', () => {
  it('tizimga kirmagan foydalanuvchi bosh sahifada tizim haqidagi sahifani ko‘radi', async () => {
    asGuest();
    const { router } = renderApp('/');

    expect(await screen.findByRole('heading', { level: 1, name: HERO })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'So‘rov qanday yo‘l bosib o‘tadi' })).toBeInTheDocument();
    expect(screen.getByText('Shartnoma tuzildi')).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Kim nima qiladi' })).toBeInTheDocument();
    expect(screen.getByText('Tizimga kirish, hisob olish yoki parolni tiklash uchun tizim administratoriga murojaat qiling.')).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/');
  });

  it('«Tizimga kirish» login sahifasini ochadi', async () => {
    asGuest();
    const { router } = renderApp('/');

    const [signIn] = await screen.findAllByRole('link', { name: 'Tizimga kirish' });
    await userEvent.click(signIn);

    expect(await screen.findByRole('button', { name: 'Kirish' })).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/login');
  });

  it('login sahifasidan tizim haqidagi sahifaga qaytish mumkin', async () => {
    asGuest();
    renderApp('/login');

    await userEvent.click(await screen.findByRole('link', { name: 'Tizim haqida' }));
    expect(await screen.findByRole('heading', { level: 1, name: HERO })).toBeInTheDocument();
  });

  it('tizimga kirgan foydalanuvchi bosh sahifada landing emas, ilovani ko‘radi', async () => {
    asUser();
    renderApp('/');

    expect(await screen.findByRole('navigation')).toBeInTheDocument();
    expect(screen.queryByRole('heading', { level: 1, name: HERO })).not.toBeInTheDocument();
  });

  it('tizimga kirgan foydalanuvchi /about da «Tizimga o‘tish» tugmasini ko‘radi', async () => {
    asUser();
    renderApp('/about');

    expect(await screen.findByRole('heading', { level: 1, name: HERO })).toBeInTheDocument();
    const [openApp] = screen.getAllByRole('link', { name: 'Tizimga o‘tish' });
    expect(openApp).toHaveAttribute('href', '/');
    expect(screen.queryByRole('link', { name: 'Tizimga kirish' })).not.toBeInTheDocument();
  });
});
