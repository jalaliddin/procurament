import { useState } from 'react';
import { Button, Group, Modal, Stack, Switch, TextInput } from '@mantine/core';
import { IconPlus } from '@tabler/icons-react';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { ActiveBadge } from '@/components/StatusBadge';
import { useCrud, useList } from '@/api/crud';
import { useAuth } from '@/auth/AuthProvider';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { applyServerErrors } from '@/lib/forms';
import type { Unit } from '@/types/api';
import { RowActions } from '@/components/RowActions';

export function UnitsTab() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const table = useTableState({ column: 'name', direction: 'asc' });
  const query = useList<Unit>('units', '/units', table.params);
  const crud = useCrud<Unit>('/units', ['units', 'lookups']);
  const [editing, setEditing] = useState<Unit | null | undefined>(undefined);
  const manage = can('catalog.manage');

  return (
    <>
      <ServerTable<Unit>
        table={table}
        query={query}
        toolbar={manage && <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing(null)}>{t('catalog.addUnit')}</Button>}
        columns={[
          { accessor: 'name', title: t('common.name'), sortable: true },
          { accessor: 'short_name', title: t('catalog.shortName') },
          { accessor: 'code', title: t('common.code'), sortable: true },
          { accessor: 'is_active', title: t('common.status'), render: (u) => <ActiveBadge active={u.is_active} /> },
          { accessor: 'actions', title: '', width: 90, render: (u) => manage && (
            <RowActions onEdit={() => setEditing(u)} onDelete={() => confirmAction({ onConfirm: async () => {
              try { await crud.remove.mutateAsync(u.id); notifySuccess(t('common.deleted')); } catch (e) { notifyError(e); }
            } })} />
          ) },
        ]}
      />
      {editing !== undefined && <UnitForm unit={editing} onClose={() => setEditing(undefined)} crud={crud} />}
    </>
  );
}

function UnitForm({ unit, onClose, crud }: { unit: Unit | null; onClose: () => void; crud: ReturnType<typeof useCrud<Unit>> }) {
  const { t } = useTranslation();
  const schema = z.object({
    name: z.string().trim().min(1, t('common.required')).max(100),
    short_name: z.string().trim().min(1, t('common.required')).max(30),
    code: z.string().trim().min(1, t('common.required')).max(30),
    is_active: z.boolean(),
  });
  type Values = z.infer<typeof schema>;
  const form = useForm<Values>({ resolver: zodResolver(schema), defaultValues: { name: unit?.name ?? '', short_name: unit?.short_name ?? '', code: unit?.code ?? '', is_active: unit?.is_active ?? true } });
  const submit = form.handleSubmit(async (v) => {
    try {
      if (unit) await crud.update.mutateAsync({ id: unit.id, payload: v });
      else await crud.create.mutateAsync(v);
      notifySuccess(t('common.saved'));
      onClose();
    } catch (e) {
      applyServerErrors(e, form.setError);
    }
  });
  return (
    <Modal opened onClose={onClose} title={t('catalog.unitTitle')}>
      <form onSubmit={submit} noValidate>
        <Stack>
          <TextInput label={t('common.name')} withAsterisk {...form.register('name')} error={form.formState.errors.name?.message} />
          <TextInput label={t('catalog.shortName')} withAsterisk {...form.register('short_name')} error={form.formState.errors.short_name?.message} />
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
