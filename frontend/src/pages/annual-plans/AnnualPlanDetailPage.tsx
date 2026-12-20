import { useState } from 'react';
import { Badge, Button, Group, Menu, Modal, Paper, SimpleGrid, Stack, Tabs, Text, TextInput } from '@mantine/core';
import { IconDots, IconDownload, IconEdit, IconFileImport, IconTrash } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api, downloadFile, toApiError } from '@/api/client';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { ErrorState, ForbiddenState, NotFoundState, PageLoader } from '@/components/states';
import { WorkflowActions } from '@/components/workflow/WorkflowActions';
import { AttachmentsPanel } from '@/components/documents/AttachmentsPanel';
import { CommentsPanel } from '@/components/documents/CommentsPanel';
import { TimelinePanel } from '@/components/documents/TimelinePanel';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { formatDateTime, formatMoney } from '@/lib/format';
import type { AnnualPlan } from '@/types/api';
import { PlanItemsTab } from './PlanItemsTab';
import { PlanVersionsTab } from './PlanVersionsTab';

export function AnnualPlanDetailPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [params, setParams] = useSearchParams();
  const tab = params.get('tab') ?? 'items';
  const [editingTitle, setEditingTitle] = useState(false);

  const query = useQuery({
    queryKey: ['annual-plan', id],
    queryFn: async () => (await api.get<{ data: AnnualPlan }>(`/annual-plans/${id}`)).data.data,
  });
  const remove = useMutation({ mutationFn: () => api.delete(`/annual-plans/${id}`) });

  if (query.isLoading) return <PageLoader />;
  if (query.isError) {
    const status = toApiError(query.error).status;
    if (status === 403) return <ForbiddenState />;
    if (status === 404) return <NotFoundState />;
    return <ErrorState onRetry={() => void query.refetch()} />;
  }
  const plan = query.data!;
  const refresh = () => {
    void qc.invalidateQueries({ queryKey: ['annual-plan', id] });
    void qc.invalidateQueries({ queryKey: ['annual-plan-items'] });
    void qc.invalidateQueries({ queryKey: ['annual-plans'] });
    void qc.invalidateQueries({ queryKey: ['timeline', 'annual-plans', plan.id] });
    void qc.invalidateQueries({ queryKey: ['annual-plan-versions', plan.id] });
  };

  return (
    <>
      <PageHeader
        title={plan.title}
        badge={<StatusBadge label={plan.status_label} color={plan.status_color} />}
        breadcrumbs={[{ label: t('plans.title'), to: '/annual-plans' }, { label: `${plan.year} · ${plan.department?.name ?? ''}` }]}
        actions={
          <Group gap="xs">
            <WorkflowActions baseUrl={`/annual-plans/${plan.id}`} status={plan.status} actions={plan.available_actions ?? []} onDone={refresh} />
            {plan.can?.update && (
              <Button variant="default" leftSection={<IconFileImport size={16} />} onClick={() => navigate(`/annual-plans/${plan.id}/import`)}>{t('plans.importExcel')}</Button>
            )}
            <Menu position="bottom-end" withinPortal>
              <Menu.Target>
                <Button variant="default" px="xs" aria-label={t('common.actions')}><IconDots size={18} /></Button>
              </Menu.Target>
              <Menu.Dropdown>
                <Menu.Label>{t('plans.exportExcel')}</Menu.Label>
                {(['mtr', 'services'] as const).map((variant) => (
                  <Menu.Item key={variant} leftSection={<IconDownload size={16} />}
                    onClick={() => void downloadFile(`/annual-plans/${plan.id}/export`, { variant }, `talabnoma-${variant}.xlsx`).catch(notifyError)}>
                    {t(variant === 'mtr' ? 'plans.exportMtr' : 'plans.exportServices')}
                  </Menu.Item>
                ))}
                {(plan.can?.update || plan.can?.delete) && <Menu.Divider />}
                {plan.can?.update && <Menu.Item leftSection={<IconEdit size={16} />} onClick={() => setEditingTitle(true)}>{t('plans.editTitle')}</Menu.Item>}
                {plan.can?.delete && (
                  <Menu.Item color="red" leftSection={<IconTrash size={16} />} onClick={() => confirmAction({
                    message: t('plans.deleteConfirm'),
                    onConfirm: async () => {
                      try { await remove.mutateAsync(); notifySuccess(t('common.deleted')); void qc.invalidateQueries({ queryKey: ['annual-plans'] }); navigate('/annual-plans'); } catch (e) { notifyError(e); }
                    },
                  })}>{t('common.delete')}</Menu.Item>
                )}
              </Menu.Dropdown>
            </Menu>
          </Group>
        }
      />

      <Paper p="md" mb="md">
        <SimpleGrid cols={{ base: 2, sm: 3, lg: 6 }} spacing="md">
          <Info label={t('common.organization')} value={plan.organization?.name} />
          <Info label={t('common.department')} value={plan.department?.name} />
          <Info label={t('plans.total')} value={<Text fw={700}>{formatMoney(plan.total_amount, plan.currency)}</Text>} />
          <Info label={t('plans.approvedTotal')} value={plan.approved_total_amount ? formatMoney(plan.approved_total_amount, plan.currency) : '—'} />
          <Info label={t('plans.version')} value={plan.version ? <Badge variant="light">v{plan.version}</Badge> : t('plans.notApproved')} />
          <Info label={t('plans.createdBy')} value={<><Text size="sm">{plan.creator?.name}</Text><Text size="xs" c="dimmed">{formatDateTime(plan.created_at)}</Text></>} />
        </SimpleGrid>
        {plan.status === 'revision' && <Text size="sm" c="yellow.8" mt="sm">{t('plans.revisionHint')}</Text>}
      </Paper>

      <Tabs value={tab} onChange={(v) => setParams(v === 'items' ? {} : { tab: v ?? 'items' }, { replace: true })} keepMounted={false}>
        <Tabs.List mb="md">
          <Tabs.Tab value="items">{t('common.items')} {plan.items_count ? <Badge size="xs" variant="light" ml={4}>{plan.items_count}</Badge> : null}</Tabs.Tab>
          <Tabs.Tab value="versions">{t('plans.versions')}</Tabs.Tab>
          <Tabs.Tab value="files">{t('common.files')}</Tabs.Tab>
          <Tabs.Tab value="comments">{t('common.comments')}</Tabs.Tab>
          <Tabs.Tab value="timeline">{t('common.timeline')}</Tabs.Tab>
        </Tabs.List>
        <Tabs.Panel value="items"><PlanItemsTab plan={plan} onChanged={refresh} /></Tabs.Panel>
        <Tabs.Panel value="versions"><PlanVersionsTab plan={plan} /></Tabs.Panel>
        <Tabs.Panel value="files"><AttachmentsPanel type="annual-plans" id={plan.id} canAttach={!!plan.can?.attach} /></Tabs.Panel>
        <Tabs.Panel value="comments"><CommentsPanel type="annual-plans" id={plan.id} canComment={!!plan.can?.comment} /></Tabs.Panel>
        <Tabs.Panel value="timeline"><TimelinePanel type="annual-plans" id={plan.id} /></Tabs.Panel>
      </Tabs>

      {editingTitle && <TitleModal plan={plan} onClose={() => setEditingTitle(false)} onSaved={refresh} />}
    </>
  );
}

function Info({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <Stack gap={2}>
      <Text size="xs" c="dimmed" tt="uppercase" fw={600}>{label}</Text>
      {typeof value === 'string' || value === undefined ? <Text size="sm">{value ?? '—'}</Text> : value}
    </Stack>
  );
}

function TitleModal({ plan, onClose, onSaved }: { plan: AnnualPlan; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation();
  const [title, setTitle] = useState(plan.title);
  const [error, setError] = useState<string | null>(null);
  const save = useMutation({
    mutationFn: () => api.put(`/annual-plans/${plan.id}`, { title }),
    onSuccess: () => { notifySuccess(t('common.saved')); onSaved(); onClose(); },
    onError: (e) => { const err = toApiError(e); if (err.errors.title) setError(err.errors.title[0]); else notifyError(err); },
  });
  return (
    <Modal opened onClose={onClose} title={t('plans.editTitle')} centered>
      <Stack>
        <TextInput label={t('plans.planTitle')} withAsterisk value={title} onChange={(e) => { setTitle(e.currentTarget.value); setError(null); }} maxLength={255} error={error} data-autofocus />
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!title.trim()}>{t('common.save')}</Button>
        </Group>
      </Stack>
    </Modal>
  );
}
