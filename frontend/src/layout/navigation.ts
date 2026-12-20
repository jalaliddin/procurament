import type { ComponentType } from 'react';
import {
  IconBell, IconBuilding, IconBuildingWarehouse, IconChartBar, IconChecklist, IconClipboardList,
  IconFileSpreadsheet, IconHierarchy, IconHome, IconListDetails, IconPackage, IconSettings,
  IconShieldLock, IconShoppingCart, IconTruckDelivery, IconUsers, IconHistory, IconArrowsExchange, IconLock,
} from '@tabler/icons-react';

export interface NavItem {
  key: string;
  to: string;
  icon: ComponentType<{ size?: number; stroke?: number }>;
  any?: string[];
  children?: NavItem[];
  badgeKey?: string;
}

/** Sidebar: har bir band faqat kerakli permission bo‘lganda ko‘rinadi. */
export const navigation: NavItem[] = [
  { key: 'nav.dashboard', to: '/', icon: IconHome },
  {
    key: 'nav.approvals', to: '/approvals', icon: IconChecklist, badgeKey: 'inbox',
    any: ['annual_plans.approve', 'purchase_requests.approve_department', 'purchase_requests.review_procurement', 'purchase_requests.approve_management'],
  },
  { key: 'nav.annualPlans', to: '/annual-plans', icon: IconClipboardList, any: ['annual_plans.view'] },
  { key: 'nav.purchaseRequests', to: '/purchase-requests', icon: IconShoppingCart, any: ['purchase_requests.view', 'procurement.view'] },
  { key: 'nav.procurement', to: '/procurement', icon: IconTruckDelivery, any: ['procurement.view'], badgeKey: 'procurement' },
  {
    key: 'nav.warehouse', to: '/warehouse', icon: IconBuildingWarehouse, any: ['warehouses.view', 'stock.view'],
    children: [
      { key: 'nav.warehouses', to: '/warehouses', icon: IconBuildingWarehouse, any: ['warehouses.view', 'stock.view'] },
      { key: 'nav.stockBalances', to: '/stock', icon: IconPackage, any: ['stock.view'] },
      { key: 'nav.stockMovements', to: '/stock/movements', icon: IconArrowsExchange, any: ['stock.view'] },
      { key: 'nav.reservations', to: '/stock/reservations', icon: IconLock, any: ['stock.view'] },
    ],
  },
  { key: 'nav.catalog', to: '/catalog', icon: IconListDetails, any: ['catalog.view'] },
  { key: 'nav.reports', to: '/reports', icon: IconChartBar, any: ['reports.view'] },
  { key: 'nav.notifications', to: '/notifications', icon: IconBell, badgeKey: 'notifications' },
  {
    key: 'nav.administration', to: '/admin', icon: IconSettings,
    any: ['organizations.view', 'departments.view', 'users.view', 'roles.view', 'settings.manage', 'audit.view'],
    children: [
      { key: 'nav.organizations', to: '/organizations', icon: IconBuilding, any: ['organizations.view'] },
      { key: 'nav.departments', to: '/departments', icon: IconHierarchy, any: ['departments.view'] },
      { key: 'nav.users', to: '/users', icon: IconUsers, any: ['users.view'] },
      { key: 'nav.roles', to: '/roles', icon: IconShieldLock, any: ['roles.view'] },
      { key: 'nav.imports', to: '/imports', icon: IconFileSpreadsheet },
      { key: 'nav.settings', to: '/settings', icon: IconSettings, any: ['settings.manage'] },
      { key: 'nav.audit', to: '/audit', icon: IconHistory, any: ['audit.view'] },
    ],
  },
];

/** Menyuda ko‘rsatiladigan bo‘limlar. */
export const enabledRoutes = new Set<string>(['/', '/organizations', '/departments', '/catalog', '/users', '/roles', '/settings', '/annual-plans', '/imports',
  '/warehouses', '/stock', '/stock/movements', '/stock/reservations', '/purchase-requests', '/approvals', '/procurement',
  '/reports', '/notifications', '/audit']);
