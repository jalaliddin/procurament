import { useCallback } from 'react';
import { Stack } from '@mantine/core';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useParams, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { ErrorState, ForbiddenState, NotFoundState, PageLoader } from '@/components/states';
import type { AnnualPlan } from '@/types/api';
import { ImportHistory, ImportWizard, type ImportColumn } from '../imports/ImportWizard';
import { Alert } from '@mantine/core';

export function AnnualPlanImportPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const qc = useQueryClient();
  const [params, setParams] = useSearchParams();
  const batchId = params.get('batch') ? Number(params.get('batch')) : null;
  const query = useQuery({
    queryKey: ['annual-plan', id],
    queryFn: async () => (await api.get<{ data: AnnualPlan }>(`/annual-plans/${id}`)).data.data,
  });
  const onFinished = useCallback(() => {
    void qc.invalidateQueries({ queryKey: ['annual-plan', id] });
    void qc.invalidateQueries({ queryKey: ['annual-plan-items'] });
    void qc.invalidateQueries({ queryKey: ['imports'] });
  }, [qc, id]);

  if (query.isLoading) return <PageLoader />;
  if (query.isError) {
    const status = toApiError(query.error).status;
    return status === 403 ? <ForbiddenState /> : status === 404 ? <NotFoundState /> : <ErrorState onRetry={() => void query.refetch()} />;
  }
  const plan = query.data!;

  // Fayldagi qiymatlar; xizmatlar shaklida miqdor va narx o‘rniga «taxminiy qiymat» bo‘ladi
  const columns: ImportColumn[] = [
    { key: 'name', label: t('imports.cols.name') },
    { key: 'unit', label: t('imports.cols.unit') },
    { key: 'quantity', label: t('imports.cols.quantity'), align: 'right' },
    { key: 'unit_price', label: t('imports.cols.unit_price'), align: 'right' },
    { key: 'estimated_cost', label: t('imports.cols.estimated_cost'), align: 'right' },
    { key: 'object_name', label: t('imports.cols.object_name') },
  ];
  const templates = [
    { url: '/annual-plans/import-template', params: { variant: 'mtr' }, name: 'talabnoma-mtr-shablon.xlsx', label: t('imports.templateMtr') },
    { url: '/annual-plans/import-template', params: { variant: 'services' }, name: 'talabnoma-xizmatlar-shablon.xlsx', label: t('imports.templateServices') },
  ];

  return (
    <>
      <PageHeader title={t('imports.planTitle')} description={plan.title} badge={<StatusBadge label={plan.status_label} color={plan.status_color} />}
        breadcrumbs={[{ label: t('plans.title'), to: '/annual-plans' }, { label: `${plan.year} · ${plan.department?.name ?? ''}`, to: `/annual-plans/${plan.id}` }, { label: t('common.import') }]} />
      <Stack>
        {!plan.can?.update && !batchId ? (
          <Alert color="yellow">{t('imports.notEditable')}</Alert>
        ) : (
          <ImportWizard type="annual_plan_items" targetId={plan.id} templates={templates} templateHint={t('imports.planTemplateHint')}
            columns={columns} batchId={batchId} onBatch={(b) => setParams(b ? { batch: String(b) } : {})} onFinished={onFinished} />
        )}
        <ImportHistory type="annual_plan_items" targetId={plan.id} onOpen={(b) => setParams({ batch: String(b) })} />
      </Stack>
    </>
  );
}
