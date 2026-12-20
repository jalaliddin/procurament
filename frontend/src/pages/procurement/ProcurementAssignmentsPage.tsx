import { Badge, Group, MultiSelect, Progress, SegmentedControl, Stack, Text, Tooltip } from '@mantine/core';
import { IconAlertTriangle } from '@tabler/icons-react';
import { useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import { useList } from '@/api/crud';
import { useAuth } from '@/auth/AuthProvider';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { formatDate, formatMoney } from '@/lib/format';
import type { ProcurementAssignment } from '@/types/api';
import { AssignmentStatusBadge, DelayBadge } from './parts';

const STATUSES = ['new', 'accepted', 'in_progress', 'completed', 'cancelled'] as const;

export function ProcurementAssignmentsPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { can } = useAuth();
  // SSC qabul qiluvchisi uchun standart ko‘rinish — qabul kutayotganlar (SSC inbox)
  const table = useTableState({ column: 'id', direction: 'desc' }, { scope: can('procurement.accept') ? 'new' : 'active' });
  const scope = (table.filters.scope as string) ?? 'active';
  const params = {
    ...table.params,
    filter: {
      ...(table.filters as Record<string, unknown>),
      scope: undefined,
      status: scope === 'new' ? 'new' : table.filters.status,
      active: scope === 'active' ? 1 : undefined,
      mine: scope === 'mine' ? 1 : undefined,
      overdue: scope === 'overdue' ? 1 : undefined,
    },
  };
  const query = useList<ProcurementAssignment>('procurement-assignments', '/procurement-assignments', params);

  return (
    <>
      <PageHeader title={t('procurement.title')} description={t('procurement.description')} />
      <ServerTable<ProcurementAssignment>
        table={table}
        query={query}
        columnsKey="procurement-assignments-table"
        searchPlaceholder={t('procurement.search')}
        emptyTitle={t('procurement.empty')}
        onRowClick={(r) => navigate(`/procurement/${r.id}`)}
        toolbar={
          <>
            <SegmentedControl size="xs" value={scope} onChange={(v) => table.setFilter('scope', v)}
              data={(['new', 'active', 'mine', 'overdue', 'all'] as const).map((s) => ({ value: s, label: t(`procurement.scopes.${s}`) }))} />
            {scope !== 'new' && (
              <MultiSelect placeholder={t('common.status')} clearable w={240}
                data={STATUSES.map((s) => ({ value: s, label: t(`procurement.statuses.${s}`) }))}
                value={((table.filters.status as string | undefined) ?? '').split(',').filter(Boolean)}
                onChange={(v) => table.setFilter('status', v.length ? v.join(',') : undefined)} />
            )}
          </>
        }
        columns={[
          { accessor: 'number', title: t('procurement.number'), sortable: true, width: 140, render: (r) => <Text size="sm" ff="monospace" fw={500}>{r.number}</Text> },
          { accessor: 'request', title: t('procurement.request'), render: (r) => (
            <Stack gap={0} maw={340}>
              <Text size="sm" fw={500} lineClamp={1}>{r.request?.title}</Text>
              <Text size="xs" c="dimmed" lineClamp={1}>{r.request?.number} · {r.request?.department?.name}</Text>
            </Stack>
          ) },
          { accessor: 'responsible', title: t('procurement.responsible'), render: (r) => r.responsible?.name ?? <Text size="sm" c="dimmed">{t('procurement.notAssigned')}</Text> },
          { accessor: 'current_stage', title: t('procurement.currentStage'), toggleable: true, render: (r) => {
            const total = r.stages_total ?? 0;
            if (!total) return <Text size="sm" c="dimmed">—</Text>;
            const done = r.stages_done ?? 0;
            return (
              <Stack gap={4} maw={240}>
                <Group gap={6} wrap="nowrap">
                  <Text size="sm" lineClamp={1}>{r.current_stage ?? t('procurement.allDone')}</Text>
                  {(r.stages_overdue ?? 0) > 0 && (
                    <Tooltip label={t('procurement.overdueStages', { count: r.stages_overdue })}><IconAlertTriangle size={14} color="var(--mantine-color-red-6)" /></Tooltip>
                  )}
                </Group>
                <Group gap={6} wrap="nowrap">
                  <Progress value={(done / total) * 100} size="sm" w={120} color={done === total ? 'green' : 'blue'} />
                  <Text size="xs" c="dimmed">{t('procurement.progressValue', { done, total })}</Text>
                </Group>
              </Stack>
            );
          } },
          { accessor: 'total_amount', title: t('procurement.amount'), sortable: true, toggleable: true, textAlign: 'right', render: (r) => formatMoney(r.total_amount, r.currency, false) },
          { accessor: 'letter_date', title: t('procurement.letterDate'), sortable: true, toggleable: true, defaultToggle: false, width: 110, render: (r) => formatDate(r.letter_date) },
          { accessor: 'due_date', title: t('procurement.dueDate'), sortable: true, width: 140, render: (r) => (
            <Group gap={6} wrap="nowrap">
              <Text size="sm">{formatDate(r.due_date)}</Text>
              <DelayBadge days={r.delay_days} />
            </Group>
          ) },
          { accessor: 'status', title: t('common.status'), sortable: true, width: 150, render: (r) => <AssignmentStatusBadge status={r.status} label={r.status_label} /> },
          { accessor: 'ssc_organization', title: t('procurement.ssc'), toggleable: true, defaultToggle: false, render: (r) => <Badge variant="light" color="grape">{r.ssc_organization?.name}</Badge> },
        ]}
      />
    </>
  );
}
