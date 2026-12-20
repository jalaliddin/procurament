import { ActionIcon, Badge, Text, Tooltip } from '@mantine/core';
import { IconDownload } from '@tabler/icons-react';
import { useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import { downloadFile } from '@/api/client';
import { useList } from '@/api/crud';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { notifyError } from '@/components/notify';
import { formatDateTime } from '@/lib/format';
import type { ImportBatch } from '@/types/api';

const COLORS: Record<string, string> = { previewed: 'blue', queued: 'cyan', processing: 'cyan', completed: 'green', failed: 'red', cancelled: 'gray' };

/** Import turi → maqsad obyektdagi import sahifasi */
export const IMPORT_ROUTES: Record<string, (targetId: number, batchId: number) => string> = {
  annual_plan_items: (target, batch) => `/annual-plans/${target}/import?batch=${batch}`,
  stock_balances: (target, batch) => `/warehouses/${target}/import?batch=${batch}`,
};

export function ImportsPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const table = useTableState({ column: 'id', direction: 'desc' });
  const query = useList<ImportBatch>('imports', '/imports', table.params);

  return (
    <>
      <PageHeader title={t('imports.title')} description={t('imports.description')} />
      <ServerTable<ImportBatch>
        table={table}
        query={query}
        withSearch={false}
        emptyTitle={t('imports.empty')}
        onRowClick={(b) => IMPORT_ROUTES[b.type] && navigate(IMPORT_ROUTES[b.type](b.target_id, b.id))}
        columns={[
          { accessor: 'created_at', title: t('common.date'), render: (b) => formatDateTime(b.created_at) },
          { accessor: 'type', title: t('common.type'), render: (b) => t(`imports.types.${b.type}`) },
          { accessor: 'target_label', title: t('imports.target'), render: (b) => b.target_label ?? '—' },
          { accessor: 'original_name', title: t('imports.file'), render: (b) => <Text size="sm">{b.original_name}</Text> },
          { accessor: 'status', title: t('common.status'), render: (b) => <Badge color={COLORS[b.status]} variant="light">{b.status_label}</Badge> },
          { accessor: 'counts', title: t('imports.counts'), render: (b) => <Text size="xs">{t('imports.shortCounts', { total: b.total_rows, imported: b.imported_rows, errors: b.error_rows })}</Text> },
          { accessor: 'actions', title: '', width: 60, render: (b) => (
            <Tooltip label={t('imports.downloadOriginal')}>
              <ActionIcon variant="subtle" aria-label={t('imports.downloadOriginal')} onClick={(e) => { e.stopPropagation(); void downloadFile(`/imports/${b.id}/file`, undefined, b.original_name).catch(notifyError); }}>
                <IconDownload size={16} />
              </ActionIcon>
            </Tooltip>
          ) },
        ]}
      />
    </>
  );
}
