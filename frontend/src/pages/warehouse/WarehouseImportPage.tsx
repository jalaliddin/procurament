import { useCallback } from 'react';
import { Alert, Stack } from '@mantine/core';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useParams, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { PageHeader } from '@/components/PageHeader';
import { ErrorState, ForbiddenState, NotFoundState, PageLoader } from '@/components/states';
import type { Warehouse } from '@/types/api';
import { ImportHistory, ImportWizard, type ImportColumn } from '../imports/ImportWizard';

export function WarehouseImportPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const qc = useQueryClient();
  const [params, setParams] = useSearchParams();
  const batchId = params.get('batch') ? Number(params.get('batch')) : null;
  const query = useQuery({ queryKey: ['warehouse', id], queryFn: async () => (await api.get<{ data: Warehouse }>(`/warehouses/${id}`)).data.data });
  const onFinished = useCallback(() => {
    ['stock-balances', 'stock-movements', 'warehouses', 'imports'].forEach((k) => void qc.invalidateQueries({ queryKey: [k] }));
  }, [qc]);

  if (query.isLoading) return <PageLoader />;
  if (query.isError) {
    const status = toApiError(query.error).status;
    return status === 403 ? <ForbiddenState /> : status === 404 ? <NotFoundState /> : <ErrorState onRetry={() => void query.refetch()} />;
  }
  const warehouse = query.data!;
  const columns: ImportColumn[] = [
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
        {!warehouse.can_manage_stock || !warehouse.is_active ? <Alert color="yellow">{t('warehouse.importNotAllowed')}</Alert> : (
          <ImportWizard type="stock_balances" targetId={warehouse.id} templateUrl="/warehouses/import-template" templateName="ombor-qoldiq-shablon.xlsx"
            columns={columns} batchId={batchId} onBatch={(b) => setParams(b ? { batch: String(b) } : {})} onFinished={onFinished} />
        )}
        <ImportHistory type="stock_balances" targetId={warehouse.id} onOpen={(b) => setParams({ batch: String(b) })} />
      </Stack>
    </>
  );
}
