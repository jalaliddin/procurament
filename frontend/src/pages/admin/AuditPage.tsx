import { useState } from 'react';
import { Anchor, Badge, Code, Drawer, Group, Select, Stack, Table, Text } from '@mantine/core';
import { DatePickerInput } from '@mantine/dates';
import { IconArrowRight, IconLock } from '@tabler/icons-react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import { useList } from '@/api/crud';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { formatDateTime, toApiDate } from '@/lib/format';
import type { AuditActionGroup, AuditEntry } from '@/types/api';
import { FULL_BADGE_STYLES } from '@/components/badgeStyles';


/** Morph alias → sahifa (hujjat ildizi bo‘yicha havola). */
const ROUTES: Record<string, string> = {
  purchase_request: '/purchase-requests',
  annual_plan: '/annual-plans',
  procurement_assignment: '/procurement',
};

function entityLink(e: AuditEntry): { to: string; label: string } | null {
  for (const [type, id] of [[e.context_type, e.context_id], [e.subject_type, e.subject_id]] as const) {
    if (type && id && ROUTES[type]) return { to: `${ROUTES[type]}/${id}`, label: `${type} #${id}` };
  }
  return null;
}

export function AuditPage() {
  const { t } = useTranslation();
  const table = useTableState({ column: 'id', direction: 'desc' });
  const query = useList<AuditEntry>('activity-logs', '/activity-logs', table.params);
  const actions = useQuery({ queryKey: ['activity-actions'], queryFn: async () => (await api.get<{ data: AuditActionGroup[] }>('/activity-logs/actions')).data.data, staleTime: 10 * 60_000 });
  const [selected, setSelected] = useState<AuditEntry | null>(null);
  const dates = [table.filters.date_from as string | undefined, table.filters.date_to as string | undefined];

  const groupLabel = (g: string) => t(`audit.entities.${g}`, { defaultValue: g });
  const actionOptions = (actions.data ?? []).map((g) => ({
    group: groupLabel(g.group),
    items: [{ value: g.group, label: t('audit.allInGroup', { group: groupLabel(g.group) }) }, ...g.actions],
  }));

  return (
    <>
      <PageHeader title={t('audit.title')} description={t('audit.description')} breadcrumbs={[{ label: t('nav.administration') }, { label: t('audit.title') }]} />
      <ServerTable<AuditEntry>
        table={table}
        query={query}
        columnsKey="audit-table"
        searchPlaceholder={t('audit.search')}
        emptyTitle={t('audit.empty')}
        onRowClick={setSelected}
        toolbar={
          <>
            <Select placeholder={t('audit.action')} data={actionOptions} searchable clearable allowDeselect w={260} maxDropdownHeight={360}
              value={(table.filters.action as string) ?? null} onChange={(v) => table.setFilter('action', v)} />
            <DatePickerInput type="range" placeholder={t('reports.periodPlaceholder')} valueFormat="DD.MM.YYYY" clearable w={240}
              value={[dates[0] ?? null, dates[1] ?? null]}
              onChange={([from, to]) => { table.setFilter('date_from', toApiDate(from) ?? undefined); table.setFilter('date_to', toApiDate(to) ?? undefined); }} />
          </>
        }
        columns={[
          { accessor: 'created_at', title: t('audit.time'), sortable: true, width: 150, render: (e) => formatDateTime(e.created_at) },
          { accessor: 'causer', title: t('common.user'), render: (e) => e.causer?.name ?? <Text size="sm" c="dimmed">{t('audit.system')}</Text> },
          { accessor: 'action', title: t('audit.action'), sortable: true, render: (e) => (
            <Stack gap={0}><Text size="sm">{e.action_label}</Text><Text size="xs" c="dimmed" ff="monospace">{e.action}</Text></Stack>
          ) },
          { accessor: 'subject', title: t('audit.object'), render: (e) => {
            const link = entityLink(e);
            const label = e.subject_type ? `${groupLabel(e.subject_type)} #${e.subject_id}` : '—';
            return link ? <Anchor component={Link} to={link.to} size="sm" onClick={(ev) => ev.stopPropagation()}>{label}</Anchor> : <Text size="sm">{label}</Text>;
          } },
          { accessor: 'status', title: t('audit.statusChange'), toggleable: true, noWrap: true, render: (e) => (e.old_status || e.new_status) ? (
            <Group gap={4} wrap="nowrap">
              {e.old_status && <Badge size="sm" variant="light" color="gray" styles={FULL_BADGE_STYLES}>{e.old_status_label ?? e.old_status}</Badge>}
              {e.old_status && e.new_status && <IconArrowRight size={12} style={{ flexShrink: 0 }} />}
              {e.new_status && <Badge size="sm" variant="light" styles={FULL_BADGE_STYLES}>{e.new_status_label ?? e.new_status}</Badge>}
            </Group>
          ) : null },
          { accessor: 'comment', title: t('common.comment'), toggleable: true, render: (e) => <Text size="xs" lineClamp={2}>{e.comment}</Text> },
          { accessor: 'ip_address', title: 'IP', toggleable: true, defaultToggle: false, render: (e) => <Text size="xs" ff="monospace">{e.ip_address}</Text> },
        ]}
      />
      <Group justify="flex-end" mt="xs" gap={4}><IconLock size={12} /><Text size="xs" c="dimmed">{t('audit.immutable')}</Text></Group>

      <Drawer opened={selected !== null} onClose={() => setSelected(null)} position="right" size="lg" title={selected?.action_label}>
        {selected && (
          <Stack gap="sm">
            <Table withRowBorders={false} verticalSpacing={4}>
              <Table.Tbody>
                <Table.Tr><Table.Td c="dimmed" w={160}>{t('audit.time')}</Table.Td><Table.Td>{formatDateTime(selected.created_at)}</Table.Td></Table.Tr>
                <Table.Tr><Table.Td c="dimmed">{t('common.user')}</Table.Td><Table.Td>{selected.causer?.name ?? t('audit.system')}</Table.Td></Table.Tr>
                <Table.Tr><Table.Td c="dimmed">{t('audit.action')}</Table.Td><Table.Td><Code>{selected.action}</Code></Table.Td></Table.Tr>
                <Table.Tr><Table.Td c="dimmed">{t('audit.object')}</Table.Td><Table.Td>{selected.subject_type ? `${groupLabel(selected.subject_type)} #${selected.subject_id}` : '—'}</Table.Td></Table.Tr>
                {selected.context_type && (selected.context_type !== selected.subject_type || selected.context_id !== selected.subject_id) && (
                  <Table.Tr><Table.Td c="dimmed">{t('audit.context')}</Table.Td><Table.Td>{`${groupLabel(selected.context_type)} #${selected.context_id}`}</Table.Td></Table.Tr>
                )}
                {(selected.old_status || selected.new_status) && (
                  <Table.Tr><Table.Td c="dimmed">{t('audit.statusChange')}</Table.Td><Table.Td>{selected.old_status_label ?? selected.old_status ?? '—'} → {selected.new_status_label ?? selected.new_status ?? '—'}</Table.Td></Table.Tr>
                )}
                {selected.comment && <Table.Tr><Table.Td c="dimmed">{t('common.comment')}</Table.Td><Table.Td style={{ whiteSpace: 'pre-wrap' }}>{selected.comment}</Table.Td></Table.Tr>}
                {selected.ip_address && <Table.Tr><Table.Td c="dimmed">IP</Table.Td><Table.Td ff="monospace">{selected.ip_address}</Table.Td></Table.Tr>}
              </Table.Tbody>
            </Table>
            {entityLink(selected) && <Anchor component={Link} to={entityLink(selected)!.to} size="sm">{t('audit.openDocument')}</Anchor>}
            {selected.properties && Object.keys(selected.properties).length > 0 && (
              <>
                <Text size="sm" fw={600}>{t('audit.details')}</Text>
                <Code block style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>{JSON.stringify(selected.properties, null, 2)}</Code>
              </>
            )}
          </Stack>
        )}
      </Drawer>
    </>
  );
}
