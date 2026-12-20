import { useState } from 'react';
import { ActionIcon, Button, Group, Modal, Select, Stack, Switch, TextInput, Tooltip } from '@mantine/core';
import { IconEdit, IconPlus, IconTrash } from '@tabler/icons-react';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { ActiveBadge } from '@/components/StatusBadge';
import { useCrud, useList } from '@/api/crud';
import { toOptions, useLookups } from '@/api/lookups';
import { useAuth } from '@/auth/AuthProvider';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { applyServerErrors } from '@/lib/forms';
import type { Department } from '@/types/api';

export function DepartmentsPage() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const table = useTableState({ column: 'name', direction: 'asc' });
  const query = useList<Department>('departments', '/departments', table.params);
  const { data: lookups } = useLookups();
  const crud = useCrud<Department>('/departments', ['departments', 'lookups']);
  const [editing, setEditing] = useState<Department | null | undefined>(undefined);

  const onDelete = (d: Department) =>
    confirmAction({
      onConfirm: async () => {
        try {
          await crud.remove.mutateAsync(d.id);
          notifySuccess(t('common.deleted'));
        } catch (e) {
          notifyError(e);
        }
      },
    });

  return (
    <>
      <PageHeader
        title={t('dept.title')}
        description={t('dept.description')}
        breadcrumbs={[{ label: t('nav.administration') }, { label: t('dept.title') }]}
        actions={can('departments.manage') && <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing(null)}>{t('dept.add')}</Button>}
      />
      <ServerTable<Department>
        table={table}
        query={query}
        toolbar={
          <Select
            placeholder={t('common.organization')}
            data={toOptions(lookups?.organizations)}
            value={(table.filters.organization_id as string) ?? null}
            onChange={(v) => table.setFilter('organization_id', v)}
            searchable
            clearable
            allowDeselect
            w={280}
          />
        }
        columns={[
          { accessor: 'name', title: t('common.name'), sortable: true },
          { accessor: 'code', title: t('common.code'), sortable: true },
          { accessor: 'organization', title: t('common.organization'), render: (d) => d.organization?.name },
          { accessor: 'users_count', title: t('org.usersCount'), textAlign: 'right' },
          { accessor: 'is_active', title: t('common.status'), render: (d) => <ActiveBadge active={d.is_active} /> },
          {
            accessor: 'actions', title: '', textAlign: 'right', width: 100,
            render: (d) => can('departments.manage') && (
              <Group gap={4} justify="flex-end" wrap="nowrap">
                <Tooltip label={t('common.edit')}><ActionIcon variant="subtle" onClick={() => setEditing(d)} aria-label={t('common.edit')}><IconEdit size={16} /></ActionIcon></Tooltip>
                <Tooltip label={t('common.delete')}><ActionIcon variant="subtle" color="red" onClick={() => onDelete(d)} aria-label={t('common.delete')}><IconTrash size={16} /></ActionIcon></Tooltip>
              </Group>
            ),
          },
        ]}
        emptyAction={can('departments.manage') && <Button variant="light" onClick={() => setEditing(null)}>{t('dept.add')}</Button>}
      />
      {editing !== undefined && <DepartmentForm department={editing} onClose={() => setEditing(undefined)} crud={crud} />}
    </>
  );
}

function DepartmentForm({ department, onClose, crud }: { department: Department | null; onClose: () => void; crud: ReturnType<typeof useCrud<Department>> }) {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const schema = z.object({
    organization_id: z.string({ error: t('common.required') }).min(1, t('common.required')),
    name: z.string().trim().min(1, t('common.required')).max(255),
    code: z.string().trim().min(1, t('common.required')).max(50).regex(/^[A-Za-z0-9_\-.]+$/, 'A–Z, 0–9, _ - .'),
    is_active: z.boolean(),
  });
  type Values = z.infer<typeof schema>;
  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      organization_id: department ? String(department.organization_id) : '',
      name: department?.name ?? '',
      code: department?.code ?? '',
      is_active: department?.is_active ?? true,
    },
  });

  const submit = form.handleSubmit(async (values) => {
    const payload = { ...values, organization_id: Number(values.organization_id) };
    try {
      if (department) await crud.update.mutateAsync({ id: department.id, payload: payload as any });
      else await crud.create.mutateAsync(payload as any);
      notifySuccess(t('common.saved'));
      onClose();
    } catch (e) {
      applyServerErrors(e, form.setError);
    }
  });

  return (
    <Modal opened onClose={onClose} title={department ? t('dept.editTitle') : t('dept.createTitle')}>
      <form onSubmit={submit} noValidate>
        <Stack>
          <Controller control={form.control} name="organization_id" render={({ field, fieldState }) => (
            <Select label={t('common.organization')} withAsterisk data={toOptions(lookups?.organizations)} searchable value={field.value || null} onChange={(v) => field.onChange(v ?? '')} error={fieldState.error?.message} />
          )} />
          <TextInput label={t('common.name')} withAsterisk {...form.register('name')} error={form.formState.errors.name?.message} />
          <TextInput label={t('common.code')} withAsterisk {...form.register('code')} error={form.formState.errors.code?.message} />
          <Controller control={form.control} name="is_active" render={({ field }) => (
            <Switch label={t('common.active')} checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
          )} />
          <Group justify="flex-end">
            <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
            <Button type="submit" loading={form.formState.isSubmitting}>{t('common.save')}</Button>
          </Group>
        </Stack>
      </form>
    </Modal>
  );
}
