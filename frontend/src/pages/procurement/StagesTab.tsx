import { useState } from 'react';
import { ActionIcon, Badge, Button, Drawer, Group, Modal, Paper, Select, SimpleGrid, Stack, Table, Tabs, Text, Textarea, Timeline, Tooltip } from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { IconCheck, IconEdit, IconHistory, IconPaperclip, IconPlayerPlay, IconArrowRight } from '@tabler/icons-react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { AttachmentsPanel } from '@/components/documents/AttachmentsPanel';
import { CommentsPanel } from '@/components/documents/CommentsPanel';
import { EmptyState, ErrorState, PageLoader } from '@/components/states';
import { notifyError, notifySuccess } from '@/components/notify';
import { formatDate, formatDateTime, toApiDate, todayTashkent } from '@/lib/format';
import type { ProcurementAssignment, ProcurementStage, ProcurementStageLog } from '@/types/api';
import { DelayBadge, ResponsibleSelect, StageStatusBadge } from './parts';

const STAGE_STATUSES = ['pending', 'in_progress', 'completed', 'skipped'] as const;

export function StagesTab({ assignment, onChanged }: { assignment: ProcurementAssignment; onChanged: () => void }) {
  const { t } = useTranslation();
  const [editing, setEditing] = useState<ProcurementStage | null>(null);
  const [drawer, setDrawer] = useState<{ stage: ProcurementStage; tab: 'docs' | 'history' } | null>(null);
  const canManage = !!assignment.can?.manage;
  const quick = useMutation({
    mutationFn: ({ stage, status }: { stage: ProcurementStage; status: string }) => api.put(`/procurement-stages/${stage.id}`, { status }),
    onSuccess: () => { notifySuccess(t('stage.saved')); onChanged(); },
    onError: (e) => notifyError(e),
  });

  const stages = assignment.stages ?? [];
  if (!stages.length) return <EmptyState title={t('procurement.noStages')} description={t('procurement.noStagesHint')} />;

  return (
    <Paper p={0} style={{ overflow: 'hidden' }}>
      <Table.ScrollContainer minWidth={980}>
        <Table striped highlightOnHover verticalSpacing="sm" stickyHeader>
          <Table.Thead>
            <Table.Tr>
              <Table.Th w={40}>№</Table.Th>
              <Table.Th>{t('stage.name')}</Table.Th>
              <Table.Th w={170}>{t('stage.status')}</Table.Th>
              <Table.Th w={110}>{t('stage.startedAt')}</Table.Th>
              <Table.Th>{t('stage.plannedEnd')}</Table.Th>
              <Table.Th>{t('stage.actualEnd')}</Table.Th>
              <Table.Th>{t('stage.responsible')}</Table.Th>
              <Table.Th ta="right">{t('common.actions')}</Table.Th>
            </Table.Tr>
          </Table.Thead>
          <Table.Tbody>
            {stages.map((s) => (
              <Table.Tr key={s.id} bg={s.is_overdue && !s.is_done ? 'var(--mantine-color-red-0)' : undefined}>
                <Table.Td>{s.sort_order}</Table.Td>
                <Table.Td>
                  <Text size="sm" fw={500}>{s.name}</Text>
                  {s.comment && <Text size="xs" c="dimmed" lineClamp={2} maw={320}>{s.comment}</Text>}
                </Table.Td>
                <Table.Td><StageStatusBadge status={s.status} label={s.status_label} /></Table.Td>
                <Table.Td>{formatDate(s.started_at)}</Table.Td>
                <Table.Td>
                  <Group gap={6} wrap="nowrap">
                    <Text size="sm">{formatDate(s.planned_end_date)}</Text>
                    <DelayBadge days={s.delay_days} />
                  </Group>
                </Table.Td>
                <Table.Td>{formatDate(s.actual_end_date)}</Table.Td>
                <Table.Td><Text size="sm">{s.responsible?.name ?? '—'}</Text></Table.Td>
                <Table.Td>
                  <Group gap={4} justify="flex-end" wrap="nowrap">
                    {canManage && s.status === 'pending' && (
                      <Tooltip label={t('stage.start')}>
                        <ActionIcon variant="light" aria-label={t('stage.start')} loading={quick.isPending && quick.variables?.stage.id === s.id}
                          onClick={() => quick.mutate({ stage: s, status: 'in_progress' })}><IconPlayerPlay size={16} /></ActionIcon>
                      </Tooltip>
                    )}
                    {canManage && s.status === 'in_progress' && (
                      <Tooltip label={t('stage.finish')}>
                        <ActionIcon variant="light" color="green" aria-label={t('stage.finish')} loading={quick.isPending && quick.variables?.stage.id === s.id}
                          onClick={() => quick.mutate({ stage: s, status: 'completed' })}><IconCheck size={16} /></ActionIcon>
                      </Tooltip>
                    )}
                    {canManage && (
                      <Tooltip label={t('stage.edit')}>
                        <ActionIcon variant="subtle" aria-label={t('stage.edit')} onClick={() => setEditing(s)}><IconEdit size={16} /></ActionIcon>
                      </Tooltip>
                    )}
                    <Tooltip label={t('stage.documents')}>
                      <ActionIcon variant="subtle" aria-label={t('stage.documents')} onClick={() => setDrawer({ stage: s, tab: 'docs' })} pos="relative">
                        <IconPaperclip size={16} />
                        {(s.attachments_count ?? 0) + (s.comments_count ?? 0) > 0 && (
                          <Badge size="xs" circle pos="absolute" top={-4} right={-4}>{(s.attachments_count ?? 0) + (s.comments_count ?? 0)}</Badge>
                        )}
                      </ActionIcon>
                    </Tooltip>
                    <Tooltip label={t('stage.history')}>
                      <ActionIcon variant="subtle" aria-label={t('stage.history')} onClick={() => setDrawer({ stage: s, tab: 'history' })}><IconHistory size={16} /></ActionIcon>
                    </Tooltip>
                  </Group>
                </Table.Td>
              </Table.Tr>
            ))}
          </Table.Tbody>
        </Table>
      </Table.ScrollContainer>

      {editing && <StageEditModal stage={editing} assignment={assignment} onClose={() => setEditing(null)} onDone={onChanged} />}
      {drawer && <StageDrawer stage={drawer.stage} initialTab={drawer.tab} assignment={assignment} onClose={() => { setDrawer(null); onChanged(); }} />}
    </Paper>
  );
}

interface StageForm {
  status: string;
  started_at: string | null;
  planned_end_date: string | null;
  actual_end_date: string | null;
  responsible_id: number | null;
  comment: string;
}

function StageEditModal({ stage, assignment, onClose, onDone }: { stage: ProcurementStage; assignment: ProcurementAssignment; onClose: () => void; onDone: () => void }) {
  const { t } = useTranslation();
  const [form, setForm] = useState<StageForm>({
    status: stage.status,
    started_at: stage.started_at,
    planned_end_date: stage.planned_end_date,
    actual_end_date: stage.actual_end_date,
    responsible_id: stage.responsible_id,
    comment: stage.comment ?? '',
  });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const set = <K extends keyof StageForm>(key: K, value: StageForm[K]) => setForm((f) => ({ ...f, [key]: value }));
  const today = todayTashkent();

  const save = useMutation({
    mutationFn: () => api.put(`/procurement-stages/${stage.id}`, {
      ...form,
      // Holatga mos bo‘lmagan sanalarni server o‘zi tozalaydi; yuborilmasa mavjud qiymat saqlanadi
      started_at: form.status === 'pending' ? null : form.started_at,
      actual_end_date: form.status === 'completed' ? form.actual_end_date : null,
      comment: form.comment.trim() || null,
    }),
    onSuccess: () => { notifySuccess(t('stage.saved')); onDone(); onClose(); },
    onError: (e) => {
      const err = toApiError(e);
      if (err.status === 422 && Object.keys(err.errors).length) setErrors(Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0]])));
      else notifyError(err);
    },
  });

  return (
    <Modal opened onClose={onClose} title={t('stage.editTitle', { name: stage.name })} size="lg" centered>
      <Stack>
        <Select label={t('stage.fields.status')} withAsterisk allowDeselect={false} value={form.status} onChange={(v) => set('status', v ?? 'pending')}
          data={STAGE_STATUSES.map((s) => ({ value: s, label: t(`stage.statuses.${s}`) }))} error={errors.status} />
        <SimpleGrid cols={{ base: 1, sm: 3 }}>
          <DateInput label={t('stage.fields.started_at')} valueFormat="DD.MM.YYYY" clearable maxDate={today} disabled={form.status === 'pending'}
            placeholder={form.status === 'pending' ? '—' : formatDate(today)}
            value={form.status === 'pending' ? null : form.started_at} onChange={(v) => set('started_at', toApiDate(v))} error={errors.started_at} />
          <DateInput label={t('stage.fields.planned_end_date')} valueFormat="DD.MM.YYYY" clearable
            value={form.planned_end_date} onChange={(v) => set('planned_end_date', toApiDate(v))} error={errors.planned_end_date} />
          <DateInput label={t('stage.fields.actual_end_date')} valueFormat="DD.MM.YYYY" clearable maxDate={today} disabled={form.status !== 'completed'}
            placeholder={form.status === 'completed' ? formatDate(today) : '—'}
            value={form.status === 'completed' ? form.actual_end_date : null} onChange={(v) => set('actual_end_date', toApiDate(v))} error={errors.actual_end_date} />
        </SimpleGrid>
        <ResponsibleSelect label={t('stage.fields.responsible_id')} organizationId={assignment.ssc_organization?.id}
          value={form.responsible_id} onChange={(v) => set('responsible_id', v)} error={errors.responsible_id} />
        <Textarea label={t('stage.fields.comment')} withAsterisk={form.status === 'skipped' && stage.status !== 'skipped'}
          description={form.status === 'skipped' ? t('stage.skippedHint') : undefined}
          autosize minRows={2} maxLength={2000} value={form.comment} onChange={(e) => set('comment', e.currentTarget.value)} error={errors.comment} />
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          <Button onClick={() => save.mutate()} loading={save.isPending}>{t('common.save')}</Button>
        </Group>
      </Stack>
    </Modal>
  );
}

function StageDrawer({ stage, initialTab, assignment, onClose }: { stage: ProcurementStage; initialTab: 'docs' | 'history'; assignment: ProcurementAssignment; onClose: () => void }) {
  const { t } = useTranslation();
  const [tab, setTab] = useState<string>(initialTab);
  return (
    <Drawer opened onClose={onClose} position="right" size="xl" title={<Group gap="xs"><Text fw={600}>{stage.sort_order}. {stage.name}</Text><StageStatusBadge status={stage.status} label={stage.status_label} /></Group>}>
      <Tabs value={tab} onChange={(v) => setTab(v ?? 'docs')} keepMounted={false}>
        <Tabs.List mb="md">
          <Tabs.Tab value="docs">{t('common.files')}</Tabs.Tab>
          <Tabs.Tab value="comments">{t('common.comments')}</Tabs.Tab>
          <Tabs.Tab value="history">{t('stage.history')}</Tabs.Tab>
        </Tabs.List>
        <Tabs.Panel value="docs"><AttachmentsPanel type="procurement-stages" id={stage.id} canAttach={!!assignment.can?.attach} /></Tabs.Panel>
        <Tabs.Panel value="comments"><CommentsPanel type="procurement-stages" id={stage.id} canComment={!!assignment.can?.comment} /></Tabs.Panel>
        <Tabs.Panel value="history"><StageHistory stageId={stage.id} /></Tabs.Panel>
      </Tabs>
    </Drawer>
  );
}

function StageHistory({ stageId }: { stageId: number }) {
  const { t } = useTranslation();
  const query = useQuery({
    queryKey: ['stage-logs', stageId],
    queryFn: async () => (await api.get<{ data: ProcurementStageLog[] }>(`/procurement-stages/${stageId}/logs`)).data.data,
  });
  if (query.isLoading) return <PageLoader />;
  if (query.isError) return <ErrorState onRetry={() => void query.refetch()} />;
  if (!query.data?.length) return <EmptyState title={t('stage.historyEmpty')} />;

  const show = (field: string, value: unknown) => {
    if (value === null || value === undefined || value === '') return '—';
    if (field.endsWith('_date') || field === 'started_at') return formatDate(String(value));
    if (field === 'status') return t(`stage.statuses.${String(value)}`);
    return String(value);
  };

  return (
    <Timeline bulletSize={20} lineWidth={2}>
      {query.data.map((log) => (
        <Timeline.Item key={log.id} title={
          <Group gap={6}>
            <Text size="sm" fw={600}>{t(`stage.logActions.${log.action}`)}</Text>
            {log.action === 'status_changed' && (
              <Group gap={4}>
                <Badge size="sm" variant="light" color="gray">{log.old_status_label}</Badge>
                <IconArrowRight size={12} />
                <Badge size="sm" variant="light">{log.new_status_label}</Badge>
              </Group>
            )}
          </Group>
        }>
          <Text size="xs" c="dimmed">{log.user?.name} · {formatDateTime(log.created_at)}</Text>
          {Object.entries(log.changes ?? {}).filter(([f]) => !['status', 'responsible_id', 'comment'].includes(f)).map(([field, [from, to]]) => (
            <Text size="sm" key={field}>{t(`stage.fields.${field}`)}: {show(field, from)} → {show(field, to)}</Text>
          ))}
          {log.changes?.responsible_id && <Text size="sm">{t('stage.responsibleChanged')}</Text>}
          {log.comment && <Text size="sm" mt={4} style={{ whiteSpace: 'pre-wrap' }}>«{log.comment}»</Text>}
        </Timeline.Item>
      ))}
    </Timeline>
  );
}
