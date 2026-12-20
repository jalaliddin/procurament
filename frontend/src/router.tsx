import type { ComponentType, ReactNode } from 'react';
import { createBrowserRouter, type RouteObject } from 'react-router';
import { AppLayout } from '@/layout/AppLayout';
import { RequireAuth, RequirePermission } from '@/auth/guards';
import { LoginPage } from '@/pages/LoginPage';
import { NotFoundState, PageLoader } from '@/components/states';
const guard = (any: string[], element: ReactNode) => <RequirePermission any={any}>{element}</RequirePermission>;

type PageModule = Record<string, unknown>;

/**
 * Sahifa alohida chunk sifatida faqat ochilganda yuklanadi (boshlang‘ich bundle kichik bo‘ladi).
 * `any` berilsa — ruxsat tekshiruvi (RequirePermission) bilan o‘raladi.
 */
function page(load: () => Promise<PageModule>, name: string, any?: string[]) {
  return {
    lazy: async () => {
      const Page = (await load())[name] as ComponentType;
      if (!any) return { Component: Page };
      function GuardedPage() {
        return guard(any!, <Page />);
      }
      return { Component: GuardedPage };
    },
  };
}

export const routes: RouteObject[] = [
  { path: '/login', element: <LoginPage /> },
  {
    path: '/',
    HydrateFallback: PageLoader,
    element: (
      <RequireAuth>
        <AppLayout />
      </RequireAuth>
    ),
    children: [
      { index: true, ...page(() => import('@/pages/dashboard/DashboardPage'), 'DashboardPage') },
      { path: 'organizations', ...page(() => import('@/pages/organizations/OrganizationsPage'), 'OrganizationsPage', ['organizations.view']) },
      { path: 'departments', ...page(() => import('@/pages/organizations/DepartmentsPage'), 'DepartmentsPage', ['departments.view']) },
      { path: 'annual-plans', ...page(() => import('@/pages/annual-plans/AnnualPlansPage'), 'AnnualPlansPage', ['annual_plans.view']) },
      { path: 'annual-plans/:id', ...page(() => import('@/pages/annual-plans/AnnualPlanDetailPage'), 'AnnualPlanDetailPage', ['annual_plans.view']) },
      { path: 'annual-plans/:id/import', ...page(() => import('@/pages/annual-plans/AnnualPlanImportPage'), 'AnnualPlanImportPage', ['annual_plans.create']) },
      { path: 'imports', ...page(() => import('@/pages/imports/ImportsPage'), 'ImportsPage') },
      { path: 'purchase-requests', ...page(() => import('@/pages/purchase-requests/PurchaseRequestsPage'), 'PurchaseRequestsPage', ['purchase_requests.view', 'procurement.view']) },
      { path: 'purchase-requests/new', ...page(() => import('@/pages/purchase-requests/PurchaseRequestFormPage'), 'PurchaseRequestFormPage', ['purchase_requests.create']) },
      { path: 'purchase-requests/:id', ...page(() => import('@/pages/purchase-requests/PurchaseRequestDetailPage'), 'PurchaseRequestDetailPage', ['purchase_requests.view', 'procurement.view']) },
      { path: 'purchase-requests/:id/edit', ...page(() => import('@/pages/purchase-requests/PurchaseRequestFormPage'), 'PurchaseRequestFormPage', ['purchase_requests.create']) },
      { path: 'approvals', ...page(() => import('@/pages/approvals/ApprovalsInboxPage'), 'ApprovalsInboxPage') },
      { path: 'procurement', ...page(() => import('@/pages/procurement/ProcurementAssignmentsPage'), 'ProcurementAssignmentsPage', ['procurement.view']) },
      { path: 'procurement/:id', ...page(() => import('@/pages/procurement/ProcurementAssignmentDetailPage'), 'ProcurementAssignmentDetailPage', ['procurement.view', 'purchase_requests.view']) },
      { path: 'warehouses', ...page(() => import('@/pages/warehouse/WarehousesPage'), 'WarehousesPage', ['warehouses.view', 'stock.view']) },
      { path: 'warehouses/:id/import', ...page(() => import('@/pages/warehouse/WarehouseImportPage'), 'WarehouseImportPage', ['stock.manage']) },
      { path: 'stock', ...page(() => import('@/pages/warehouse/StockBalancesPage'), 'StockBalancesPage', ['stock.view']) },
      { path: 'stock/movements', ...page(() => import('@/pages/warehouse/StockMovementsPage'), 'StockMovementsPage', ['stock.view']) },
      { path: 'stock/reservations', ...page(() => import('@/pages/warehouse/ReservationsPage'), 'ReservationsPage', ['stock.view']) },
      { path: 'catalog', ...page(() => import('@/pages/catalog/CatalogPage'), 'CatalogPage', ['catalog.view']) },
      { path: 'users', ...page(() => import('@/pages/admin/UsersPage'), 'UsersPage', ['users.view']) },
      { path: 'roles', ...page(() => import('@/pages/admin/RolesPage'), 'RolesPage', ['roles.view']) },
      { path: 'settings', ...page(() => import('@/pages/admin/SettingsPage'), 'SettingsPage', ['settings.manage']) },
      { path: 'notifications', ...page(() => import('@/pages/notifications/NotificationsPage'), 'NotificationsPage') },
      { path: 'reports', ...page(() => import('@/pages/reports/ReportsPage'), 'ReportsPage', ['reports.view']) },
      { path: 'reports/:key', ...page(() => import('@/pages/reports/ReportsPage'), 'ReportsPage', ['reports.view']) },
      { path: 'audit', ...page(() => import('@/pages/admin/AuditPage'), 'AuditPage', ['audit.view']) },
      { path: 'profile', ...page(() => import('@/pages/profile/ProfilePage'), 'ProfilePage') },
      { path: '*', element: <NotFoundState /> },
    ],
  },
];

export const router = createBrowserRouter(routes);
