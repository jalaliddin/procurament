import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MantineProvider } from '@mantine/core';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { mockApi } from '@/test/api-mock';
import { theme } from '@/theme';
import { defaultFilters, ReportFilterBar, type ReportFilterValues } from './ReportFilterBar';
import type { ReportFilterKey } from '@/types/api';

const LOOKUPS = {
  organizations: [], departments: [], warehouses: [], units: [], categories: [], request_statuses: [], annual_plan_statuses: [],
  item_types: [], stock_movement_types: [], assignment_statuses: [], stage_statuses: [], organization_types: [], document_types: [], approval_stages: [],
};

function renderBar(value: ReportFilterValues, fields: ReportFilterKey[]) {
  mockApi({ 'GET /lookups': { data: { data: LOOKUPS } } });
  const onChange = vi.fn();
  render(
    <MantineProvider theme={theme}>
      <QueryClientProvider client={new QueryClient()}>
        <ReportFilterBar value={value} onChange={onChange} fields={fields} />
      </QueryClientProvider>
    </MantineProvider>,
  );
  return onChange;
}

describe('ReportFilterBar', () => {
  it('«Tozalash» faqat shu paneldagi filtrlarni tozalaydi', async () => {
    // Dashboard’da yil alohida, qolgan filtrlar boshqa panelda: panelni tozalash yilni o‘zgartirmasligi kerak
    const value = { ...defaultFilters(), year: '2025', organization_id: '7', category_id: '3' };
    const onChange = renderBar(value, ['organization', 'department', 'category', 'status']);

    await userEvent.click(screen.getByRole('button', { name: 'Tozalash' }));

    expect(onChange).toHaveBeenCalledWith({ ...value, organization_id: null, category_id: null });
  });

  it('barcha filtrli panelda hammasi standart holatga qaytadi', async () => {
    const value = { ...defaultFilters(), year: '2025', organization_id: '7', status: ['rejected'] };
    const onChange = renderBar(value, ['year', 'organization', 'department', 'category', 'status']);

    await userEvent.click(screen.getByRole('button', { name: 'Tozalash' }));

    expect(onChange).toHaveBeenCalledWith(defaultFilters());
  });
});
