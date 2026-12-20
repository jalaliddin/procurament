import { useState } from 'react';
import { ActionIcon, Badge, Button, Checkbox, Drawer, Group, MultiSelect, PasswordInput, Select, SimpleGrid, Stack, Switch, Text, TextInput } from '@mantine/core';
import { IconPlus, IconX } from '@tabler/icons-react';
import { useQuery } from '@tanstack/react-query';
import { Controller, useFieldArray, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { ActiveBadge } from '@/components/StatusBadge';
import { useCrud, useList } from '@/api/crud';
import { toOptions, useLookups } from '@/api/lookups';
import { api } from '@/api/client';
import { useAuth } from '@/auth/AuthProvider';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { applyServerErrors } from '@/lib/forms';
import { formatDateTime } from '@/lib/format';
import type { RoleItem, User } from '@/types/api';
import { RowActions } from '@/components/RowActions';

function useRoles() {
  return useQuery({ queryKey: ['roles'], queryFn: async () => (await api.get<{ data: RoleItem[] }>('/roles')).data.data, staleTime: 60_000 });
}

export function UsersPage() {
  const { t } = useTranslation();
  const { can, user: me } = useAuth();
  const { data: lookups } = useLookups();
  const roles = useRoles();
  const table = useTableState({ column: 'name', direction: 'asc' });
  const query = useList<User>('users', '/users', table.params);
  const crud = useCrud<User>('/users', ['users']);
  const [editing, setEditing] = useState<User | null | undefined>(undefined);
  const manage = can('users.manage');

  return (
    <>
      <PageHeader title={t('users.title')} description={t('users.description')}
        breadcrumbs={[{ label: t('nav.administration') }, { label: t('users.title') }]}
        actions={manage && <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing(null)}>{t('users.add')}</Button>} />
      <ServerTable<User>
        table={table}
        query={query}
        columnsKey="users-table"
        toolbar={
          <>
            <Select placeholder={t('common.organization')} data={toOptions(lookups?.organizations)} value={(table.filters.organization_id as string) ?? null}
              onChange={(v) => table.setFilter('organization_id', v)} searchable clearable allowDeselect w={240} />
            <Select placeholder={t('users.roles')} data={(roles.data ?? []).map((r) => ({ value: r.name, label: r.label }))} value={(table.filters.role as string) ?? null}
              onChange={(v) => table.setFilter('role', v)} clearable allowDeselect w={200} />
            <Select placeholder={t('common.status')} data={[{ value: '1', label: t('common.active') }, { value: '0', label: t('users.blocked') }]}
              value={(table.filters.is_active as string) ?? null} onChange={(v) => table.setFilter('is_active', v)} clearable allowDeselect w={140} />
          </>
        }
        columns={[
          { accessor: 'name', title: t('profile.fullName'), sortable: true, render: (u) => (
            <Stack gap={0}><Text size="sm" fw={500}>{u.name}</Text><Text size="xs" c="dimmed">{u.email}</Text></Stack>
          ) },
          { accessor: 'position', title: t('profile.position'), toggleable: true },
          { accessor: 'organization', title: t('common.organization'), toggleable: true, render: (u) => (
            <Stack gap={0}><Text size="sm">{u.organization?.name}</Text>{u.department && <Text size="xs" c="dimmed">{u.department.name}</Text>}</Stack>
          ) },
          { accessor: 'roles', title: t('users.roles'), toggleable: true, render: (u) => (
            <Group gap={4}>{u.roles?.map((r) => <Badge key={r.id} size="sm">{r.label}</Badge>)}</Group>
          ) },
          { accessor: 'last_login_at', title: t('users.lastLogin'), sortable: true, toggleable: true, render: (u) => formatDateTime(u.last_login_at) },
          { accessor: 'is_active', title: t('common.status'), toggleable: true, render: (u) => <ActiveBadge active={u.is_active} /> },
          { accessor: 'actions', title: '', width: 90, render: (u) => manage && (
            <RowActions onEdit={() => setEditing(u)} onDelete={u.id !== me?.id ? () => confirmAction({ onConfirm: async () => {
              try { await crud.remove.mutateAsync(u.id); notifySuccess(t('common.deleted')); } catch (e) { notifyError(e); }
            } }) : undefined} />
          ) },
        ]}
        onRowClick={manage ? (u) => setEditing(u) : undefined}
      />
      {editing !== undefined && <UserForm userId={editing?.id ?? null} onClose={() => setEditing(undefined)} crud={crud} roles={roles.data ?? []} />}
    </>
  );
}

function UserForm({ userId, onClose, crud, roles }: { userId: number | null; onClose: () => void; crud: ReturnType<typeof useCrud<User>>; roles: RoleItem[] }) {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const existing = useQuery({ queryKey: ['users', userId], queryFn: async () => (await api.get<{ data: User }>(`/users/${userId}`)).data.data, enabled: !!userId });

  if (userId && !existing.data) return null;
  return <UserFormInner user={existing.data ?? null} onClose={onClose} crud={crud} roles={roles} lookups={lookups} t={t} />;
}

function UserFormInner({ user, onClose, crud, roles, lookups, t }: { user: User | null; onClose: () => void; crud: ReturnType<typeof useCrud<User>>; roles: RoleItem[]; lookups: ReturnType<typeof useLookups>['data']; t: (k: string) => string }) {
  const schema = z.object({
    name: z.string().trim().min(1, t('common.required')).max(255),
    email: z.string().trim().email(t('auth.invalidEmail')),
    phone: z.string().max(50).optional(),
    position: z.string().max(255).optional(),
    organization_id: z.string().min(1, t('common.required')),
    department_id: z.string().nullable(),
    include_descendants: z.boolean(),
    is_active: z.boolean(),
    password: user ? z.string().optional() : z.string().min(8, t('profile.passwordRule')),
    roles: z.array(z.string()).min(1, t('common.required')),
    extra_organizations: z.array(z.object({ id: z.string().min(1, t('common.required')), include_descendants: z.boolean() })),
  });
  type Values = z.infer<typeof schema>;
  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: user?.name ?? '', email: user?.email ?? '', phone: user?.phone ?? '', position: user?.position ?? '',
      organization_id: user ? String(user.organization_id) : '', department_id: user?.department_id ? String(user.department_id) : null,
      include_descendants: user?.include_descendants ?? false, is_active: user?.is_active ?? true, password: '',
      roles: user?.roles?.map((r) => r.name) ?? [],
      extra_organizations: user?.extra_organizations?.map((o) => ({ id: String(o.id), include_descendants: o.include_descendants })) ?? [],
    },
  });
  const extras = useFieldArray({ control: form.control, name: 'extra_organizations' });
  const orgId = form.watch('organization_id');
  const departments = (lookups?.departments ?? []).filter((d) => String(d.organization_id) === orgId);

  const submit = form.handleSubmit(async (v) => {
    const payload = {
      ...v,
      organization_id: Number(v.organization_id),
      department_id: v.department_id ? Number(v.department_id) : null,
      password: v.password || undefined,
      extra_organizations: v.extra_organizations.map((e) => ({ id: Number(e.id), include_descendants: e.include_descendants })),
    };
    try {
      if (user) await crud.update.mutateAsync({ id: user.id, payload: payload as any });
      else await crud.create.mutateAsync(payload as any);
      notifySuccess(t('common.saved'));
      onClose();
    } catch (e) {
      applyServerErrors(e, form.setError);
    }
  });

  return (
    <Drawer opened onClose={onClose} title={user ? t('users.editTitle') : t('users.createTitle')} position="right" size="lg">
      <form onSubmit={submit} noValidate>
        <Stack>
          <TextInput label={t('profile.fullName')} withAsterisk {...form.register('name')} error={form.formState.errors.name?.message} />
          <SimpleGrid cols={{ base: 1, sm: 2 }}>
            <TextInput label="Email" withAsterisk {...form.register('email')} error={form.formState.errors.email?.message} />
            <TextInput label={t('org.phone')} {...form.register('phone')} />
          </SimpleGrid>
          <TextInput label={t('profile.position')} {...form.register('position')} />
          <Controller control={form.control} name="organization_id" render={({ field, fieldState }) => (
            <Select label={t('common.organization')} withAsterisk searchable data={toOptions(lookups?.organizations)} value={field.value || null}
              onChange={(v) => { field.onChange(v ?? ''); form.setValue('department_id', null); }} error={fieldState.error?.message} />
          )} />
          <Controller control={form.control} name="department_id" render={({ field, fieldState }) => (
            <Select label={t('common.department')} searchable clearable allowDeselect data={toOptions(departments)} value={field.value} onChange={field.onChange} error={fieldState.error?.message} disabled={!orgId} />
          )} />
          <Controller control={form.control} name="include_descendants" render={({ field }) => (
            <Checkbox label={t('users.includeDescendants')} checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
          )} />
          <Controller control={form.control} name="roles" render={({ field, fieldState }) => (
            <MultiSelect label={t('users.roles')} withAsterisk data={roles.map((r) => ({ value: r.name, label: r.label }))} value={field.value} onChange={field.onChange} error={fieldState.error?.message} />
          )} />
          <PasswordInput label={t('users.password')} withAsterisk={!user} description={user ? t('users.passwordHint') : t('profile.passwordRule')} autoComplete="new-password" {...form.register('password')} error={form.formState.errors.password?.message} />
          <Stack gap="xs">
            <Text size="sm" fw={500}>{t('users.extraOrganizations')}</Text>
            {extras.fields.map((f, idx) => (
              <Group key={f.id} gap="xs" wrap="nowrap" align="flex-start">
                <Controller control={form.control} name={`extra_organizations.${idx}.id`} render={({ field, fieldState }) => (
                  <Select style={{ flex: 1 }} searchable data={toOptions(lookups?.organizations)} value={field.value || null} onChange={(v) => field.onChange(v ?? '')} error={fieldState.error?.message} />
                )} />
                <Controller control={form.control} name={`extra_organizations.${idx}.include_descendants`} render={({ field }) => (
                  <Checkbox mt={8} label={t('users.includeDescendants')} checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
                )} />
                <ActionIcon variant="subtle" color="red" mt={4} onClick={() => extras.remove(idx)} aria-label={t('common.delete')}><IconX size={16} /></ActionIcon>
              </Group>
            ))}
            <Button variant="light" size="xs" leftSection={<IconPlus size={14} />} w="fit-content" onClick={() => extras.append({ id: '', include_descendants: false })}>{t('users.addExtra')}</Button>
          </Stack>
          <Controller control={form.control} name="is_active" render={({ field }) => (
            <Switch label={t('common.active')} checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
          )} />
          <Group justify="flex-end">
            <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
            <Button type="submit" loading={form.formState.isSubmitting}>{t('common.save')}</Button>
          </Group>
        </Stack>
      </form>
    </Drawer>
  );
}
