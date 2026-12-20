import { useState } from 'react';
import { Alert, Badge, Button, Checkbox, Group, Modal, Paper, ScrollArea, SimpleGrid, Stack, Table, Text, TextInput, Title } from '@mantine/core';
import { IconPlus } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { PageHeader } from '@/components/PageHeader';
import { ErrorState, PageLoader } from '@/components/states';
import { api } from '@/api/client';
import { useAuth } from '@/auth/AuthProvider';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import type { PermissionGroup, RoleItem } from '@/types/api';
import { RowActions } from '@/components/RowActions';

export function RolesPage() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const qc = useQueryClient();
  const roles = useQuery({ queryKey: ['roles'], queryFn: async () => (await api.get<{ data: RoleItem[] }>('/roles')).data.data });
  const groups = useQuery({ queryKey: ['permissions'], queryFn: async () => (await api.get<{ data: PermissionGroup[] }>('/permissions')).data.data });
  const [editing, setEditing] = useState<RoleItem | null | undefined>(undefined);
  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/roles/${id}`), onSuccess: () => qc.invalidateQueries({ queryKey: ['roles'] }) });
  const manage = can('roles.manage');

  if (roles.isLoading || groups.isLoading) return <PageLoader />;
  if (roles.isError || groups.isError) return <ErrorState onRetry={() => { void roles.refetch(); void groups.refetch(); }} />;

  return (
    <>
      <PageHeader title={t('roles.title')} description={t('roles.description')}
        breadcrumbs={[{ label: t('nav.administration') }, { label: t('roles.title') }]}
        actions={manage && <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing(null)}>{t('roles.add')}</Button>} />
      <Paper p={0}>
        <ScrollArea>
          <Table verticalSpacing="sm" highlightOnHover miw={700}>
            <Table.Thead>
              <Table.Tr>
                <Table.Th>{t('roles.label')}</Table.Th>
                <Table.Th>{t('common.code')}</Table.Th>
                <Table.Th>{t('roles.permissions')}</Table.Th>
                <Table.Th ta="right">{t('roles.usersCount')}</Table.Th>
                <Table.Th />
              </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
              {roles.data!.map((r) => (
                <Table.Tr key={r.id} style={{ cursor: manage ? 'pointer' : undefined }} onClick={() => manage && setEditing(r)}>
                  <Table.Td>
                    <Group gap={6}><Text size="sm" fw={500}>{r.label}</Text>{r.is_system && <Badge size="xs" color="gray">{t('roles.system')}</Badge>}</Group>
                    {r.description && <Text size="xs" c="dimmed">{r.description}</Text>}
                  </Table.Td>
                  <Table.Td><Text size="sm" ff="monospace">{r.name}</Text></Table.Td>
                  <Table.Td>{r.permissions.length}</Table.Td>
                  <Table.Td ta="right">{r.users_count}</Table.Td>
                  <Table.Td>
                    {manage && (
                      <RowActions onEdit={() => setEditing(r)} onDelete={!r.is_system ? () => confirmAction({ onConfirm: async () => {
                        try { await remove.mutateAsync(r.id); notifySuccess(t('common.deleted')); } catch (e) { notifyError(e); }
                      } }) : undefined} />
                    )}
                  </Table.Td>
                </Table.Tr>
              ))}
            </Table.Tbody>
          </Table>
        </ScrollArea>
      </Paper>
      {editing !== undefined && <RoleForm role={editing} groups={groups.data!} onClose={() => setEditing(undefined)} />}
    </>
  );
}

function RoleForm({ role, groups, onClose }: { role: RoleItem | null; groups: PermissionGroup[]; onClose: () => void }) {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const [name, setName] = useState(role?.name ?? '');
  const [label, setLabel] = useState(role?.label ?? '');
  const [description, setDescription] = useState(role?.description ?? '');
  const [selected, setSelected] = useState<Set<string>>(new Set(role?.permissions ?? []));
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const locked = role?.name === 'super_admin';

  const save = useMutation({
    mutationFn: async () => {
      const payload = { name, label, description, permissions: [...selected] };
      return role ? api.put(`/roles/${role.id}`, payload) : api.post('/roles', payload);
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['roles'] });
      notifySuccess(t('common.saved'));
      onClose();
    },
    onError: (e: any) => {
      setErrors(e.errors ?? {});
      if (!Object.keys(e.errors ?? {}).length) notifyError(e);
    },
  });

  const toggle = (perm: string, checked: boolean) => {
    const next = new Set(selected);
    if (checked) next.add(perm);
    else next.delete(perm);
    setSelected(next);
  };

  return (
    <Modal opened onClose={onClose} title={role ? t('roles.editTitle') : t('roles.createTitle')} size="xl">
      <Stack>
        {locked && <Alert color="blue">{t('roles.superAdminLocked')}</Alert>}
        <SimpleGrid cols={{ base: 1, sm: 2 }}>
          {!role && <TextInput label={t('roles.systemName')} withAsterisk value={name} onChange={(e) => setName(e.currentTarget.value)} error={errors.name?.[0]} />}
          <TextInput label={t('roles.label')} withAsterisk value={label} onChange={(e) => setLabel(e.currentTarget.value)} error={errors.label?.[0]} disabled={locked} />
          <TextInput label={t('catalog.itemDescription')} value={description} onChange={(e) => setDescription(e.currentTarget.value)} disabled={locked} />
        </SimpleGrid>
        {errors.permissions && <Alert color="red">{errors.permissions[0]}</Alert>}
        <SimpleGrid cols={{ base: 1, sm: 2 }} spacing="md">
          {groups.map((g) => {
            const all = g.permissions.every((p) => selected.has(p.name));
            return (
              <Paper key={g.group} p="sm">
                <Group justify="space-between" mb={6}>
                  <Title order={6}>{g.label}</Title>
                  <Checkbox size="xs" label={t('common.all')} checked={all} disabled={locked}
                    onChange={(e) => { const next = new Set(selected); g.permissions.forEach((p) => (e.currentTarget.checked ? next.add(p.name) : next.delete(p.name))); setSelected(next); }} />
                </Group>
                <Stack gap={6}>
                  {g.permissions.map((p) => (
                    <Checkbox key={p.name} size="sm" label={p.label} description={p.name} checked={selected.has(p.name)} disabled={locked} onChange={(e) => toggle(p.name, e.currentTarget.checked)} />
                  ))}
                </Stack>
              </Paper>
            );
          })}
        </SimpleGrid>
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          {!locked && <Button onClick={() => save.mutate()} loading={save.isPending}>{t('common.save')}</Button>}
        </Group>
      </Stack>
    </Modal>
  );
}
