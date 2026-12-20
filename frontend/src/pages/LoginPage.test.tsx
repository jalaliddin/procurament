import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { mockApi } from '@/test/api-mock';
import { emptyPage, makeUser, renderApp } from '@/test/render';

const unauthenticated = { status: 401, data: { message: 'Tizimga kirish talab qilinadi', code: 'unauthenticated' } };

describe('Kirish sahifasi', () => {
  it('maydonlarni klient tomonda tekshiradi va noto‘g‘ri formada API’ga so‘rov yubormaydi', async () => {
    const api = mockApi({ 'GET /auth/me': unauthenticated });
    renderApp('/login');
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: 'Kirish' }));
    expect(await screen.findByText('To‘g‘ri email kiriting')).toBeInTheDocument();
    expect(screen.getByText('Parolni kiriting')).toBeInTheDocument();

    await user.type(screen.getByLabelText('Email'), 'notogri-email');
    await user.click(screen.getByRole('button', { name: 'Kirish' }));
    expect(await screen.findByText('To‘g‘ri email kiriting')).toBeInTheDocument();
    expect(api.called('POST', '/auth/login')).toBe(false);
  });

  it('server xatosini (422) ko‘rsatadi', async () => {
    mockApi({
      'GET /auth/me': unauthenticated,
      'POST /auth/login': { status: 422, data: { message: 'Validatsiya xatosi', code: 'validation_error', errors: { email: ['Email yoki parol noto‘g‘ri.'] } } },
    });
    renderApp('/login');
    const user = userEvent.setup();

    await user.type(await screen.findByLabelText('Email'), 'xodim@example.uz');
    await user.type(screen.getByLabelText('Parol'), 'xato-parol');
    await user.click(screen.getByRole('button', { name: 'Kirish' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Email yoki parol noto‘g‘ri.');
  });

  it('muvaffaqiyatli kirishda dastlab so‘ralgan sahifaga qaytaradi', async () => {
    const me = makeUser(['dashboard.view'], { name: 'Yusupova Malika' });
    const api = mockApi({
      'GET /auth/me': unauthenticated,
      'POST /auth/login': { data: { data: me } },
      'GET /nav-counts': { data: { data: { notifications: 0, inbox: 0 } } },
      'GET /notifications': { data: emptyPage },
    });
    const { router } = renderApp('/notifications');

    // Himoyalangan sahifa → login
    await user_login();
    await waitFor(() => expect(router.state.location.pathname).toBe('/notifications'));
    expect(await screen.findByRole('heading', { name: 'Bildirishnomalar' })).toBeInTheDocument();
    expect(screen.getByText('Yusupova Malika')).toBeInTheDocument();
    expect(api.calls.find((c) => c.method === 'POST' && c.url === '/auth/login')?.data).toMatchObject({ email: 'xodim@example.uz', remember: false });

    async function user_login() {
      const user = userEvent.setup();
      await user.type(await screen.findByLabelText('Email'), 'xodim@example.uz');
      await user.type(screen.getByLabelText('Parol'), 'Demo12345');
      await user.click(screen.getByRole('button', { name: 'Kirish' }));
    }
  });
});
