import { useState } from 'react';
import { Alert, Badge, Button, Group, Menu, Paper, SimpleGrid, Stack, Tabs, Text, Timeline } from '@mantine/core';
import { IconAlertTriangle, IconArrowRight, IconCheck, IconDots, IconEdit, IconFileTypePdf, IconSend, IconTrash, IconArrowBackUp, IconX } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api, openFile, toApiError, type ApiError } from '@/api/client';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { ErrorState, ForbiddenState, NotFoundState, PageLoader, EmptyState } from '@/components/states';
import { WorkflowActions } from '@/components/workflow/WorkflowActions';
import { AttachmentsPanel } from '@/components/documents/AttachmentsPanel';
import { CommentsPanel } from '@/components/documents/CommentsPanel';
import { TimelinePanel } from '@/components/documents/TimelinePanel';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { formatDate, formatDateTime, formatMoney, formatQty } from '@/lib/format';
import type { LimitRow, PurchaseRequest } from '@/types/api';
import { EdoLetterCard } from '@/components/documents/EdoLetterCard';
import { RequestItemsTab } from './RequestItemsTab';
import { SendToSscModal } from './SendToSscModal';

export function PurchaseRequestDetailPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [params, setParams] = useSearchParams();
  const tab = params.get('tab') ?? 'items';
  const [sendOpen, setSendOpen] = useState(false);

  const query = useQuery({
    queryKey: ['purchase-request', id],
    queryFn: async () => (await api.get<{ data: PurchaseRequest }>(`/purchase-requests/${id}`)).data.data,
  });
  const remove = useMutation({ mutationFn: () => api.delete(`/purchase-requests/${id}`) });

  if (query.isLoading) return <PageLoader />;
  if (query.isError) {
    const status = toApiError(query.error).status;
    if (status === 403) return <ForbiddenState />;
    if (status === 404) return <NotFoundState />;
    return <ErrorState onRetry={() => void query.refetch()} />;
  }
  const pr = query.data!;
  const refresh = () => {
    ['purchase-requests', 'approvals-inbox', 'nav-counts', 'stock-reservations', 'stock-balances'].forEach((k) => void qc.invalidateQueries({ queryKey: [k] }));
    void qc.invalidateQueries({ queryKey: ['purchase-request', id] });
    void qc.invalidateQueries({ queryKey: ['timeline', 'purchase-requests', pr.id] });
  };
  const canSendToSsc = !!pr.available_actions?.some((a) => a.action === 'send_to_ssc');
  const exceeded = (pr.limits?.items ?? []).filter((l) => l.exceeds);

  return (
    <>
      <PageHeader
        title={pr.title}
        badge={<StatusBadge label={pr.status_label} color={pr.status_color} />}
        breadcrumbs={[{ label: t('requests.title'), to: '/purchase-requests' }, { label: pr.number }]}
        actions={
          <Group gap="xs">
            <WorkflowActions
              baseUrl={`/purchase-requests/${pr.id}`}
              status={pr.status}
              actions={(pr.available_actions ?? []).filter((a) => a.action !== 'send_to_ssc')}
              onDone={refresh}
              extraField={pr.can?.exceed_limit && pr.limits?.exceeds ? {
                name: 'limit_override_reason',
                label: t('requests.overrideReason'),
                description: t('requests.overrideHint'),
                required: true,
                visible: (a) => a.action === 'submit',
              } : undefined}
              onBusinessError={(err: ApiError) => {
                if (err.code !== 'limit_exceeded') return false;
                notifyError(err);
                refresh();
                return true;
              }}
            />
            {canSendToSsc && (
              <Button leftSection={<IconSend size={16} />} onClick={() => setSendOpen(true)}>{t('requests.edo.sendButton')}</Button>
            )}
            {pr.letter && (
              <Button variant="light" color="grape" leftSection={<IconFileTypePdf size={16} />} onClick={() => void openFile(pr.letter!.download_url).catch(notifyError)}>
                {t('requests.letter')}
              </Button>
            )}
            {(pr.can?.update || pr.can?.delete) && (
              <Menu position="bottom-end" withinPortal>
                <Menu.Target>
                  <Button variant="default" px="xs" aria-label={t('common.actions')}><IconDots size={18} /></Button>
                </Menu.Target>
                <Menu.Dropdown>
                  {pr.can?.update && <Menu.Item leftSection={<IconEdit size={16} />} onClick={() => navigate(`/purchase-requests/${pr.id}/edit`)}>{t('common.edit')}</Menu.Item>}
                  {pr.can?.delete && (
                    <Menu.Item color="red" leftSection={<IconTrash size={16} />} onClick={() => confirmAction({
                      message: t('requests.deleteConfirm'),
                      onConfirm: async () => {
                        try { await remove.mutateAsync(); notifySuccess(t('common.deleted')); refresh(); navigate('/purchase-requests'); } catch (e) { notifyError(e); }
                      },
                    })}>{t('common.delete')}</Menu.Item>
                  )}
                </Menu.Dropdown>
              </Menu>
            )}
          </Group>
        }
      />

      {pr.limits?.exceeds && !pr.is_final && <LimitAlert rows={exceeded} currency={pr.currency} canOverride={!!pr.can?.exceed_limit} editable={!!pr.can?.update} />}
      {pr.status === 'returned' && pr.approvals?.length ? <ReturnedAlert pr={pr} /> : null}

      {sendOpen && <SendToSscModal request={pr} onClose={() => setSendOpen(false)} onDone={refresh} />}

      <Paper p="md" mb="md">
        <SimpleGrid cols={{ base: 2, sm: 3, lg: 6 }} spacing="md">
          <Info label={t('requests.number')} value={<Text size="sm" ff="monospace" fw={600}>{pr.number}</Text>} />
          <Info label={t('common.department')} value={<><Text size="sm">{pr.department?.name}</Text><Text size="xs" c="dimmed">{pr.organization?.name}</Text></>} />
          <Info label={t('requests.requester')} value={<><Text size="sm">{pr.requester?.name}</Text><Text size="xs" c="dimmed">{formatDate(pr.request_date)}</Text></>} />
          <Info label={t('requests.plan')} value={pr.annual_plan ? <Text size="sm" component="a" href={`/annual-plans/${pr.annual_plan.id}`} c="primary" onClick={(e) => { e.preventDefault(); navigate(`/annual-plans/${pr.annual_plan!.id}`); }}>{pr.annual_plan.year} · v{pr.annual_plan.version}</Text> : '—'} />
          <Info label={t('requests.total')} value={<><Text fw={700}>{formatMoney(pr.total_amount, pr.currency)}</Text>{pr.purchase_amount !== pr.total_amount && <Text size="xs" c="dimmed">{t('requests.purchasePart')}: {formatMoney(pr.purchase_amount, pr.currency, false)}</Text>}</>} />
          <Info label={t('requests.neededBy')} value={formatDate(pr.needed_by)} />
        </SimpleGrid>
        <Text size="sm" mt="md"><Text span c="dimmed" size="sm">{t('requests.justification')}: </Text>{pr.justification}</Text>
        {pr.limit_override_reason && (
          <Text size="sm" mt={4} c="orange.8"><IconAlertTriangle size={14} style={{ verticalAlign: -2 }} /> {t('requests.overrideReason')}: {pr.limit_override_reason}</Text>
        )}
      </Paper>

      {pr.edo_letter && pr.edo_letter.files.length > 0 && <EdoLetterCard letter={pr.edo_letter} />}

      {pr.assignment && (
        <Paper p="md" mb="md" withBorder style={{ borderColor: 'var(--mantine-color-grape-3)' }}>
          <Group justify="space-between">
            <Stack gap={2}>
              <Text size="xs" c="dimmed" tt="uppercase" fw={600}>{t('requests.assignment')}</Text>
              <Group gap="xs">
                <Text fw={600} ff="monospace">{pr.assignment.number}</Text>
                <Badge variant="light" color="grape">{pr.assignment.status_label}</Badge>
              </Group>
            </Stack>
            <Info label={t('requests.ssc')} value={pr.assignment.ssc_organization?.name} />
            <Info label={t('requests.responsible')} value={pr.assignment.responsible?.name ?? t('requests.notAssigned')} />
            <Info label={t('requests.dueDate')} value={formatDate(pr.assignment.due_date)} />
            <Info label={t('requests.letterDate')} value={formatDate(pr.assignment.letter_date)} />
            <Button variant="light" color="grape" rightSection={<IconArrowRight size={16} />} onClick={() => navigate(`/procurement/${pr.assignment!.id}`)}>{t('requests.openAssignment')}</Button>
          </Group>
        </Paper>
      )}

      <Tabs value={tab} onChange={(v) => setParams(v === 'items' ? {} : { tab: v ?? 'items' }, { replace: true })} keepMounted={false}>
        <Tabs.List mb="md">
          <Tabs.Tab value="items">{t('common.items')} <Badge size="xs" variant="light" ml={4}>{pr.items?.length ?? 0}</Badge></Tabs.Tab>
          <Tabs.Tab value="approvals">{t('requests.approvalsTab')} {pr.approvals?.length ? <Badge size="xs" variant="light" ml={4}>{pr.approvals.length}</Badge> : null}</Tabs.Tab>
          <Tabs.Tab value="files">{t('common.files')}</Tabs.Tab>
          <Tabs.Tab value="comments">{t('common.comments')}</Tabs.Tab>
          <Tabs.Tab value="timeline">{t('common.timeline')}</Tabs.Tab>
        </Tabs.List>
        <Tabs.Panel value="items"><RequestItemsTab request={pr} onChanged={refresh} /></Tabs.Panel>
        <Tabs.Panel value="approvals"><ApprovalsHistory pr={pr} /></Tabs.Panel>
        <Tabs.Panel value="files"><AttachmentsPanel type="purchase-requests" id={pr.id} canAttach={!!pr.can?.attach} /></Tabs.Panel>
        <Tabs.Panel value="comments"><CommentsPanel type="purchase-requests" id={pr.id} canComment={!!pr.can?.comment} /></Tabs.Panel>
        <Tabs.Panel value="timeline"><TimelinePanel type="purchase-requests" id={pr.id} /></Tabs.Panel>
      </Tabs>
    </>
  );
}

function Info({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <Stack gap={2}>
      <Text size="xs" c="dimmed" tt="uppercase" fw={600}>{label}</Text>
      {typeof value === 'string' || value === undefined || value === null ? <Text size="sm">{value || '—'}</Text> : value}
    </Stack>
  );
}

function LimitAlert({ rows, currency, canOverride, editable }: { rows: LimitRow[]; currency: string; canOverride: boolean; editable: boolean }) {
  const { t } = useTranslation();
  return (
    <Alert color="orange" icon={<IconAlertTriangle />} title={t('requests.limitAlertTitle')} mb="md">
      <Stack gap={4}>
        {rows.map((r) => (
          <Text size="sm" key={r.annual_plan_item_id}>
            {r.line_no}. {r.name}: {t('requests.limitRow', {
              requested: formatQty(r.requested_quantity), remaining: formatQty(r.remaining_quantity),
              requestedAmount: formatMoney(r.requested_amount, currency, false), remainingAmount: formatMoney(r.remaining_amount, currency, false),
            })}
          </Text>
        ))}
        {editable && <Text size="sm" fw={500}>{canOverride ? t('requests.limitCanOverride') : t('requests.limitFix')}</Text>}
      </Stack>
    </Alert>
  );
}

function ReturnedAlert({ pr }: { pr: PurchaseRequest }) {
  const { t } = useTranslation();
  const last = [...(pr.approvals ?? [])].reverse().find((a) => a.decision === 'returned');
  if (!last) return null;
  return (
    <Alert color="orange" icon={<IconArrowBackUp />} title={t('requests.returnedBy', { stage: last.stage_label, name: last.user?.name ?? '' })} mb="md">
      <Text size="sm">{last.comment}</Text>
    </Alert>
  );
}

const DECISION_ICON = { approved: <IconCheck size={14} />, returned: <IconArrowBackUp size={14} />, rejected: <IconX size={14} /> };
const DECISION_COLOR = { approved: 'green', returned: 'orange', rejected: 'red' };

function ApprovalsHistory({ pr }: { pr: PurchaseRequest }) {
  const { t } = useTranslation();
  if (!pr.approvals?.length) return <EmptyState title={t('requests.noApprovals')} description={t('requests.noApprovalsHint')} />;
  return (
    <Paper p="md">
      <Timeline active={pr.approvals.length} bulletSize={24} lineWidth={2}>
        {pr.approvals.map((a) => (
          <Timeline.Item key={a.id} bullet={DECISION_ICON[a.decision]} color={DECISION_COLOR[a.decision]}
            title={<Group gap="xs"><Text fw={600} size="sm">{a.stage_label}</Text><Badge size="sm" variant="light" color={DECISION_COLOR[a.decision]}>{a.decision_label}</Badge></Group>}>
            <Text size="sm">{a.user?.name}{a.user?.position ? <Text span c="dimmed" size="sm"> · {a.user.position}</Text> : null}</Text>
            {a.comment && <Text size="sm" mt={4} style={{ whiteSpace: 'pre-wrap' }}>{a.comment}</Text>}
            <Text size="xs" c="dimmed" mt={4}>{formatDateTime(a.created_at)}</Text>
          </Timeline.Item>
        ))}
      </Timeline>
    </Paper>
  );
}
