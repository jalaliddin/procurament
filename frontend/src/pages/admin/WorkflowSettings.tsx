import { useState } from 'react';
import { ActionIcon, Badge, ColorSwatch, Group, Paper, SegmentedControl, Select, Stack, Switch, Table, Text, TextInput, Title, Tooltip } from '@mantine/core';
import { IconCheck, IconLock } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import { useLookups } from '@/api/lookups';
import { StatusBadge } from '@/components/StatusBadge';
import { ErrorState, PageLoader } from '@/components/states';
import { notifyError, notifySuccess } from '@/components/notify';
import type { RequestStatusSetting, WorkflowTransitionSetting } from '@/types/api';

const COLORS = ['gray', 'red', 'pink', 'grape', 'violet', 'indigo', 'blue', 'cyan', 'teal', 'green', 'lime', 'yellow', 'orange', 'dark'];

/** So‘rov statuslari (nom, rang) va workflow o‘tishlari (nom, faollik, majburiy izoh) — D9. */
export function WorkflowSettings() {
  const { t } = useTranslation();
  return (
    <Stack gap="lg">
      <StatusesCard />
      <Stack gap="xs">
        <Title order={5}>{t('workflowSettings.transitionsTitle')}</Title>
        <Text size="sm" c="dimmed">{t('workflowSettings.transitionsHint')}</Text>
        <TransitionsCard />
      </Stack>
    </Stack>
  );
}

function StatusesCard() {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const query = useQuery({ queryKey: ['request-statuses'], queryFn: async () => (await api.get<{ data: RequestStatusSetting[] }>('/request-statuses')).data.data });
  const save = useMutation({
    mutationFn: (s: RequestStatusSetting) => api.put(`/request-statuses/${s.code}`, { name: s.name, color: s.color }),
    onSuccess: () => { notifySuccess(t('common.saved')); void qc.invalidateQueries({ queryKey: ['request-statuses'] }); void qc.invalidateQueries({ queryKey: ['lookups'] }); },
    onError: (e) => notifyError(e),
  });

  if (query.isLoading) return <PageLoader />;
  if (query.isError) return <ErrorState onRetry={() => void query.refetch()} />;

  return (
    <Stack gap="xs">
      <Title order={5}>{t('workflowSettings.statusesTitle')}</Title>
      <Paper withBorder p={0}>
        <Table verticalSpacing="xs">
          <Table.Thead>
            <Table.Tr>
              <Table.Th w={190}>{t('common.code')}</Table.Th>
              <Table.Th>{t('common.name')}</Table.Th>
              <Table.Th w={180}>{t('workflowSettings.color')}</Table.Th>
              <Table.Th w={200}>{t('workflowSettings.preview')}</Table.Th>
              <Table.Th w={50} />
            </Table.Tr>
          </Table.Thead>
          <Table.Tbody>
            {query.data!.map((s) => <StatusRow key={s.code} status={s} saving={save.isPending} onSave={(v) => save.mutate(v)} />)}
          </Table.Tbody>
        </Table>
      </Paper>
    </Stack>
  );
}

function StatusRow({ status, saving, onSave }: { status: RequestStatusSetting; saving: boolean; onSave: (s: RequestStatusSetting) => void }) {
  const { t } = useTranslation();
  const [name, setName] = useState(status.name);
  const [color, setColor] = useState(status.color);
  const dirty = name !== status.name || color !== status.color;
  return (
    <Table.Tr>
      <Table.Td><Group gap={6}><Text size="sm" ff="monospace">{status.code}</Text>{status.is_final && <Badge size="xs" variant="outline">{t('workflowSettings.final')}</Badge>}</Group></Table.Td>
      <Table.Td><TextInput size="xs" value={name} onChange={(e) => setName(e.currentTarget.value)} maxLength={100} /></Table.Td>
      <Table.Td>
        <Select size="xs" value={color} onChange={(v) => v && setColor(v)} allowDeselect={false}
          data={COLORS.map((c) => ({ value: c, label: c }))}
          leftSection={<ColorSwatch size={12} color={`var(--mantine-color-${color}-6)`} />}
          renderOption={({ option }) => <Group gap={6}><ColorSwatch size={12} color={`var(--mantine-color-${option.value}-6)`} />{option.label}</Group>} />
      </Table.Td>
      <Table.Td><StatusBadge label={name || status.code} color={color} /></Table.Td>
      <Table.Td>
        <Tooltip label={t('common.save')}>
          <ActionIcon variant="light" disabled={!dirty || !name.trim()} loading={saving && dirty} onClick={() => onSave({ ...status, name: name.trim(), color })} aria-label={t('common.save')}>
            <IconCheck size={16} />
          </ActionIcon>
        </Tooltip>
      </Table.Td>
    </Table.Tr>
  );
}

function TransitionsCard() {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const { data: lookups } = useLookups();
  const [entity, setEntity] = useState('purchase_request');
  const query = useQuery({
    queryKey: ['workflow-transitions', entity],
    queryFn: async () => (await api.get<{ data: WorkflowTransitionSetting[] }>('/workflow-transitions', { params: { entity } })).data.data,
  });
  const save = useMutation({
    mutationFn: ({ id, ...data }: Partial<WorkflowTransitionSetting> & { id: number }) => api.put(`/workflow-transitions/${id}`, data),
    onSuccess: () => { notifySuccess(t('common.saved')); void qc.invalidateQueries({ queryKey: ['workflow-transitions'] }); },
    onError: (e) => notifyError(e),
  });

  const statusName = (code: string) => entity === 'purchase_request'
    ? lookups?.request_statuses.find((s) => s.value === code)?.name ?? code
    : lookups?.annual_plan_statuses.find((s) => s.value === code)?.label ?? code;

  return (
    <Stack gap="xs">
      <SegmentedControl w="fit-content" value={entity} onChange={setEntity}
        data={[{ value: 'purchase_request', label: t('workflowSettings.entities.purchase_request') }, { value: 'annual_plan', label: t('workflowSettings.entities.annual_plan') }]} />
      {query.isLoading ? <PageLoader /> : query.isError ? <ErrorState onRetry={() => void query.refetch()} /> : (
        <Paper withBorder p={0}>
          <Table.ScrollContainer minWidth={900}>
            <Table verticalSpacing="xs">
              <Table.Thead>
                <Table.Tr>
                  <Table.Th>{t('workflowSettings.from')}</Table.Th>
                  <Table.Th>{t('workflowSettings.to')}</Table.Th>
                  <Table.Th>{t('workflowSettings.label')}</Table.Th>
                  <Table.Th>{t('workflowSettings.permission')}</Table.Th>
                  <Table.Th w={110}>{t('workflowSettings.requiresComment')}</Table.Th>
                  <Table.Th w={90}>{t('common.active')}</Table.Th>
                </Table.Tr>
              </Table.Thead>
              <Table.Tbody>
                {query.data!.map((tr) => (
                  <Table.Tr key={tr.id} style={{ opacity: tr.is_active ? 1 : 0.55 }}>
                    <Table.Td><Text size="sm">{statusName(tr.from_status)}</Text></Table.Td>
                    <Table.Td><Text size="sm">{statusName(tr.to_status)}</Text></Table.Td>
                    <Table.Td><LabelInput transition={tr} onSave={(label) => save.mutate({ id: tr.id, label })} /></Table.Td>
                    <Table.Td><Text size="xs" ff="monospace" c="dimmed">{tr.permission ?? t('workflowSettings.system')}</Text></Table.Td>
                    <Table.Td><Switch size="sm" checked={tr.requires_comment} onChange={(e) => save.mutate({ id: tr.id, requires_comment: e.currentTarget.checked })} aria-label={t('workflowSettings.requiresComment')} /></Table.Td>
                    <Table.Td>
                      {tr.can_deactivate ? (
                        <Switch size="sm" checked={tr.is_active} onChange={(e) => save.mutate({ id: tr.id, is_active: e.currentTarget.checked })} aria-label={t('common.active')} />
                      ) : (
                        <Tooltip label={t('workflowSettings.locked')}><IconLock size={16} color="var(--mantine-color-gray-6)" /></Tooltip>
                      )}
                    </Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Table.ScrollContainer>
        </Paper>
      )}
    </Stack>
  );
}

function LabelInput({ transition, onSave }: { transition: WorkflowTransitionSetting; onSave: (label: string) => void }) {
  const [value, setValue] = useState(transition.label);
  const commit = () => { if (value.trim() && value.trim() !== transition.label) onSave(value.trim()); };
  return <TextInput size="xs" value={value} onChange={(e) => setValue(e.currentTarget.value)} onBlur={commit} onKeyDown={(e) => e.key === 'Enter' && commit()} maxLength={255} />;
}
