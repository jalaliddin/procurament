import { type ReactNode, useEffect, useRef, useState } from 'react';
import { Alert, Badge, Button, Checkbox, Group, Loader, Paper, Radio, SegmentedControl, SimpleGrid, Stack, Stepper, Switch, Table, Text, ThemeIcon } from '@mantine/core';
import { Dropzone } from '@mantine/dropzone';
import { IconAlertTriangle, IconCheck, IconDownload, IconFileSpreadsheet, IconX } from '@tabler/icons-react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api, downloadFile, toApiError } from '@/api/client';
import { buildParams } from '@/api/params';
import { FULL_BADGE_STYLES } from '@/components/badgeStyles';
import { notifyError, notifySuccess } from '@/components/notify';
import { PageLoader } from '@/components/states';
import { formatDate, formatDateTime, formatQty } from '@/lib/format';
import type { ImportBatch, ImportRow, Paginated } from '@/types/api';

const ROW_COLORS: Record<string, string> = { valid: 'green', invalid: 'red', duplicate: 'yellow', imported: 'teal', skipped: 'gray', failed: 'red' };
const BATCH_COLORS: Record<string, string> = { previewed: 'blue', queued: 'cyan', processing: 'cyan', completed: 'green', failed: 'red', cancelled: 'gray' };

export interface ImportColumn {
  key: string;
  label: string;
  align?: 'right';
  /** raw — fayldagi qiymat (standart), values — tekshirilgan/hisoblangan qiymat */
  from?: 'raw' | 'values';
  format?: 'qty' | 'change';
}

export interface ImportTemplate {
  url: string;
  params?: Record<string, unknown>;
  name: string;
  label: string;
}

interface ReportSection {
  index: number;
  title: string;
  date: string | null;
  items: number;
}

function cellValue(r: ImportRow, c: ImportColumn): ReactNode {
  const v = (c.from === 'values' ? r.values : r.raw)[c.key];
  if (v === null || v === undefined || v === '') return '';
  if (c.format === 'qty') return formatQty(String(v));
  if (c.format === 'change') {
    const n = Number(v);
    if (!n) return <Text span size="sm" c="dimmed">0</Text>;
    return <Text span size="sm" fw={600} c={n > 0 ? 'teal.8' : 'red.8'}>{n > 0 ? '+' : ''}{formatQty(String(v))}</Text>;
  }
  return String(v);
}

/**
 * Umumiy Excel import ustasi: shablon → yuklash → preview (xatolar qator raqami bilan, takroriylar) → tasdiq → natija.
 * Tasdiqlanmaguncha maqsad obyektga hech narsa yozilmaydi.
 */
export function ImportWizard({ type, targetId, templates = [], templateHint, dropHint, columns, summary, batchId, onBatch, onFinished }: {
  type: string;
  targetId: number;
  templates?: ImportTemplate[];
  templateHint?: string;
  dropHint?: string;
  columns: ImportColumn[];
  /** Preview va natija ustidagi qo‘shimcha xulosa (masalan, ombor tenglashtirishi) */
  summary?: (batch: ImportBatch) => ReactNode;
  batchId: number | null;
  onBatch: (id: number | null) => void;
  onFinished: () => void;
}) {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const batchQuery = useQuery({
    queryKey: ['import', batchId],
    queryFn: async () => (await api.get<{ data: ImportBatch }>(`/imports/${batchId}`)).data.data,
    enabled: !!batchId,
    refetchInterval: (q) => (q.state.data && ['queued', 'processing'].includes(q.state.data.status) ? 2000 : false),
  });
  const batch = batchId ? batchQuery.data : undefined;
  const step = !batchId ? 0 : batch?.status === 'previewed' ? 1 : 2;

  // Import yakunlanganda maqsad obyekt ma’lumotlarini yangilash (bir marta)
  const notified = useRef<number | null>(null);
  const completedId = batch?.status === 'completed' ? batch.id : null;
  useEffect(() => {
    if (completedId && notified.current !== completedId) {
      notified.current = completedId;
      onFinished();
    }
  }, [completedId, onFinished]);

  return (
    <Stack>
      <Stepper active={step} size="sm" allowNextStepsSelect={false}>
        <Stepper.Step label={t('imports.stepUpload')} description={t('imports.stepUploadDesc')} />
        <Stepper.Step label={t('imports.stepPreview')} description={t('imports.stepPreviewDesc')} />
        <Stepper.Step label={t('imports.stepResult')} description={t('imports.stepResultDesc')} />
      </Stepper>

      {step === 0 && <UploadStep type={type} targetId={targetId} templates={templates} templateHint={templateHint} dropHint={dropHint} onUploaded={(b) => { qc.setQueryData(['import', b.id], b); onBatch(b.id); }} />}
      {batchId && !batch && <PageLoader />}
      {step === 1 && batch && <PreviewStep batch={batch} columns={columns} summary={summary} onChanged={(b) => { qc.setQueryData(['import', b.id], b); void qc.invalidateQueries({ queryKey: ['imports'] }); }} onReset={() => onBatch(null)} />}
      {step === 2 && batch && <ResultStep batch={batch} columns={columns} summary={summary} onNew={() => onBatch(null)} />}
    </Stack>
  );
}

function UploadStep({ type, targetId, templates, templateHint, dropHint, onUploaded }: {
  type: string;
  targetId: number;
  templates: ImportTemplate[];
  templateHint?: string;
  dropHint?: string;
  onUploaded: (b: ImportBatch) => void;
}) {
  const { t } = useTranslation();
  const [error, setError] = useState<string | null>(null);
  // Faylda bir nechta bo‘lim (masalan, 1C hisobotida ikki ombor) — qaysi biri yuklanishini foydalanuvchi tanlaydi
  const [pending, setPending] = useState<{ file: File; sections: ReportSection[]; message: string } | null>(null);
  const [section, setSection] = useState<string | null>(null);
  const upload = useMutation({
    mutationFn: async ({ file, section }: { file: File; section?: number }) => {
      const form = new FormData();
      form.append('type', type);
      form.append('target_id', String(targetId));
      form.append('file', file);
      if (section !== undefined) form.append('section', String(section));
      return (await api.post<{ data: ImportBatch }>('/imports', form)).data.data;
    },
    onSuccess: onUploaded,
    onError: (e, vars) => {
      const err = toApiError(e);
      if (err.code === 'section_required' && Array.isArray(err.details.sections)) {
        setPending({ file: vars.file, sections: err.details.sections as ReportSection[], message: err.message });
        setSection(null);
        return;
      }
      setError(err.errors.file?.[0] ?? err.message);
    },
  });

  return (
    <Paper p="lg">
      <Stack>
        {templates.length > 0 && (
          <Group justify="space-between" wrap="wrap">
            <div>
              <Text fw={600}>{t('imports.templateTitle')}</Text>
              <Text size="sm" c="dimmed">{templateHint ?? t('imports.templateHint')}</Text>
            </div>
            <Group gap="xs">
              {templates.map((tpl) => (
                <Button key={tpl.name} variant="light" leftSection={<IconDownload size={16} />} onClick={() => void downloadFile(tpl.url, tpl.params, tpl.name).catch(notifyError)}>
                  {tpl.label}
                </Button>
              ))}
            </Group>
          </Group>
        )}
        {pending ? (
          <Stack gap="sm">
            <Alert color="blue" icon={<IconFileSpreadsheet size={18} />} title={pending.file.name}>{pending.message}</Alert>
            <Radio.Group value={section} onChange={setSection} label={t('imports.chooseSection')}>
              <Stack gap={6} mt={6}>
                {pending.sections.map((s) => (
                  <Radio key={s.index} value={String(s.index)}
                    label={t('imports.sectionOption', { title: s.title, n: s.items, date: s.date ? formatDate(s.date) : '—' })} />
                ))}
              </Stack>
            </Radio.Group>
            <Group justify="flex-end">
              <Button variant="default" onClick={() => setPending(null)}>{t('imports.uploadAnother')}</Button>
              <Button disabled={section === null} loading={upload.isPending} onClick={() => upload.mutate({ file: pending.file, section: Number(section) })}>
                {t('imports.checkSection')}
              </Button>
            </Group>
          </Stack>
        ) : (
          <Dropzone onDrop={(files) => { setError(null); if (files[0]) upload.mutate({ file: files[0] }); }} multiple={false} loading={upload.isPending}
            accept={['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel']} maxSize={10 * 1024 * 1024}
            onReject={() => setError(t('imports.rejected'))}>
            <Stack align="center" gap={6} mih={140} justify="center" style={{ pointerEvents: 'none' }}>
              <IconFileSpreadsheet size={40} stroke={1.4} />
              <Text fw={500} ta="center">{dropHint ?? t('imports.dropHere')}</Text>
              <Text size="xs" c="dimmed">{t('imports.limits')}</Text>
            </Stack>
          </Dropzone>
        )}
        {error && <Alert color="red" icon={<IconAlertTriangle size={18} />} title={t('imports.fileError')}>{error}</Alert>}
      </Stack>
    </Paper>
  );
}

function Counter({ label, value, color }: { label: string; value: number; color: string }) {
  return (
    <Paper p="md" withBorder>
      <Text size="xs" c="dimmed" tt="uppercase" fw={600}>{label}</Text>
      <Text size="xl" fw={700} c={value ? color : undefined}>{value}</Text>
    </Paper>
  );
}

function RowsTable({ batch, columns, filter, overrides, onOverride }: {
  batch: ImportBatch;
  columns: ImportColumn[];
  filter: string;
  overrides?: Record<number, { decision: 'import' | 'skip'; status: string }>;
  onOverride?: (row: ImportRow, decision: 'import' | 'skip') => void;
}) {
  const { t } = useTranslation();
  const [page, setPage] = useState(1);
  const query = useQuery({
    queryKey: ['import-rows', batch.id, batch.status, filter, page],
    queryFn: async () => (await api.get<Paginated<ImportRow>>(`/imports/${batch.id}/rows`, { params: buildParams({ page, per_page: 50, filter: { status: filter === 'all' ? undefined : filter } }) })).data,
    placeholderData: keepPreviousData,
  });

  if (query.isLoading) return <PageLoader />;
  const rows = query.data?.data ?? [];
  const lastPage = query.data?.meta.last_page ?? 1;
  const strategyDefault = (r: ImportRow) => (r.status === 'valid' ? 'import' : batch.duplicate_strategy === 'import' ? 'import' : 'skip');

  return (
    <Paper p={0}>
      <Table.ScrollContainer minWidth={900}>
        <Table verticalSpacing="xs" striped>
          <Table.Thead>
            <Table.Tr>
              <Table.Th w={70}>{t('imports.row')}</Table.Th>
              <Table.Th w={130}>{t('common.status')}</Table.Th>
              {columns.map((c) => <Table.Th key={c.key} ta={c.align}>{c.label}</Table.Th>)}
              <Table.Th>{t('imports.problems')}</Table.Th>
              {onOverride && <Table.Th w={110}>{t('imports.importIt')}</Table.Th>}
            </Table.Tr>
          </Table.Thead>
          <Table.Tbody>
            {rows.map((r) => (
              <Table.Tr key={r.id}>
                <Table.Td>{r.row_number}</Table.Td>
                <Table.Td><Badge color={ROW_COLORS[r.status]} variant="light" styles={FULL_BADGE_STYLES}>{r.status_label}</Badge></Table.Td>
                {columns.map((c) => (
                  <Table.Td key={c.key} ta={c.align} c={r.errors.some((e) => e.field === c.key) ? 'red' : undefined} fw={r.errors.some((e) => e.field === c.key) ? 600 : undefined}>
                    {cellValue(r, c)}
                  </Table.Td>
                ))}
                <Table.Td>
                  {r.errors.map((e, i) => <Text key={i} size="xs" c="red">• {e.message}</Text>)}
                  {r.message && <Text size="xs" c="yellow.8">{r.message}</Text>}
                  {typeof r.raw.note === 'string' && <Text size="xs" c="dimmed">{r.raw.note}</Text>}
                </Table.Td>
                {onOverride && (
                  <Table.Td>
                    {r.status !== 'invalid' && (
                      <Switch size="sm" checked={(overrides?.[r.row_number]?.decision ?? strategyDefault(r)) === 'import'}
                        onChange={(e) => onOverride(r, e.currentTarget.checked ? 'import' : 'skip')} aria-label={t('imports.importIt')} />
                    )}
                  </Table.Td>
                )}
              </Table.Tr>
            ))}
          </Table.Tbody>
        </Table>
      </Table.ScrollContainer>
      {!rows.length && <Text c="dimmed" ta="center" p="md">{t('common.noData')}</Text>}
      {lastPage > 1 && (
        <Group justify="center" p="sm" gap="xs">
          <Button size="xs" variant="default" disabled={page <= 1} onClick={() => setPage(page - 1)}>‹</Button>
          <Text size="sm">{page} / {lastPage}</Text>
          <Button size="xs" variant="default" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>›</Button>
        </Group>
      )}
    </Paper>
  );
}

function PreviewStep({ batch, columns, summary, onChanged, onReset }: {
  batch: ImportBatch;
  columns: ImportColumn[];
  summary?: (batch: ImportBatch) => ReactNode;
  onChanged: (b: ImportBatch) => void;
  onReset: () => void;
}) {
  const { t } = useTranslation();
  const [filter, setFilter] = useState<string>(batch.error_rows ? 'invalid' : batch.duplicate_rows ? 'duplicate' : 'all');
  const [strategy, setStrategy] = useState<'skip' | 'import'>('skip');
  const [overrides, setOverrides] = useState<Record<number, { decision: 'import' | 'skip'; status: string }>>({});
  const [acceptPartial, setAcceptPartial] = useState(false);
  const effectiveBatch = { ...batch, duplicate_strategy: strategy };

  const confirm = useMutation({
    mutationFn: async () => (await api.post<{ data: ImportBatch }>(`/imports/${batch.id}/confirm`, {
      duplicate_strategy: strategy,
      row_overrides: Object.fromEntries(Object.entries(overrides).map(([row, o]) => [row, o.decision])),
      accept_partial: acceptPartial,
    })).data.data,
    onSuccess: (b) => { onChanged(b); if (b.status === 'completed') notifySuccess(t('imports.completedToast', { n: b.imported_rows })); },
    onError: notifyError,
  });
  const cancel = useMutation({
    mutationFn: async () => (await api.post<{ data: ImportBatch }>(`/imports/${batch.id}/cancel`)).data.data,
    onSuccess: (b) => onChanged(b),
    onError: notifyError,
  });

  const importable = batch.valid_rows + batch.duplicate_rows;
  const defaultFor = (status: string) => (status === 'valid' || strategy === 'import' ? 'import' : 'skip');
  const willImport = Object.values(overrides).reduce(
    (n, o) => n + (o.decision === 'import' ? 1 : 0) - (defaultFor(o.status) === 'import' ? 1 : 0),
    batch.valid_rows + (strategy === 'import' ? batch.duplicate_rows : 0),
  );

  return (
    <Stack>
      <SimpleGrid cols={{ base: 2, md: 4 }}>
        <Counter label={t('imports.total')} value={batch.total_rows} color="blue" />
        <Counter label={t('imports.valid')} value={batch.valid_rows} color="green" />
        <Counter label={t('imports.errors')} value={batch.error_rows} color="red" />
        <Counter label={t('imports.duplicates')} value={batch.duplicate_rows} color="yellow.8" />
      </SimpleGrid>
      <Text size="sm" c="dimmed">{t('imports.previewHint', { file: batch.original_name })}</Text>
      {summary?.(batch)}

      <Group justify="space-between" wrap="wrap">
        <SegmentedControl value={filter} onChange={setFilter} data={[
          { value: 'all', label: t('common.all') },
          { value: 'invalid', label: `${t('imports.errors')} (${batch.error_rows})` },
          { value: 'duplicate', label: `${t('imports.duplicates')} (${batch.duplicate_rows})` },
          { value: 'valid', label: `${t('imports.valid')} (${batch.valid_rows})` },
        ]} />
      </Group>
      <RowsTable batch={effectiveBatch} columns={columns} filter={filter} overrides={overrides}
        onOverride={(r, d) => setOverrides((o) => ({ ...o, [r.row_number]: { decision: d, status: r.status } }))} />

      <Paper p="md">
        <Stack gap="sm">
          {batch.duplicate_rows > 0 && (
            <Radio.Group label={t('imports.duplicateStrategy')} value={strategy} onChange={(v) => { setStrategy(v as 'skip' | 'import'); setOverrides({}); }}>
              <Group mt={6}>
                <Radio value="skip" label={t('imports.strategySkip')} />
                <Radio value="import" label={t('imports.strategyImport')} />
              </Group>
            </Radio.Group>
          )}
          {batch.error_rows > 0 && (
            <Checkbox checked={acceptPartial} onChange={(e) => setAcceptPartial(e.currentTarget.checked)}
              label={t('imports.acceptPartial', { n: batch.error_rows })} disabled={!importable} />
          )}
          {!importable && <Alert color="red" icon={<IconX size={18} />}>{t('imports.nothingValid')}</Alert>}
          <Group justify="space-between">
            <Text size="sm">{t('imports.willImport', { n: willImport })}</Text>
            <Group>
              <Button variant="default" onClick={() => cancel.mutate()} loading={cancel.isPending}>{t('imports.cancelImport')}</Button>
              <Button variant="default" onClick={onReset}>{t('imports.uploadAnother')}</Button>
              <Button onClick={() => confirm.mutate()} loading={confirm.isPending} disabled={!importable || willImport <= 0 || (batch.error_rows > 0 && !acceptPartial)}>
                {t('imports.confirm')}
              </Button>
            </Group>
          </Group>
        </Stack>
      </Paper>
    </Stack>
  );
}

function ResultStep({ batch, columns, summary, onNew }: { batch: ImportBatch; columns: ImportColumn[]; summary?: (batch: ImportBatch) => ReactNode; onNew: () => void }) {
  const { t } = useTranslation();
  const running = ['queued', 'processing'].includes(batch.status);

  return (
    <Stack>
      <Paper p="lg">
        <Group align="flex-start" wrap="nowrap">
          <ThemeIcon size={44} radius="xl" color={BATCH_COLORS[batch.status]} variant="light">
            {running ? <Loader size={20} /> : batch.status === 'completed' ? <IconCheck /> : <IconX />}
          </ThemeIcon>
          <Stack gap={4} style={{ flex: 1 }}>
            <Text fw={600}>{batch.status_label}</Text>
            {running && <Text size="sm" c="dimmed">{t('imports.queuedHint')}</Text>}
            {batch.status === 'completed' && <Text size="sm">{t('imports.resultText', { imported: batch.imported_rows, skipped: batch.skipped_rows, errors: batch.error_rows })}</Text>}
            {batch.status === 'failed' && <Text size="sm" c="red">{batch.error_message}</Text>}
            <Text size="xs" c="dimmed">{batch.original_name} · {formatDateTime(batch.completed_at ?? batch.created_at)}</Text>
          </Stack>
          {!running && <Button variant="light" onClick={onNew}>{t('imports.newImport')}</Button>}
        </Group>
      </Paper>
      {batch.status === 'completed' && summary?.(batch)}
      {batch.status !== 'cancelled' && !running && <RowsTable batch={batch} columns={columns} filter="all" />}
    </Stack>
  );
}

/** Obyekt bo‘yicha import tarixi */
export function ImportHistory({ type, targetId, onOpen }: { type: string; targetId: number; onOpen: (id: number) => void }) {
  const { t } = useTranslation();
  const query = useQuery({
    queryKey: ['imports', type, targetId],
    queryFn: async () => (await api.get<Paginated<ImportBatch>>('/imports', { params: buildParams({ per_page: 20, filter: { type, target_id: targetId } }) })).data,
  });
  if (!query.data?.data.length) return null;

  return (
    <Paper p={0}>
      <Text fw={600} p="md" pb={0}>{t('imports.history')}</Text>
      <Table verticalSpacing="xs" highlightOnHover>
        <Table.Tbody>
          {query.data.data.map((b) => (
            <Table.Tr key={b.id} style={{ cursor: 'pointer' }} onClick={() => onOpen(b.id)}>
              <Table.Td><Text size="sm">{b.original_name}</Text><Text size="xs" c="dimmed">{b.user?.name} · {formatDateTime(b.created_at)}</Text></Table.Td>
              <Table.Td><Badge color={BATCH_COLORS[b.status]} variant="light" styles={FULL_BADGE_STYLES}>{b.status_label}</Badge></Table.Td>
              <Table.Td><Text size="xs">{t('imports.shortCounts', { total: b.total_rows, imported: b.imported_rows, errors: b.error_rows })}</Text></Table.Td>
            </Table.Tr>
          ))}
        </Table.Tbody>
      </Table>
    </Paper>
  );
}
