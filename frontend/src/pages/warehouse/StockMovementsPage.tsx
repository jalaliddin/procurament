import { Badge, Button, Group, Select, Stack, Text } from '@mantine/core';
import { DatePickerInput } from '@mantine/dates';
import { IconDownload } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { downloadFile } from '@/api/client';
import { buildParams } from '@/api/params';
import { useList } from '@/api/crud';
import { useLookups } from '@/api/lookups';
import { notifyError } from '@/components/notify';
import { formatDateTime, formatQty, toApiDate } from '@/lib/format';
import type { StockMovement } from '@/types/api';

const TYPE_COLORS: Record<string, string> = { initial: 'gray', receipt: 'green', issue: 'red', adjustment: 'orange', reserve: 'blue', release: 'cyan', issue_reserved: 'grape' };

function Signed({ value }: { value: string }) {
  const n = Number(value);
  if (!n) return <Text size="sm" c="dimmed">—</Text>;
  return <Text size="sm" fw={600} c={n > 0 ? 'green.8' : 'red.7'}>{n > 0 ? '+' : '−'}{formatQty(value.replace('-', ''))}</Text>;
}

export function StockMovementsPage() {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const table = useTableState({ column: 'id', direction: 'desc' });
  const query = useList<StockMovement>('stock-movements', '/stock-movements', table.params);
  const dates = [table.filters.date_from as string | undefined, table.filters.date_to as string | undefined];

  const exportXlsx = () => {
    void downloadFile('/stock-movements/export', buildParams({ ...table.params, page: undefined, per_page: undefined }), 'ombor-harakatlari.xlsx').catch(notifyError);
  };

  return (
    <>
      <PageHeader title={t('stock.movementsTitle')} description={t('stock.movementsDescription')} breadcrumbs={[{ label: t('nav.warehouse') }, { label: t('stock.movementsTitle') }]}
        actions={<Button variant="default" leftSection={<IconDownload size={16} />} onClick={exportXlsx}>{t('common.export')}</Button>} />
      <ServerTable<StockMovement>
        table={table}
        query={query}
        columnsKey="stock-movements-table"
        searchPlaceholder={t('stock.searchMovement')}
        emptyTitle={t('stock.emptyMovements')}
        toolbar={
          <>
            <Select placeholder={t('stock.warehouse')} data={(lookups?.warehouses ?? []).map((w) => ({ value: String(w.id), label: w.name }))}
              value={(table.filters.warehouse_id as string) ?? null} onChange={(v) => table.setFilter('warehouse_id', v)} clearable allowDeselect w={180} />
            <Select placeholder={t('common.type')} data={lookups?.stock_movement_types ?? []} value={(table.filters.type as string) ?? null}
              onChange={(v) => table.setFilter('type', v)} clearable allowDeselect w={190} />
            <DatePickerInput type="range" placeholder={t('stock.period')} valueFormat="DD.MM.YYYY" clearable w={240}
              value={[dates[0] ?? null, dates[1] ?? null]}
              onChange={([from, to]) => { table.setFilter('date_from', toApiDate(from) ?? undefined); table.setFilter('date_to', toApiDate(to) ?? undefined); }} />
          </>
        }
        columns={[
          { accessor: 'created_at', title: t('common.date'), sortable: true, width: 140, render: (m) => formatDateTime(m.created_at) },
          { accessor: 'number', title: t('stock.number'), sortable: true, render: (m) => <Text size="sm" ff="monospace">{m.number}</Text> },
          { accessor: 'type', title: t('common.type'), render: (m) => <Badge color={TYPE_COLORS[m.type]} variant="light">{m.type_label}</Badge> },
          { accessor: 'catalog_item', title: t('common.name'), render: (m) => (
            <Stack gap={0}><Text size="sm">{m.catalog_item?.name}</Text><Text size="xs" c="dimmed">{m.catalog_item?.code} · {m.warehouse?.name}</Text></Stack>
          ) },
          { accessor: 'quantity_change', title: t('stock.quantityChange'), textAlign: 'right', render: (m) => <Signed value={m.quantity_change} /> },
          { accessor: 'reserved_change', title: t('stock.reservedChange'), textAlign: 'right', toggleable: true, render: (m) => <Signed value={m.reserved_change} /> },
          { accessor: 'balance_after', title: t('stock.balanceAfter'), textAlign: 'right', render: (m) => `${formatQty(m.balance_after)} ${m.catalog_item?.unit ?? ''}` },
          { accessor: 'document_number', title: t('stock.document'), toggleable: true, render: (m) => m.document_number ?? '—' },
          { accessor: 'comment', title: t('common.comment'), toggleable: true, render: (m) => <Text size="xs" lineClamp={2}>{m.comment}</Text> },
          { accessor: 'user', title: t('common.user'), toggleable: true, render: (m) => m.user?.name },
        ]}
      />
      <Group justify="flex-end" mt="xs"><Text size="xs" c="dimmed">{t('stock.journalImmutable')}</Text></Group>
    </>
  );
}
