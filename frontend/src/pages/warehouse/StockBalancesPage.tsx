import { useState } from 'react';
import { ActionIcon, Button, Checkbox, Group, Select, Stack, Text, Tooltip } from '@mantine/core';
import { IconArrowsExchange, IconDownload, IconPlus } from '@tabler/icons-react';
import { useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { downloadFile } from '@/api/client';
import { buildParams } from '@/api/params';
import { useList } from '@/api/crud';
import { toOptions, useLookups } from '@/api/lookups';
import { useAuth } from '@/auth/AuthProvider';
import { notifyError } from '@/components/notify';
import { formatMoney, formatQty } from '@/lib/format';
import type { StockBalance } from '@/types/api';
import { MovementModal } from './MovementModal';

export function StockBalancesPage() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const { data: lookups } = useLookups();
  const [params] = useSearchParams();
  const table = useTableState({ column: 'name', direction: 'asc' }, { warehouse_id: params.get('warehouse') ?? undefined, hide_empty: '1' });
  const query = useList<StockBalance>('stock-balances', '/stock-balances', table.params);
  const [movement, setMovement] = useState<StockBalance | null | undefined>(undefined);
  const manage = can('stock.manage');

  const exportXlsx = () => {
    void downloadFile('/stock-balances/export', buildParams({ ...table.params, page: undefined, per_page: undefined }), 'ombor-qoldiqlari.xlsx').catch(notifyError);
  };

  return (
    <>
      <PageHeader title={t('stock.balancesTitle')} description={t('stock.balancesDescription')} breadcrumbs={[{ label: t('nav.warehouse') }, { label: t('stock.balancesTitle') }]}
        actions={
          <Group gap="xs">
            <Button variant="default" leftSection={<IconDownload size={16} />} onClick={exportXlsx}>{t('common.export')}</Button>
            {manage && <Button leftSection={<IconPlus size={16} />} onClick={() => setMovement(null)}>{t('stock.newMovement')}</Button>}
          </Group>
        } />
      <ServerTable<StockBalance>
        table={table}
        query={query}
        columnsKey="stock-balances-table"
        searchPlaceholder={t('stock.searchItem')}
        emptyTitle={t('stock.emptyBalances')}
        rowColor={(b) => (Number(b.available_quantity) <= 0 ? 'gray.6' : undefined)}
        toolbar={
          <>
            <Select placeholder={t('stock.warehouse')} data={(lookups?.warehouses ?? []).map((w) => ({ value: String(w.id), label: w.name }))}
              value={(table.filters.warehouse_id as string) ?? null} onChange={(v) => table.setFilter('warehouse_id', v)} clearable allowDeselect w={200} />
            <Select placeholder={t('common.category')} data={toOptions(lookups?.categories)} value={(table.filters.category_id as string) ?? null}
              onChange={(v) => table.setFilter('category_id', v)} searchable clearable allowDeselect w={200} />
            <Checkbox label={t('stock.onlyAvailable')} checked={table.filters.only_available === '1'} onChange={(e) => table.setFilter('only_available', e.currentTarget.checked ? '1' : undefined)} />
            <Checkbox label={t('stock.hideEmpty')} checked={table.filters.hide_empty === '1'} onChange={(e) => table.setFilter('hide_empty', e.currentTarget.checked ? '1' : undefined)} />
          </>
        }
        columns={[
          { accessor: 'code', title: t('common.code'), sortable: true, width: 120, render: (b) => b.catalog_item?.code },
          { accessor: 'name', title: t('common.name'), sortable: true, render: (b) => (
            <Stack gap={0} maw={380}>
              <Text size="sm" fw={500}>{b.catalog_item?.name}</Text>
              {b.catalog_item?.specifications_text && <Text size="xs" c="dimmed" lineClamp={1}>{b.catalog_item.specifications_text}</Text>}
            </Stack>
          ) },
          { accessor: 'warehouse', title: t('stock.warehouse'), sortable: true, toggleable: true, render: (b) => b.warehouse?.name },
          { accessor: 'category', title: t('common.category'), toggleable: true, render: (b) => b.catalog_item?.category },
          { accessor: 'quantity', title: t('stock.quantity'), sortable: true, textAlign: 'right', render: (b) => `${formatQty(b.quantity)} ${b.catalog_item?.unit ?? ''}` },
          { accessor: 'reserved_quantity', title: t('stock.reserved'), sortable: true, textAlign: 'right', render: (b) => (Number(b.reserved_quantity) ? formatQty(b.reserved_quantity) : '—') },
          { accessor: 'available_quantity', title: t('stock.available'), textAlign: 'right', render: (b) => <Text size="sm" fw={600} c={Number(b.available_quantity) > 0 ? 'green.8' : 'dimmed'}>{formatQty(b.available_quantity)}</Text> },
          { accessor: 'last_unit_price', title: t('stock.lastPrice'), toggleable: true, textAlign: 'right', render: (b) => (b.last_unit_price ? formatMoney(b.last_unit_price, b.currency, false) : '—') },
          { accessor: 'total_value', title: t('stock.value'), toggleable: true, textAlign: 'right', render: (b) => (b.total_value ? formatMoney(b.total_value, b.currency, false) : '—') },
          ...(manage ? [{ accessor: 'actions', title: '', width: 50, render: (b: StockBalance) => (
            <Tooltip label={t('stock.newMovement')}>
              <ActionIcon variant="subtle" aria-label={t('stock.newMovement')} onClick={(e) => { e.stopPropagation(); setMovement(b); }}><IconArrowsExchange size={16} /></ActionIcon>
            </Tooltip>
          ) }] : []),
        ]}
      />
      {movement !== undefined && <MovementModal balance={movement} onClose={() => setMovement(undefined)} />}
    </>
  );
}
