import { Badge, Group, Paper, Stack, Table, Text, Tooltip } from '@mantine/core';
import { IconAlertTriangle } from '@tabler/icons-react';
import { useQuery } from '@tanstack/react-query';
import dayjs from 'dayjs';
import { useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { EmptyState, ErrorState, PageLoader } from '@/components/states';
import { formatDateTime, formatMoney } from '@/lib/format';
import type { InboxRow } from '@/types/api';

export function ApprovalsInboxPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const query = useQuery({
    queryKey: ['approvals-inbox'],
    queryFn: async () => (await api.get<{ data: InboxRow[]; meta: { total: number } }>('/approvals/inbox')).data,
    refetchInterval: 60_000,
  });

  return (
    <>
      <PageHeader title={t('inbox.title')} description={t('inbox.description')}
        badge={query.data ? <Badge variant="light" size="lg">{query.data.meta.total}</Badge> : undefined} />
      {query.isLoading ? <PageLoader /> : query.isError ? <ErrorState onRetry={() => void query.refetch()} /> : !query.data?.data.length ? (
        <EmptyState title={t('inbox.empty')} description={t('inbox.emptyHint')} />
      ) : (
        <Paper withBorder p={0}>
          <Table.ScrollContainer minWidth={900}>
            <Table highlightOnHover verticalSpacing="sm">
              <Table.Thead>
                <Table.Tr>
                  <Table.Th>{t('inbox.document')}</Table.Th>
                  <Table.Th>{t('common.department')}</Table.Th>
                  <Table.Th>{t('inbox.author')}</Table.Th>
                  <Table.Th ta="right">{t('requests.total')}</Table.Th>
                  <Table.Th>{t('common.status')}</Table.Th>
                  <Table.Th>{t('inbox.waiting')}</Table.Th>
                </Table.Tr>
              </Table.Thead>
              <Table.Tbody>
                {query.data.data.map((row) => (
                  <Table.Tr key={`${row.type}-${row.id}`} style={{ cursor: 'pointer' }} onClick={() => navigate(row.url)}>
                    <Table.Td>
                      <Stack gap={2}>
                        <Group gap={6}>
                          <Badge size="xs" variant="outline" color={row.type === 'purchase_request' ? 'blue' : 'teal'}>{row.type_label}</Badge>
                          <Text size="sm" ff="monospace">{row.number}</Text>
                          {row.exceeds_limit && <Tooltip label={t('requests.exceedsLimit')}><IconAlertTriangle size={14} color="var(--mantine-color-orange-6)" /></Tooltip>}
                        </Group>
                        <Text size="sm" fw={500} lineClamp={1}>{row.title}</Text>
                      </Stack>
                    </Table.Td>
                    <Table.Td><Text size="sm">{row.department}</Text><Text size="xs" c="dimmed">{row.organization}</Text></Table.Td>
                    <Table.Td><Text size="sm">{row.author}</Text></Table.Td>
                    <Table.Td ta="right"><Text size="sm" fw={500}>{formatMoney(row.amount, row.currency, false)}</Text></Table.Td>
                    <Table.Td><StatusBadge label={row.status_label} color={row.status_color} /></Table.Td>
                    <Table.Td>
                      <Text size="sm">{row.submitted_at ? dayjs(row.submitted_at).fromNow() : '—'}</Text>
                      <Text size="xs" c="dimmed">{formatDateTime(row.submitted_at)}</Text>
                    </Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Table.ScrollContainer>
        </Paper>
      )}
    </>
  );
}
