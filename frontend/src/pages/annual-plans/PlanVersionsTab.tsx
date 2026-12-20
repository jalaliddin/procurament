import { useState } from 'react';
import { Badge, Modal, Paper, ScrollArea, Table, Text } from '@mantine/core';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import { EmptyState, ErrorState, PageLoader } from '@/components/states';
import { formatDateTime, formatMoney, formatQty, monthName } from '@/lib/format';
import type { AnnualPlan, AnnualPlanVersion } from '@/types/api';

export function PlanVersionsTab({ plan }: { plan: AnnualPlan }) {
  const { t } = useTranslation();
  const [open, setOpen] = useState<number | null>(null);
  const query = useQuery({
    queryKey: ['annual-plan-versions', plan.id],
    queryFn: async () => (await api.get<{ data: AnnualPlanVersion[] }>(`/annual-plans/${plan.id}/versions`)).data.data,
  });

  if (query.isLoading) return <PageLoader />;
  if (query.isError) return <ErrorState onRetry={() => void query.refetch()} />;
  if (!query.data?.length) return <EmptyState title={t('plans.noVersions')} description={t('plans.noVersionsHint')} />;

  return (
    <>
      <Paper p={0}>
        <Table verticalSpacing="sm" highlightOnHover>
          <Table.Thead>
            <Table.Tr>
              <Table.Th>{t('plans.version')}</Table.Th>
              <Table.Th>{t('plans.approvedBy')}</Table.Th>
              <Table.Th ta="right">{t('plans.itemsCount')}</Table.Th>
              <Table.Th ta="right">{t('plans.total')}</Table.Th>
            </Table.Tr>
          </Table.Thead>
          <Table.Tbody>
            {query.data.map((v) => (
              <Table.Tr key={v.id} style={{ cursor: 'pointer' }} onClick={() => setOpen(v.version)}>
                <Table.Td><Badge variant={v.version === plan.version ? 'filled' : 'light'}>v{v.version}</Badge></Table.Td>
                <Table.Td><Text size="sm">{v.approver?.name ?? '—'}</Text><Text size="xs" c="dimmed">{formatDateTime(v.approved_at)}</Text></Table.Td>
                <Table.Td ta="right">{v.items_count}</Table.Td>
                <Table.Td ta="right">{formatMoney(v.total_amount, plan.currency)}</Table.Td>
              </Table.Tr>
            ))}
          </Table.Tbody>
        </Table>
      </Paper>
      {open !== null && <VersionModal planId={plan.id} version={open} currency={plan.currency} onClose={() => setOpen(null)} />}
    </>
  );
}

function VersionModal({ planId, version, currency, onClose }: { planId: number; version: number; currency: string; onClose: () => void }) {
  const { t } = useTranslation();
  const query = useQuery({
    queryKey: ['annual-plan-version', planId, version],
    queryFn: async () => (await api.get<{ data: AnnualPlanVersion }>(`/annual-plans/${planId}/versions/${version}`)).data.data,
  });

  return (
    <Modal opened onClose={onClose} title={t('plans.versionTitle', { v: version })} size="90%">
      {query.isLoading ? <PageLoader /> : query.isError ? <ErrorState onRetry={() => void query.refetch()} /> : (
        <ScrollArea>
          <Table verticalSpacing="xs" striped miw={900}>
            <Table.Thead>
              <Table.Tr>
                <Table.Th>№</Table.Th>
                <Table.Th>{t('common.name')}</Table.Th>
                <Table.Th>{t('common.unit')}</Table.Th>
                <Table.Th ta="right">{t('common.quantity')}</Table.Th>
                <Table.Th ta="right">{t('common.price')}</Table.Th>
                <Table.Th ta="right">{t('common.amount')}</Table.Th>
                <Table.Th>{t('common.month')}</Table.Th>
              </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
              {query.data?.snapshot?.items.map((i) => (
                <Table.Tr key={i.id}>
                  <Table.Td>{i.line_no}</Table.Td>
                  <Table.Td><Text size="sm">{i.name}</Text>{i.catalog_code && <Text size="xs" c="dimmed">{i.catalog_code}</Text>}</Table.Td>
                  <Table.Td>{i.unit}</Table.Td>
                  <Table.Td ta="right">{formatQty(i.quantity)}</Table.Td>
                  <Table.Td ta="right">{formatMoney(i.unit_price, currency, false)}</Table.Td>
                  <Table.Td ta="right">{formatMoney(i.total_amount, currency, false)}</Table.Td>
                  <Table.Td>{monthName(i.expected_month)}</Table.Td>
                </Table.Tr>
              ))}
            </Table.Tbody>
          </Table>
          <Text ta="right" fw={700} mt="sm">{t('plans.total')}: {formatMoney(query.data?.total_amount, currency)}</Text>
        </ScrollArea>
      )}
    </Modal>
  );
}
