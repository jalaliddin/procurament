import { useState } from 'react';
import { ActionIcon, Button, Group, Modal, NumberInput, Paper, Stack, Switch, Table, Text, TextInput, Tooltip } from '@mantine/core';
import { IconArrowDown, IconArrowUp, IconEdit, IconPlus, IconTrash } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { confirmAction } from '@/components/confirm';
import { EmptyState, ErrorState, PageLoader } from '@/components/states';
import { notifyError, notifySuccess } from '@/components/notify';
import type { StageTemplate } from '@/types/api';

const KEY = ['procurement-stage-templates'];

/** Xarid bosqichlari shablonlari: qo‘shish, tahrirlash, faollik, tartib (E4). */
export function StageTemplatesSettings() {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const [editing, setEditing] = useState<StageTemplate | 'new' | null>(null);
  const query = useQuery({ queryKey: KEY, queryFn: async () => (await api.get<{ data: StageTemplate[] }>('/procurement-stage-templates')).data.data });
  const refresh = () => void qc.invalidateQueries({ queryKey: KEY });

  const toggle = useMutation({
    mutationFn: (tpl: StageTemplate) => api.put(`/procurement-stage-templates/${tpl.id}`, { is_active: !tpl.is_active }),
    onSuccess: () => { notifySuccess(t('common.saved')); refresh(); },
    onError: (e) => notifyError(e),
  });
  const reorder = useMutation({
    mutationFn: (ids: number[]) => api.post('/procurement-stage-templates/reorder', { ids }),
    onSuccess: refresh,
    onError: (e) => { notifyError(e); refresh(); },
  });
  const remove = useMutation({ mutationFn: (tpl: StageTemplate) => api.delete(`/procurement-stage-templates/${tpl.id}`) });

  if (query.isLoading) return <PageLoader />;
  if (query.isError) return <ErrorState onRetry={() => void query.refetch()} />;
  const rows = query.data ?? [];
  const totalDays = rows.filter((r) => r.is_active).reduce((sum, r) => sum + r.default_duration_days, 0);

  const move = (index: number, delta: number) => {
    const ids = rows.map((r) => r.id);
    const [moved] = ids.splice(index, 1);
    ids.splice(index + delta, 0, moved);
    reorder.mutate(ids);
  };

  return (
    <Stack gap="xs">
      <Group justify="space-between" align="flex-end">
        <Stack gap={2}>
          <Text size="sm" c="dimmed">{t('stageTemplates.description')}</Text>
          <Text size="sm" fw={500}>{t('stageTemplates.totalDays', { days: totalDays })}</Text>
        </Stack>
        <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing('new')}>{t('stageTemplates.add')}</Button>
      </Group>
      {!rows.length ? <EmptyState title={t('stageTemplates.empty')} /> : (
        <Paper withBorder p={0}>
          <Table verticalSpacing="xs" highlightOnHover>
            <Table.Thead>
              <Table.Tr>
                <Table.Th w={50}>№</Table.Th>
                <Table.Th>{t('stageTemplates.name')}</Table.Th>
                <Table.Th w={110} ta="right">{t('stageTemplates.durationShort')}</Table.Th>
                <Table.Th w={90}>{t('stageTemplates.active')}</Table.Th>
                <Table.Th w={170} ta="right">{t('common.actions')}</Table.Th>
              </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
              {rows.map((tpl, i) => (
                <Table.Tr key={tpl.id} opacity={tpl.is_active ? 1 : 0.55}>
                  <Table.Td>{i + 1}</Table.Td>
                  <Table.Td><Text size="sm" fw={500}>{tpl.name}</Text></Table.Td>
                  <Table.Td ta="right">{tpl.default_duration_days}</Table.Td>
                  <Table.Td>
                    <Switch checked={tpl.is_active} onChange={() => toggle.mutate(tpl)} disabled={toggle.isPending} aria-label={t('stageTemplates.active')} />
                  </Table.Td>
                  <Table.Td>
                    <Group gap={4} justify="flex-end" wrap="nowrap">
                      <Tooltip label={t('stageTemplates.moveUp')}>
                        <ActionIcon variant="subtle" disabled={i === 0 || reorder.isPending} onClick={() => move(i, -1)} aria-label={t('stageTemplates.moveUp')}><IconArrowUp size={16} /></ActionIcon>
                      </Tooltip>
                      <Tooltip label={t('stageTemplates.moveDown')}>
                        <ActionIcon variant="subtle" disabled={i === rows.length - 1 || reorder.isPending} onClick={() => move(i, 1)} aria-label={t('stageTemplates.moveDown')}><IconArrowDown size={16} /></ActionIcon>
                      </Tooltip>
                      <Tooltip label={t('common.edit')}>
                        <ActionIcon variant="subtle" onClick={() => setEditing(tpl)} aria-label={t('common.edit')}><IconEdit size={16} /></ActionIcon>
                      </Tooltip>
                      <Tooltip label={t('common.delete')}>
                        <ActionIcon variant="subtle" color="red" aria-label={t('common.delete')} onClick={() => confirmAction({
                          danger: true,
                          message: t('stageTemplates.deleteConfirm', { name: tpl.name }),
                          onConfirm: async () => {
                            try { await remove.mutateAsync(tpl); notifySuccess(t('common.deleted')); refresh(); } catch (e) { notifyError(e); }
                          },
                        })}><IconTrash size={16} /></ActionIcon>
                      </Tooltip>
                    </Group>
                  </Table.Td>
                </Table.Tr>
              ))}
            </Table.Tbody>
          </Table>
        </Paper>
      )}
      {editing && <TemplateModal template={editing === 'new' ? null : editing} onClose={() => setEditing(null)} onDone={refresh} />}
    </Stack>
  );
}

function TemplateModal({ template, onClose, onDone }: { template: StageTemplate | null; onClose: () => void; onDone: () => void }) {
  const { t } = useTranslation();
  const [name, setName] = useState(template?.name ?? '');
  const [days, setDays] = useState<number>(template?.default_duration_days ?? 3);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: () => template
      ? api.put(`/procurement-stage-templates/${template.id}`, { name, default_duration_days: days })
      : api.post('/procurement-stage-templates', { name, default_duration_days: days }),
    onSuccess: () => { notifySuccess(t('common.saved')); onDone(); onClose(); },
    onError: (e) => {
      const err = toApiError(e);
      if (err.status === 422 && Object.keys(err.errors).length) setErrors(Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0]])));
      else notifyError(err);
    },
  });
  return (
    <Modal opened onClose={onClose} title={template ? t('stageTemplates.editTitle') : t('stageTemplates.createTitle')} centered>
      <Stack>
        <TextInput label={t('stageTemplates.name')} withAsterisk maxLength={255} value={name} onChange={(e) => setName(e.currentTarget.value)} error={errors.name} data-autofocus />
        <NumberInput label={t('stageTemplates.duration')} withAsterisk min={0} max={365} allowDecimal={false} value={days} onChange={(v) => setDays(Number(v) || 0)} error={errors.default_duration_days} />
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!name.trim()}>{t('common.save')}</Button>
        </Group>
      </Stack>
    </Modal>
  );
}
