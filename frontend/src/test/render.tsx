import { render } from '@testing-library/react';
import { MantineProvider } from '@mantine/core';
import { DatesProvider } from '@mantine/dates';
import { ModalsProvider } from '@mantine/modals';
import { Notifications } from '@mantine/notifications';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { createMemoryRouter, RouterProvider } from 'react-router';
import { AuthProvider } from '@/auth/AuthProvider';
import { routes } from '@/router';
import { theme } from '@/theme';
import type { User } from '@/types/api';

/** Testlar uchun foydalanuvchi: faqat berilgan permission’lar bilan. */
export function makeUser(permissions: string[], overrides: Partial<User> = {}): User {
  return {
    id: 1,
    name: 'Test Foydalanuvchi',
    email: 'test@example.uz',
    phone: null,
    position: null,
    organization_id: 1,
    department_id: 1,
    organization: { id: 1, name: 'Bosh tashkilot', type: 'head' },
    department: { id: 1, name: 'AT bo‘limi' },
    include_descendants: false,
    is_active: true,
    last_login_at: null,
    roles: [{ id: 1, name: 'test', label: 'Test roli' }],
    permissions,
    created_at: null,
    ...overrides,
  };
}

/** Butun ilova (haqiqiy route’lar, guard’lar, layout) xotiradagi router bilan. */
export function renderApp(path: string) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false, staleTime: 0 }, mutations: { retry: false } } });
  const router = createMemoryRouter(routes, { initialEntries: [path] });
  const view = render(
    <MantineProvider theme={theme}>
      <DatesProvider settings={{ locale: 'uz-latn', firstDayOfWeek: 1 }}>
        <QueryClientProvider client={queryClient}>
          <ModalsProvider>
            <Notifications />
            <AuthProvider>
              <RouterProvider router={router} />
            </AuthProvider>
          </ModalsProvider>
        </QueryClientProvider>
      </DatesProvider>
    </MantineProvider>,
  );
  return { ...view, router };
}

export const emptyPage = { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0, from: null, to: null } };
