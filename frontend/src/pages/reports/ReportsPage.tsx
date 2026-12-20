import { useState } from 'react';
import { Anchor, Badge, Button, Grid, Group, NavLink, Paper, Stack, Text, Title } from '@mantine/core';
import { IconChartBar, IconDownload, IconFileTypePdf } from '@tabler/icons-react';
import { useQuery } from '@tanstack/react-query';
import { DataTable, type DataTableColumn } from 'mantine-datatable';
import { Link, Navigate, useNavigate, useParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api, downloadFile } from '@/api/client';
import { useAuth } from '@/auth/AuthProvider';
import { PageHeader } from '@/components/PageHeader';
import { EmptyState, ErrorState, PageLoader } from '@/components/states';
import { notifyError } from '@/components/notify';
import { formatDate, formatDateTime, formatInt, formatMoney, formatQty } from '@/lib/format';
import type { ReportColumn, ReportData, ReportMeta, ReportRow } from '@/types/api';
import { defaultFilters, ReportFilterBar, toReportParams, type ReportFilterValues } from './ReportFilterBar';
import { FULL_BADGE_STYLES } from '@/components/badgeStyles';

const NUMERIC = new Set(['money', 'qty', 'int', 'year', 'percent']);

function renderValue(col: ReportColumn, row: ReportRow) {
  const value = row[col.key];
  if (value === null || value === undefined || value === '') return <Text size="sm" c="dimmed">—</Text>;
  switch (col.type) {
    case 'badge': {
      const b = value as { label: string; color: string };
      return <Badge color={b.color} variant="light" styles={FULL_BADGE_STYLES}>{b.label}</Badge>;
    }
    case 'date': return formatDate(String(value));
    case 'datetime': return formatDateTime(String(value));
    case 'money': return formatMoney(String(value), 'UZS', false);
    case 'qty': return formatQty(String(value));
    case 'int': return formatInt(value as number);
    case 'year': return String(value);
    case 'percent': return `${String(value).replace('.', ',')}%`;
    default: {
      const link = col.link ? row[col.link] : null;
      return link ? <Anchor component={Link} to={String(link)} size="sm">{String(value)}</Anchor> : String(value);
    }
  }
}

export function ReportsPage() {
  const { t } = useTranslation();
  const { key } = useParams();
  const navigate = useNavigate();
  const list = useQuery({ queryKey: ['reports'], queryFn: async () => (await api.get<{ data: ReportMeta[] }>('/reports')).data.data, staleTime: 5 * 60_000 });

  if (list.isLoading) return <PageLoader />;
  if (list.isError) return <ErrorState onRetry={() => void list.refetch()} />;
  const reports = list.data ?? [];
  if (!reports.length) return <EmptyState title={t('reports.none')} />;
  const current = reports.find((r) => r.key === key);
  if (!current) return <Navigate to={`/reports/${reports[0].key}`} replace />;

  return (
    <>
      <PageHeader title={t('reports.title')} description={t('reports.description')} />
      <Grid gap="lg">
        <Grid.Col span={{ base: 12, lg: 3 }}>
          <Paper p="xs">
            {reports.map((r, i) => (
              <NavLink key={r.key} active={r.key === current.key} label={`${i + 1}. ${r.title}`} leftSection={<IconChartBar size={16} />}
                onClick={() => navigate(`/reports/${r.key}`)} styles={{ label: { whiteSpace: 'normal' } }} />
            ))}
          </Paper>
        </Grid.Col>
        <Grid.Col span={{ base: 12, lg: 9 }}>
          <ReportView key={current.key} report={current} />
        </Grid.Col>
      </Grid>
    </>
  );
}

function ReportView({ report }: { report: ReportMeta }) {
  const { t } = useTranslation();
  const { can } = useAuth();
  const [filters, setFilters] = useState<ReportFilterValues>(defaultFilters);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(50);
  const [exporting, setExporting] = useState<'xlsx' | 'pdf' | null>(null);
  const params = toReportParams(filters, report.filters);

  const query = useQuery({
    queryKey: ['report', report.key, params, page, perPage],
    queryFn: async () => (await api.get<{ data: ReportData }>(`/reports/${report.key}`, { params: { ...params, page, per_page: perPage } })).data.data,
    placeholderData: (prev) => (prev?.report.key === report.key ? prev : undefined),
  });

  const changeFilters = (v: ReportFilterValues) => { setFilters(v); setPage(1); };
  const exportFile = async (format: 'xlsx' | 'pdf') => {
    setExporting(format);
    try {
      await downloadFile(`/reports/${report.key}/export`, { ...params, format }, `${report.key}.${format}`);
    } catch (e) {
      notifyError(e);
    } finally {
      setExporting(null);
    }
  };

  const data = query.data;
  const columns: DataTableColumn<ReportRow>[] = (data?.columns ?? []).map((col, i) => ({
    accessor: col.key,
    title: col.label,
    textAlign: NUMERIC.has(col.type) ? 'right' : 'left',
    noWrap: NUMERIC.has(col.type) || col.type === 'date' || col.type === 'datetime' || col.type === 'badge',
    // Excel kengligidan (belgi) minimal piksel kenglik: matn ustunlari haddan tashqari bo‘linmasin
    titleStyle: { minWidth: Math.min(320, Math.max(60, (col.width ?? 12) * 7)) },
    render: (row) => renderValue(col, row),
    footer: data && data.rows.length > 0 && (i === 0 || data.totals[col.key] !== undefined)
      ? (i === 0 ? <Text fw={700} size="sm">{t('common.total')}</Text> : <Text fw={700} size="sm">{renderValue(col, data.totals)}</Text>)
      : undefined,
  }));

  return (
    <Stack gap="md">
      <Paper p="md">
        <Group justify="space-between" align="flex-start" mb="sm" gap="sm">
          <div style={{ minWidth: 0, flex: 1 }}>
            <Title order={4}>{report.title}</Title>
            <Text size="sm" c="dimmed">{report.description}</Text>
          </div>
          {can('reports.export') && (
            <Group gap="xs">
              <Button variant="default" leftSection={<IconDownload size={16} />} loading={exporting === 'xlsx'} onClick={() => void exportFile('xlsx')}>{t('common.export')}</Button>
              <Button variant="default" leftSection={<IconFileTypePdf size={16} />} loading={exporting === 'pdf'} onClick={() => void exportFile('pdf')}>{t('common.exportPdf')}</Button>
            </Group>
          )}
        </Group>
        <ReportFilterBar value={filters} onChange={changeFilters} fields={report.filters} />
      </Paper>

      {query.isError ? <Paper><ErrorState message={(query.error as Error)?.message} onRetry={() => void query.refetch()} /></Paper> : (
        <Paper p={0} style={{ overflow: 'hidden' }}>
          <DataTable<ReportRow>
            withTableBorder={false}
            borderRadius={0}
            striped
            highlightOnHover
            minHeight={data?.rows.length ? undefined : 240}
            fetching={query.isFetching}
            records={(data?.rows ?? []).map((r, i) => ({ ...r, __row: (page - 1) * perPage + i }))}
            idAccessor="__row"
            columns={columns}
            noRecordsText={t('common.noData')}
            totalRecords={data?.meta.total ?? 0}
            recordsPerPage={perPage}
            page={page}
            onPageChange={setPage}
            recordsPerPageOptions={[25, 50, 100, 200]}
            onRecordsPerPageChange={(n) => { setPerPage(n); setPage(1); }}
            recordsPerPageLabel={t('common.recordsPerPage')}
            paginationText={({ from, to, totalRecords }) => t('common.paginationText', { from, to, total: totalRecords })}
            scrollAreaProps={{ type: 'auto' }}
          />
        </Paper>
      )}
      {data && <Text size="xs" c="dimmed" ta="right">{t('reports.generatedAt', { time: formatDateTime(data.meta.generated_at) })}</Text>}
    </Stack>
  );
}
