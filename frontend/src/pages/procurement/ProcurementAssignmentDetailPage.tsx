import { useState } from 'react';
import { Alert, Badge, Button, Checkbox, Group, Menu, Modal, Paper, Progress, SimpleGrid, Stack, Tabs, Text, Textarea, Tooltip } from '@mantine/core';
import { IconCheck, IconDots, IconExternalLink, IconFileTypePdf, IconInfoCircle, IconRefresh, IconUserCheck, IconUserShare, IconBan, IconArrowBackUp } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api, openFile, toApiError } from '@/api/client';
import { PageHeader } from '@/components/PageHeader';
import { ErrorState, ForbiddenState, NotFoundState, PageLoader } from '@/components/states';
import { EdoLetterCard } from '@/components/documents/EdoLetterCard';
import { AttachmentsPanel } from '@/components/documents/AttachmentsPanel';
import { CommentsPanel } from '@/components/documents/CommentsPanel';
import { TimelinePanel } from '@/components/documents/TimelinePanel';
import { StatusBadge } from '@/components/StatusBadge';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import type { ProcurementAssignment } from '@/types/api';
import { AssignmentStatusBadge, DelayBadge, ResponsibleSelect } from './parts';
import { StagesTab } from './StagesTab';

export function ProcurementAssignmentDetailPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [params, setParams] = useSearchParams();
  const tab = params.get('tab') ?? 'stages';
  const [modal, setModal] = useState<'accept' | 'responsible' | 'complete' | 'return' | null>(null);

  const query = useQuery({
    queryKey: ['procurement-assignment', id],
    queryFn: async () => (await api.get<{ data: ProcurementAssignment }>(`/procurement-assignments/${id}`)).data.data,
  });
  const regenerate = useMutation({ mutationFn: () => api.post(`/procurement-assignments/${id}/letter/regenerate`) });

  if (query.isLoading) return <PageLoader />;
  if (query.isError) {
    const status = toApiError(query.error).status;
    if (status === 403) return <ForbiddenState />;
    if (status === 404) return <NotFoundState />;
    return <ErrorState onRetry={() => void query.refetch()} />;
  }
  const a = query.data!;
  const can = a.can;
  const stages = a.stages ?? [];
  const done = stages.filter((s) => s.is_done).length;
  const refresh = () => {
    ['procurement-assignments', 'nav-counts', 'purchase-requests'].forEach((k) => void qc.invalidateQueries({ queryKey: [k] }));
    void qc.invalidateQueries({ queryKey: ['procurement-assignment', id] });
    void qc.invalidateQueries({ queryKey: ['timeline', 'procurement-assignments', a.id] });
    if (a.request) void qc.invalidateQueries({ queryKey: ['purchase-request', String(a.request.id)] });
  };

  return (
    <>
      <PageHeader
        title={a.request?.title ?? a.number}
        badge={<AssignmentStatusBadge status={a.status} label={a.status_label} />}
        breadcrumbs={[{ label: t('procurement.title'), to: '/procurement' }, { label: a.number }]}
        actions={
          <Group gap="xs">
            {can?.accept && <Button leftSection={<IconUserCheck size={16} />} onClick={() => setModal('accept')}>{t('procurement.accept')}</Button>}
            {can?.return && <Button color="orange" variant="light" leftSection={<IconArrowBackUp size={16} />} onClick={() => setModal('return')}>{t('procurement.return')}</Button>}
            {can?.manage && (
              <Tooltip label={t('procurement.completeBlocked')} disabled={can.complete} multiline w={260}>
                <Button color="green" leftSection={<IconCheck size={16} />} disabled={!can.complete} onClick={() => setModal('complete')}>{t('procurement.complete')}</Button>
              </Tooltip>
            )}
            {a.letter && (
              <Button variant="light" color="grape" leftSection={<IconFileTypePdf size={16} />} onClick={() => void openFile(a.letter!.download_url).catch(notifyError)}>
                {t('procurement.letter')}
              </Button>
            )}
            {(can?.change_responsible || can?.regenerate_letter || can?.view_request) && (
              <Menu position="bottom-end" withinPortal>
                <Menu.Target>
                  <Button variant="default" px="xs" aria-label={t('common.actions')}><IconDots size={18} /></Button>
                </Menu.Target>
                <Menu.Dropdown>
                  {can?.view_request && a.request && (
                    <Menu.Item leftSection={<IconExternalLink size={16} />} onClick={() => navigate(`/purchase-requests/${a.request!.id}`)}>{t('procurement.openRequest')}</Menu.Item>
                  )}
                  {can?.change_responsible && <Menu.Item leftSection={<IconUserShare size={16} />} onClick={() => setModal('responsible')}>{t('procurement.changeResponsible')}</Menu.Item>}
                  {can?.regenerate_letter && (
                    <Menu.Item leftSection={<IconRefresh size={16} />} onClick={() => confirmAction({
                      message: t('procurement.regenerateConfirm'),
                      confirmLabel: t('procurement.regenerateLetter'),
                      onConfirm: async () => {
                        try { await regenerate.mutateAsync(); notifySuccess(t('procurement.letterRegenerated')); refresh(); } catch (e) { notifyError(e); }
                      },
                    })}>{t('procurement.regenerateLetter')}</Menu.Item>
                  )}
                </Menu.Dropdown>
              </Menu>
            )}
          </Group>
        }
      />

      {a.status === 'new' && <Alert color="grape" icon={<IconInfoCircle />} mb="md">{t('procurement.newAlert')}</Alert>}
      {a.status === 'cancelled' && <Alert color="gray" icon={<IconBan />} mb="md">{a.request?.status === 'cancelled' ? t('procurement.cancelledAlert') : t('procurement.returnedAlert')}</Alert>}

      {a.edo_letter && <EdoLetterCard letter={a.edo_letter} />}

      <Paper p="md" mb="md">
        <SimpleGrid cols={{ base: 2, sm: 3, lg: 5 }} spacing="md">
          <Info label={t('procurement.number')} value={<><Text size="sm" ff="monospace" fw={600}>{a.number}</Text><Text size="xs" c="dimmed">{t('procurement.letterDate')}: {formatDate(a.letter_date)}</Text></>} />
          <Info label={t('procurement.request')} value={a.request ? (
            <Stack gap={2}>
              {can?.view_request
                ? <Text size="sm" ff="monospace" c="primary" component="a" href={`/purchase-requests/${a.request.id}`} onClick={(e) => { e.preventDefault(); navigate(`/purchase-requests/${a.request!.id}`); }}>{a.request.number}</Text>
                : <Text size="sm" ff="monospace">{a.request.number}</Text>}
              <StatusBadge label={a.request.status_label} color={a.request.status_color} />
            </Stack>
          ) : '—'} />
          <Info label={t('procurement.department')} value={<><Text size="sm">{a.request?.department?.name}</Text><Text size="xs" c="dimmed">{a.request?.organization?.name} · {a.request?.requester?.name}</Text></>} />
          <Info label={t('procurement.amount')} value={<Text fw={700}>{formatMoney(a.total_amount, a.currency)}</Text>} />
          <Info label={t('procurement.dueDate')} value={<Group gap={6}><Text size="sm" fw={500}>{formatDate(a.due_date)}</Text><DelayBadge days={a.delay_days} /></Group>} />
          <Info label={t('procurement.ssc')} value={a.ssc_organization?.name} />
          <Info label={t('procurement.responsible')} value={a.responsible?.name ?? t('procurement.notAssigned')} />
          <Info label={t('procurement.acceptedAt')} value={a.accepted_at ? <><Text size="sm">{formatDateTime(a.accepted_at)}</Text><Text size="xs" c="dimmed">{a.acceptor?.name}</Text></> : '—'} />
          <Info label={t('procurement.completedAt')} value={a.completed_at ? formatDateTime(a.completed_at) : '—'} />
          <Info label={t('requests.neededBy')} value={formatDate(a.request?.needed_by)} />
        </SimpleGrid>
        {a.request?.justification && <Text size="sm" mt="md"><Text span c="dimmed" size="sm">{t('requests.justification')}: </Text>{a.request.justification}</Text>}
        {stages.length > 0 && (
          <Group mt="md" gap="sm" wrap="nowrap">
            <Text size="sm" c="dimmed" style={{ whiteSpace: 'nowrap' }}>{t('procurement.progress')}:</Text>
            <Progress value={(done / stages.length) * 100} size="lg" style={{ flex: 1 }} color={done === stages.length ? 'green' : 'blue'} />
            <Text size="sm" fw={600}>{t('procurement.progressValue', { done, total: stages.length })}</Text>
          </Group>
        )}
      </Paper>

      <Tabs value={tab} onChange={(v) => setParams(v === 'stages' ? {} : { tab: v ?? 'stages' }, { replace: true })} keepMounted={false}>
        <Tabs.List mb="md">
          <Tabs.Tab value="stages">{t('procurement.infoTab')} <Badge size="xs" variant="light" ml={4}>{stages.length}</Badge></Tabs.Tab>
          <Tabs.Tab value="files">{t('common.files')}</Tabs.Tab>
          <Tabs.Tab value="comments">{t('common.comments')}</Tabs.Tab>
          <Tabs.Tab value="timeline">{t('common.timeline')}</Tabs.Tab>
        </Tabs.List>
        <Tabs.Panel value="stages"><StagesTab assignment={a} onChanged={refresh} /></Tabs.Panel>
        <Tabs.Panel value="files"><AttachmentsPanel type="procurement-assignments" id={a.id} canAttach={!!can?.attach} /></Tabs.Panel>
        <Tabs.Panel value="comments"><CommentsPanel type="procurement-assignments" id={a.id} canComment={!!can?.comment} /></Tabs.Panel>
        <Tabs.Panel value="timeline"><TimelinePanel type="procurement-assignments" id={a.id} /></Tabs.Panel>
      </Tabs>

      {modal === 'accept' && <ResponsibleModal assignment={a} mode="accept" onClose={() => setModal(null)} onDone={refresh} />}
      {modal === 'responsible' && <ResponsibleModal assignment={a} mode="responsible" onClose={() => setModal(null)} onDone={refresh} />}
      {modal === 'return' && <ReturnModal assignment={a} onClose={() => setModal(null)} onDone={refresh} />}
      {modal === 'complete' && <CompleteModal assignment={a} onClose={() => setModal(null)} onDone={refresh} />}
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

function ResponsibleModal({ assignment, mode, onClose, onDone }: { assignment: ProcurementAssignment; mode: 'accept' | 'responsible'; onClose: () => void; onDone: () => void }) {
  const { t } = useTranslation();
  const [responsible, setResponsible] = useState<number | null>(mode === 'responsible' ? assignment.responsible?.id ?? null : null);
  const [comment, setComment] = useState('');
  const hasLetter = mode === 'accept' && !!assignment.edo_letter;
  const [verified, setVerified] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: () => mode === 'accept'
      ? api.post<unknown>(`/procurement-assignments/${assignment.id}/accept`, { responsible_id: responsible, comment: comment || null, ...(hasLetter ? { letter_verified: true } : {}) })
      : api.put<unknown>(`/procurement-assignments/${assignment.id}/responsible`, { responsible_id: responsible, comment: comment || null }),
    onSuccess: () => {
      notifySuccess(mode === 'accept' ? t('procurement.accepted') : t('procurement.responsibleChanged'));
      onDone();
      onClose();
    },
    onError: (e) => {
      const err = toApiError(e);
      if (err.status === 422 && Object.keys(err.errors).length) {
        setErrors(Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0]])));
      } else {
        notifyError(err);
        if (err.status === 409) { onDone(); onClose(); }
      }
    },
  });

  return (
    <Modal opened onClose={onClose} title={mode === 'accept' ? t('procurement.acceptTitle') : t('procurement.changeResponsible')} centered>
      <Stack>
        <Text size="sm" c="dimmed">{mode === 'accept' ? t('procurement.acceptHint') : t('procurement.changeResponsibleHint')}</Text>
        <ResponsibleSelect organizationId={assignment.ssc_organization?.id} value={responsible} onChange={setResponsible} error={errors.responsible_id} required />
        <Textarea label={t('common.comment')} autosize minRows={2} maxLength={2000} value={comment} onChange={(e) => setComment(e.currentTarget.value)} error={errors.comment} />
        {hasLetter && (
          <Checkbox label={t('procurement.letterVerified')} checked={verified} onChange={(e) => setVerified(e.currentTarget.checked)} error={errors.letter_verified} />
        )}
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!responsible || (hasLetter && !verified)}>
            {mode === 'accept' ? t('procurement.accept') : t('common.save')}
          </Button>
        </Group>
      </Stack>
    </Modal>
  );
}

function CompleteModal({ assignment, onClose, onDone }: { assignment: ProcurementAssignment; onClose: () => void; onDone: () => void }) {
  const { t } = useTranslation();
  const [comment, setComment] = useState('');
  const save = useMutation({
    mutationFn: () => api.post(`/procurement-assignments/${assignment.id}/complete`, { comment: comment || null }),
    onSuccess: () => { notifySuccess(t('procurement.completed')); onDone(); onClose(); },
    onError: (e) => { notifyError(e); onDone(); },
  });
  return (
    <Modal opened onClose={onClose} title={t('procurement.completeTitle')} centered>
      <Stack>
        <Text size="sm" c="dimmed">{t('procurement.completeHint')}</Text>
        <Textarea label={t('common.comment')} autosize minRows={2} maxLength={2000} value={comment} onChange={(e) => setComment(e.currentTarget.value)} />
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          <Button color="green" onClick={() => save.mutate()} loading={save.isPending}>{t('procurement.complete')}</Button>
        </Group>
      </Stack>
    </Modal>
  );
}

function ReturnModal({ assignment, onClose, onDone }: { assignment: ProcurementAssignment; onClose: () => void; onDone: () => void }) {
  const { t } = useTranslation();
  const [comment, setComment] = useState('');
  const [error, setError] = useState<string>();
  const save = useMutation({
    mutationFn: () => api.post(`/procurement-assignments/${assignment.id}/return`, { comment: comment.trim() }),
    onSuccess: () => { notifySuccess(t('procurement.returned')); onDone(); onClose(); },
    onError: (e) => {
      const err = toApiError(e);
      if (err.status === 422 && err.errors.comment) {
        setError(err.errors.comment[0]);
      } else {
        notifyError(err);
        if (err.status === 409) { onDone(); onClose(); }
      }
    },
  });
  return (
    <Modal opened onClose={onClose} title={t('procurement.returnTitle')} centered>
      <Stack>
        <Text size="sm" c="dimmed">{t('procurement.returnHint')}</Text>
        <Textarea label={t('common.comment')} withAsterisk autosize minRows={3} maxLength={2000} value={comment} onChange={(e) => setComment(e.currentTarget.value)} error={error} />
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          <Button color="orange" onClick={() => save.mutate()} loading={save.isPending} disabled={!comment.trim()}>{t('procurement.return')}</Button>
        </Group>
      </Stack>
    </Modal>
  );
}
