import { Badge, Button, Group, MultiSelect, SegmentedControl, Stack, Text, Tooltip } from '@mantine/core';
import { IconAlertTriangle, IconPlus } from '@tabler/icons-react';
import { useNavigate, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { useList } from '@/api/crud';
import { useLookups } from '@/api/lookups';
import { useAuth } from '@/auth/AuthProvider';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { StatusBadge } from '@/components/StatusBadge';
import { formatDate, formatMoney } from '@/lib/format';
import type { PurchaseRequest } from '@/types/api';

export function PurchaseRequestsPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { can } = useAuth();
  const { data: lookups } = useLookups();
  const [searchParams] = useSearchParams();
  const initialStatus = searchParams.get('status') ?? undefined;
  const table = useTableState({ column: 'id', direction: 'desc' }, { scope: 'all', ...(initialStatus ? { status: initialStatus } : {}) });
  const scope = (table.filters.scope as string) ?? 'all';
  const params = {
    ...table.params,
    filter: {
      ...(table.filters as Record<string, unknown>),
      scope: undefined,
      mine: scope === 'mine' ? 1 : undefined,
      inbox: scope === 'inbox' ? 1 : undefined,
      active: scope === 'active' ? 1 : undefined,
    },
  };
  const query = useList<PurchaseRequest>('purchase-requests', '/purchase-requests', params);

  return (
    <>
      <PageHeader title={t('requests.title')} description={t('requests.description')}
        actions={can('purchase_requests.create') && <Button leftSection={<IconPlus size={16} />} onClick={() => navigate('/purchase-requests/new')}>{t('requests.create')}</Button>} />
      <ServerTable<PurchaseRequest>
        table={table}
        query={query}
        columnsKey="purchase-requests-table"
        searchPlaceholder={t('requests.search')}
        emptyTitle={t('requests.empty')}
        onRowClick={(r) => navigate(`/purchase-requests/${r.id}`)}
        toolbar={
          <>
            <SegmentedControl size="xs" value={scope} onChange={(v) => table.setFilter('scope', v)}
              data={[
                { value: 'all', label: t('requests.scopes.all') },
                { value: 'active', label: t('requests.scopes.active') },
                { value: 'mine', label: t('requests.scopes.mine') },
                { value: 'inbox', label: t('requests.scopes.inbox') },
              ]} />
            <MultiSelect placeholder={t('common.status')} data={(lookups?.request_statuses ?? []).map((s) => ({ value: s.value, label: s.name }))} clearable searchable w={260}
              value={((table.filters.status as string | undefined) ?? '').split(',').filter(Boolean)}
              onChange={(v) => table.setFilter('status', v.length ? v.join(',') : undefined)} />
          </>
        }
        columns={[
          { accessor: 'number', title: t('requests.number'), sortable: true, width: 150, render: (r) => <Text size="sm" ff="monospace" fw={500}>{r.number}</Text> },
          { accessor: 'title', title: t('requests.titleField'), sortable: true, render: (r) => (
            <Stack gap={0} maw={360}>
              <Group gap={4} wrap="nowrap">
                <Text size="sm" fw={500} lineClamp={1}>{r.title}</Text>
                {r.exceeds_limit && <Tooltip label={t('requests.exceedsLimit')}><IconAlertTriangle size={14} color="var(--mantine-color-orange-6)" /></Tooltip>}
              </Group>
              <Text size="xs" c="dimmed" lineClamp={1}>{r.department?.name} · {r.requester?.name}</Text>
            </Stack>
          ) },
          { accessor: 'request_date', title: t('common.date'), sortable: true, width: 110, render: (r) => formatDate(r.request_date) },
          { accessor: 'total_amount', title: t('requests.total'), sortable: true, textAlign: 'right', render: (r) => formatMoney(r.total_amount, r.currency, false) },
          { accessor: 'needed_by', title: t('requests.neededBy'), sortable: true, toggleable: true, width: 120, render: (r) => formatDate(r.needed_by) },
          { accessor: 'assignment', title: t('requests.assignment'), toggleable: true, render: (r) => r.assignment ? <Badge variant="light" color="grape">{r.assignment.number}</Badge> : '—' },
          { accessor: 'status', title: t('common.status'), sortable: true, render: (r) => <StatusBadge label={r.status_label} color={r.status_color} /> },
        ]}
      />
    </>
  );
}
