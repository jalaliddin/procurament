import { useState } from 'react';
import { ActionIcon, Button, Group, Modal, Select, SimpleGrid, Stack, Switch, Text, TextInput, Tooltip } from '@mantine/core';
import { IconEdit, IconPlus, IconTrash } from '@tabler/icons-react';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { ActiveBadge, StatusBadge } from '@/components/StatusBadge';
import { useCrud, useList } from '@/api/crud';
import { useLookups } from '@/api/lookups';
import { useAuth } from '@/auth/AuthProvider';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { applyServerErrors } from '@/lib/forms';
import type { Organization } from '@/types/api';

const TYPE_COLORS: Record<string, string> = { head: 'brand', subsidiary: 'teal', ssc: 'grape' };

export function OrganizationsPage() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const table = useTableState({ column: 'name', direction: 'asc' });
  const query = useList<Organization>('organizations', '/organizations', table.params);
  const { data: lookups } = useLookups();
  const crud = useCrud<Organization>('/organizations', ['organizations', 'lookups']);
  const [editing, setEditing] = useState<Organization | null | undefined>(undefined);

  const onDelete = (org: Organization) =>
    confirmAction({
      onConfirm: async () => {
        try {
          await crud.remove.mutateAsync(org.id);
          notifySuccess(t('common.deleted'));
        } catch (e) {
          notifyError(e);
        }
      },
    });

  return (
    <>
      <PageHeader
        title={t('org.title')}
        description={t('org.description')}
        breadcrumbs={[{ label: t('nav.administration') }, { label: t('org.title') }]}
        actions={can('organizations.manage') && (
          <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing(null)}>
            {t('org.add')}
          </Button>
        )}
      />
      <ServerTable<Organization>
        table={table}
        query={query}
        columnsKey="organizations-table"
        toolbar={
          <>
            <Select
              placeholder={t('common.type')}
              data={lookups?.organization_types ?? []}
              value={(table.filters.type as string) ?? null}
              onChange={(v) => table.setFilter('type', v)}
              clearable
              allowDeselect
              w={200}
            />
            <Select
              placeholder={t('common.status')}
              data={[{ value: '1', label: t('common.active') }, { value: '0', label: t('common.inactive') }]}
              value={(table.filters.is_active as string) ?? null}
              onChange={(v) => table.setFilter('is_active', v)}
              clearable
              allowDeselect
              w={140}
            />
          </>
        }
        columns={[
          { accessor: 'name', title: t('common.name'), sortable: true, render: (o) => (
            <Stack gap={0}>
              <Text size="sm" fw={500}>{o.name}</Text>
              {o.short_name && <Text size="xs" c="dimmed">{o.short_name}</Text>}
            </Stack>
          ) },
          { accessor: 'code', title: t('common.code'), sortable: true, toggleable: true },
          { accessor: 'type', title: t('common.type'), sortable: true, toggleable: true, render: (o) => <StatusBadge label={o.type_label} color={TYPE_COLORS[o.type]} /> },
          { accessor: 'parent', title: t('org.parent'), toggleable: true, render: (o) => o.parent?.name ?? '—' },
          { accessor: 'departments_count', title: t('org.departmentsCount'), textAlign: 'right', toggleable: true },
          { accessor: 'users_count', title: t('org.usersCount'), textAlign: 'right', toggleable: true },
          { accessor: 'is_active', title: t('common.status'), toggleable: true, render: (o) => <ActiveBadge active={o.is_active} /> },
          {
            accessor: 'actions', title: '', textAlign: 'right', width: 100,
            render: (o) => can('organizations.manage') && (
              <Group gap={4} justify="flex-end" wrap="nowrap">
                <Tooltip label={t('common.edit')}>
                  <ActionIcon variant="subtle" onClick={() => setEditing(o)} aria-label={t('common.edit')}><IconEdit size={16} /></ActionIcon>
                </Tooltip>
                <Tooltip label={t('common.delete')}>
                  <ActionIcon variant="subtle" color="red" onClick={() => onDelete(o)} aria-label={t('common.delete')}><IconTrash size={16} /></ActionIcon>
                </Tooltip>
              </Group>
            ),
          },
        ]}
        emptyAction={can('organizations.manage') && <Button variant="light" onClick={() => setEditing(null)}>{t('org.add')}</Button>}
      />
      {editing !== undefined && <OrganizationForm organization={editing} onClose={() => setEditing(undefined)} crud={crud} />}
    </>
  );
}

function OrganizationForm({ organization, onClose, crud }: { organization: Organization | null; onClose: () => void; crud: ReturnType<typeof useCrud<Organization>> }) {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const schema = z.object({
    parent_id: z.string().nullable(),
    name: z.string().trim().min(1, t('common.required')).max(255),
    short_name: z.string().max(100).optional(),
    code: z.string().trim().min(1, t('common.required')).max(50).regex(/^[A-Za-z0-9_\-.]+$/, 'A–Z, 0–9, _ - .'),
    type: z.enum(['head', 'subsidiary', 'ssc']),
    tin: z.string().max(20).optional(),
    address: z.string().max(255).optional(),
    phone: z.string().max(50).optional(),
    is_active: z.boolean(),
  });
  type Values = z.infer<typeof schema>;
  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      parent_id: organization?.parent_id ? String(organization.parent_id) : null,
      name: organization?.name ?? '',
      short_name: organization?.short_name ?? '',
      code: organization?.code ?? '',
      type: organization?.type ?? 'subsidiary',
      tin: organization?.tin ?? '',
      address: organization?.address ?? '',
      phone: organization?.phone ?? '',
      is_active: organization?.is_active ?? true,
    },
  });

  const submit = form.handleSubmit(async (values) => {
    const payload = { ...values, parent_id: values.parent_id ? Number(values.parent_id) : null };
    try {
      if (organization) await crud.update.mutateAsync({ id: organization.id, payload: payload as any });
      else await crud.create.mutateAsync(payload as any);
      notifySuccess(t('common.saved'));
      onClose();
    } catch (e) {
      applyServerErrors(e, form.setError);
    }
  });

  const parentOptions = (lookups?.organizations ?? []).filter((o) => o.id !== organization?.id).map((o) => ({ value: String(o.id), label: o.name }));

  return (
    <Modal opened onClose={onClose} title={organization ? t('org.editTitle') : t('org.createTitle')} size="lg">
      <form onSubmit={submit} noValidate>
        <Stack>
          <Controller control={form.control} name="parent_id" render={({ field, fieldState }) => (
            <Select label={t('org.parent')} placeholder={t('org.noParent')} data={parentOptions} searchable clearable allowDeselect value={field.value} onChange={field.onChange} error={fieldState.error?.message} />
          )} />
          <TextInput label={t('common.name')} withAsterisk {...form.register('name')} error={form.formState.errors.name?.message} />
          <SimpleGrid cols={{ base: 1, sm: 2 }}>
            <TextInput label={t('org.shortName')} {...form.register('short_name')} />
            <TextInput label={t('common.code')} withAsterisk {...form.register('code')} error={form.formState.errors.code?.message} />
            <Controller control={form.control} name="type" render={({ field }) => (
              <Select label={t('common.type')} withAsterisk data={lookups?.organization_types ?? []} value={field.value} onChange={(v) => field.onChange(v)} />
            )} />
            <TextInput label={t('org.tin')} {...form.register('tin')} error={form.formState.errors.tin?.message} />
            <TextInput label={t('org.phone')} {...form.register('phone')} />
            <TextInput label={t('org.address')} {...form.register('address')} />
          </SimpleGrid>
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
