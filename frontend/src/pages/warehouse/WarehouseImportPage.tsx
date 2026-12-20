import { useCallback } from 'react';
import { Alert, List, Paper, SegmentedControl, SimpleGrid, Stack, Text } from '@mantine/core';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useParams, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { PageHeader } from '@/components/PageHeader';
import { ErrorState, ForbiddenState, NotFoundState, PageLoader } from '@/components/states';
import { formatDate, formatQty } from '@/lib/format';
import type { ImportBatch, StockSyncLine, Warehouse } from '@/types/api';
import { ImportHistory, ImportWizard, type ImportColumn } from '../imports/ImportWizard';

type Mode = 'stock_report_1c' | 'stock_balances';

export function WarehouseImportPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const qc = useQueryClient();
  const [params, setParams] = useSearchParams();
  const batchId = params.get('batch') ? Number(params.get('batch')) : null;
  const mode: Mode = params.get('mode') === 'stock_balances' ? 'stock_balances' : 'stock_report_1c';
  const query = useQuery({ queryKey: ['warehouse', id], queryFn: async () => (await api.get<{ data: Warehouse }>(`/warehouses/${id}`)).data.data });
  const onFinished = useCallback(() => {
    ['stock-balances', 'stock-movements', 'warehouses', 'imports', 'catalog-items'].forEach((k) => void qc.invalidateQueries({ queryKey: [k] }));
  }, [qc]);

  if (query.isLoading) return <PageLoader />;
  if (query.isError) {
    const status = toApiError(query.error).status;
    return status === 403 ? <ForbiddenState /> : status === 404 ? <NotFoundState /> : <ErrorState onRetry={() => void query.refetch()} />;
  }
  const warehouse = query.data!;
  const setBatch = (b: number | null) => setParams(b ? { mode, batch: String(b) } : { mode });

  const columns: ImportColumn[] = mode === 'stock_report_1c' ? [
    { key: 'code', label: t('imports.cols.code'), from: 'values' },
    { key: 'name', label: t('imports.cols.name') },
    { key: 'unit', label: t('imports.cols.unit') },
    { key: 'group', label: t('imports.cols.group') },
    { key: 'current_quantity', label: t('imports.cols.current'), align: 'right', from: 'values', format: 'qty' },
    { key: 'quantity', label: t('imports.cols.newQty'), align: 'right', from: 'values', format: 'qty' },
    { key: 'change', label: t('imports.cols.change'), align: 'right', from: 'values', format: 'change' },
  ] : [
    { key: 'catalog_code', label: t('imports.cols.catalog_code') },
    { key: 'name', label: t('imports.cols.name') },
    { key: 'quantity', label: t('imports.cols.quantity'), align: 'right' },
    { key: 'unit_price', label: t('imports.cols.unit_price'), align: 'right' },
  ];

  return (
    <>
      <PageHeader title={t('warehouse.importTitle')} description={warehouse.name}
        breadcrumbs={[{ label: t('warehouse.title'), to: '/warehouses' }, { label: warehouse.name }, { label: t('common.import') }]} />
      <Stack>
        {!batchId && (
          <SegmentedControl value={mode} onChange={(v) => setParams({ mode: v })} data={[
            { value: 'stock_report_1c', label: t('warehouse.importMode1c') },
            { value: 'stock_balances', label: t('warehouse.importModeTemplate') },
          ]} style={{ alignSelf: 'flex-start' }} />
        )}
        {!warehouse.can_manage_stock || !warehouse.is_active ? <Alert color="yellow">{t('warehouse.importNotAllowed')}</Alert> : mode === 'stock_report_1c' ? (
          <>
            {!batchId && <Text size="sm" c="dimmed">{t('warehouse.import1cHint')}</Text>}
            <ImportWizard key={mode} type="stock_report_1c" targetId={warehouse.id} dropHint={t('warehouse.import1cDrop')}
              columns={columns} summary={(b) => <SyncSummary batch={b} />} batchId={batchId} onBatch={setBatch} onFinished={onFinished} />
          </>
        ) : (
          <ImportWizard key={mode} type="stock_balances" targetId={warehouse.id} templateHint={t('warehouse.importTemplateHint')}
            templates={[{ url: '/warehouses/import-template', name: 'ombor-qoldiq-shablon.xlsx', label: t('imports.downloadTemplate') }]}
            columns={columns} batchId={batchId} onBatch={setBatch} onFinished={onFinished} />
        )}
        <ImportHistory type={mode} targetId={warehouse.id} onOpen={(b) => setParams({ mode, batch: String(b) })} />
      </Stack>
    </>
  );
}

/** Tenglashtirish xulosasi: nechta tovar qo‘shiladi/o‘zgaradi va hisobotda yo‘qlari bilan nima bo‘ladi. */
function SyncSummary({ batch }: { batch: ImportBatch }) {
  const { t } = useTranslation();
  const s = batch.summary;
  if (!s) return null;
  const done = batch.status === 'completed';

  return (
    <Paper p="md" withBorder>
      <Stack gap="sm">
        {s.section && <Text fw={600}>{t('warehouse.sync.report', { section: s.section, date: s.report_date ? formatDate(s.report_date) : '—' })}</Text>}
        {!done && (
          <SimpleGrid cols={{ base: 2, sm: 4 }}>
            {(['created', 'increase', 'decrease', 'unchanged'] as const).map((k) => (
              <div key={k}>
                <Text size="xs" c="dimmed">{t(`warehouse.sync.${k}`)}</Text>
                <Text fw={700}>{s[k]}</Text>
              </div>
            ))}
          </SimpleGrid>
        )}
        {done && batch.result ? (
          <>
            <Text size="sm">{t('warehouse.sync.zeroedDone', { n: batch.result.zeroed })}</Text>
            {batch.result.kept > 0 && <Text size="sm" c="yellow.8">{t('warehouse.sync.keptDone', { n: batch.result.kept })}</Text>}
          </>
        ) : (
          <>
            {s.zeroed_count > 0 && <Lines title={t('warehouse.sync.zeroed', { n: s.zeroed_count })} lines={s.zeroed} total={s.zeroed_count} color="red" />}
            {s.kept_count > 0 && <Lines title={t('warehouse.sync.kept', { n: s.kept_count })} lines={s.kept} total={s.kept_count} color="yellow" showReserved />}
          </>
        )}
      </Stack>
    </Paper>
  );
}

function Lines({ title, lines, total, color, showReserved }: { title: string; lines: StockSyncLine[]; total: number; color: string; showReserved?: boolean }) {
  const { t } = useTranslation();

  return (
    <Alert color={color} variant="light" title={title}>
      <List size="sm" spacing={2}>
        {lines.map((l, i) => (
          <List.Item key={`${l.code}-${i}`}>
            {l.code && <Text span size="sm" c="dimmed">{l.code} · </Text>}
            {l.name} — {formatQty(l.quantity)}
            {showReserved && <Text span size="sm" c="dimmed"> ({t('warehouse.sync.reserved', { qty: formatQty(l.reserved) })})</Text>}
          </List.Item>
        ))}
      </List>
      {total > lines.length && <Text size="xs" c="dimmed" mt={4}>{t('warehouse.sync.more', { n: total - lines.length })}</Text>}
    </Alert>
  );
}
