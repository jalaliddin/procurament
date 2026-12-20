import { useState } from 'react';
import { Button, Group, Modal, Select, Stack, Switch, TextInput, Textarea } from '@mantine/core';
import { IconPlus } from '@tabler/icons-react';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { ActiveBadge } from '@/components/StatusBadge';
import { useCrud, useList } from '@/api/crud';
import { toOptions, useLookups } from '@/api/lookups';
import { useAuth } from '@/auth/AuthProvider';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { applyServerErrors } from '@/lib/forms';
import type { Category } from '@/types/api';
import { RowActions } from '@/components/RowActions';

export function CategoriesTab() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const table = useTableState({ column: 'name', direction: 'asc' });
  const query = useList<Category>('categories', '/categories', table.params);
  const crud = useCrud<Category>('/categories', ['categories', 'lookups']);
  const [editing, setEditing] = useState<Category | null | undefined>(undefined);
  const manage = can('catalog.manage');

  return (
    <>
      <ServerTable<Category>
        table={table}
        query={query}
        toolbar={manage && <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing(null)}>{t('catalog.addCategory')}</Button>}
        columns={[
          { accessor: 'name', title: t('common.name'), sortable: true },
          { accessor: 'code', title: t('common.code'), sortable: true },
          { accessor: 'parent', title: t('catalog.parentCategory'), render: (c) => c.parent?.name ?? '—' },
          { accessor: 'items_count', title: t('catalog.itemsCount'), textAlign: 'right' },
          { accessor: 'is_active', title: t('common.status'), render: (c) => <ActiveBadge active={c.is_active} /> },
          { accessor: 'actions', title: '', width: 90, render: (c) => manage && (
            <RowActions onEdit={() => setEditing(c)} onDelete={() => confirmAction({ onConfirm: async () => {
              try { await crud.remove.mutateAsync(c.id); notifySuccess(t('common.deleted')); } catch (e) { notifyError(e); }
            } })} />
          ) },
        ]}
      />
      {editing !== undefined && <CategoryForm category={editing} onClose={() => setEditing(undefined)} crud={crud} />}
    </>
  );
}

function CategoryForm({ category, onClose, crud }: { category: Category | null; onClose: () => void; crud: ReturnType<typeof useCrud<Category>> }) {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const schema = z.object({
    parent_id: z.string().nullable(),
    name: z.string().trim().min(1, t('common.required')).max(255),
    code: z.string().max(50).optional(),
    description: z.string().max(2000).optional(),
    is_active: z.boolean(),
  });
  type Values = z.infer<typeof schema>;
  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      parent_id: category?.parent_id ? String(category.parent_id) : null,
      name: category?.name ?? '', code: category?.code ?? '', description: category?.description ?? '', is_active: category?.is_active ?? true,
    },
  });
  const submit = form.handleSubmit(async (v) => {
    const payload = { ...v, parent_id: v.parent_id ? Number(v.parent_id) : null, code: v.code || null };
    try {
      if (category) await crud.update.mutateAsync({ id: category.id, payload: payload as any });
      else await crud.create.mutateAsync(payload as any);
      notifySuccess(t('common.saved'));
      onClose();
    } catch (e) {
      applyServerErrors(e, form.setError);
    }
  });
  return (
    <Modal opened onClose={onClose} title={t('catalog.categoryTitle')}>
      <form onSubmit={submit} noValidate>
        <Stack>
          <Controller control={form.control} name="parent_id" render={({ field, fieldState }) => (
            <Select label={t('catalog.parentCategory')} placeholder={t('catalog.noParent')} clearable allowDeselect searchable
              data={toOptions(lookups?.categories.filter((c) => c.id !== category?.id))} value={field.value} onChange={field.onChange} error={fieldState.error?.message} />
          )} />
          <TextInput label={t('common.name')} withAsterisk {...form.register('name')} error={form.formState.errors.name?.message} />
          <TextInput label={t('common.code')} {...form.register('code')} error={form.formState.errors.code?.message} />
          <Textarea label={t('catalog.itemDescription')} autosize minRows={2} {...form.register('description')} />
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
