import { useState } from 'react';
import { ActionIcon, Button, Group, Modal, Select, SimpleGrid, Stack, Switch, Text, TextInput, Textarea } from '@mantine/core';
import { IconPlus, IconX } from '@tabler/icons-react';
import { Controller, useFieldArray, useForm } from 'react-hook-form';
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
import type { CatalogItem } from '@/types/api';
import { RowActions } from '@/components/RowActions';

export function CatalogItemsTab() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const { data: lookups } = useLookups();
  const table = useTableState({ column: 'name', direction: 'asc' });
  const query = useList<CatalogItem>('catalog-items', '/catalog-items', table.params);
  const crud = useCrud<CatalogItem>('/catalog-items', ['catalog-items']);
  const [editing, setEditing] = useState<CatalogItem | null | undefined>(undefined);
  const manage = can('catalog.manage');

  return (
    <>
      <ServerTable<CatalogItem>
        table={table}
        query={query}
        columnsKey="catalog-items-table"
        toolbar={
          <>
            <Select placeholder={t('common.category')} data={toOptions(lookups?.categories)} value={(table.filters.category_id as string) ?? null}
              onChange={(v) => table.setFilter('category_id', v)} searchable clearable allowDeselect w={220} />
            <Select placeholder={t('common.type')} data={lookups?.item_types ?? []} value={(table.filters.type as string) ?? null}
              onChange={(v) => table.setFilter('type', v)} clearable allowDeselect w={140} />
            <Select placeholder={t('common.status')} data={[{ value: '1', label: t('common.active') }, { value: '0', label: t('common.inactive') }]}
              value={(table.filters.is_active as string) ?? null} onChange={(v) => table.setFilter('is_active', v)} clearable allowDeselect w={130} />
            {manage && <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing(null)}>{t('catalog.addItem')}</Button>}
          </>
        }
        columns={[
          { accessor: 'code', title: t('common.code'), sortable: true, width: 120, toggleable: true },
          { accessor: 'name', title: t('common.name'), sortable: true, render: (i) => (
            <Stack gap={0}>
              <Text size="sm" fw={500}>{i.name}</Text>
              {i.specifications_text && <Text size="xs" c="dimmed" lineClamp={1}>{i.specifications_text}</Text>}
            </Stack>
          ) },
          { accessor: 'type', title: t('common.type'), sortable: true, toggleable: true, render: (i) => i.type_label },
          { accessor: 'category', title: t('common.category'), toggleable: true, render: (i) => i.category?.name },
          { accessor: 'unit', title: t('common.unit'), toggleable: true, render: (i) => i.unit?.short_name },
          { accessor: 'is_active', title: t('common.status'), toggleable: true, render: (i) => <ActiveBadge active={i.is_active} /> },
          { accessor: 'actions', title: '', width: 90, render: (i) => manage && (
            <RowActions onEdit={() => setEditing(i)} onDelete={() => confirmAction({ onConfirm: async () => {
              try { await crud.remove.mutateAsync(i.id); notifySuccess(t('common.deleted')); } catch (e) { notifyError(e); }
            } })} />
          ) },
        ]}
        onRowClick={manage ? (i) => setEditing(i) : undefined}
        emptyAction={manage && <Button variant="light" onClick={() => setEditing(null)}>{t('catalog.addItem')}</Button>}
      />
      {editing !== undefined && <CatalogItemForm item={editing} onClose={() => setEditing(undefined)} crud={crud} />}
    </>
  );
}

function CatalogItemForm({ item, onClose, crud }: { item: CatalogItem | null; onClose: () => void; crud: ReturnType<typeof useCrud<CatalogItem>> }) {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const schema = z.object({
    code: z.string().max(50).optional(),
    name: z.string().trim().min(1, t('common.required')).max(255),
    type: z.enum(['goods', 'work', 'service']),
    category_id: z.string().min(1, t('common.required')),
    unit_id: z.string().min(1, t('common.required')),
    description: z.string().max(5000).optional(),
    specifications: z.array(z.object({ name: z.string().trim().min(1, t('common.required')).max(100), value: z.string().trim().min(1, t('common.required')).max(500) })),
    is_active: z.boolean(),
  });
  type Values = z.infer<typeof schema>;
  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      code: item?.code ?? '',
      name: item?.name ?? '',
      type: item?.type ?? 'goods',
      category_id: item ? String(item.category_id) : '',
      unit_id: item ? String(item.unit_id) : '',
      description: item?.description ?? '',
      specifications: item?.specifications ?? [],
      is_active: item?.is_active ?? true,
    },
  });
  const specs = useFieldArray({ control: form.control, name: 'specifications' });

  const submit = form.handleSubmit(async (v) => {
    const payload = { ...v, code: v.code || null, category_id: Number(v.category_id), unit_id: Number(v.unit_id) };
    try {
      if (item) await crud.update.mutateAsync({ id: item.id, payload: payload as any });
      else await crud.create.mutateAsync(payload as any);
      notifySuccess(t('common.saved'));
      onClose();
    } catch (e) {
      applyServerErrors(e, form.setError);
    }
  });

  return (
    <Modal opened onClose={onClose} title={t('catalog.itemTitle')} size="xl">
      <form onSubmit={submit} noValidate>
        <Stack>
          <SimpleGrid cols={{ base: 1, sm: 3 }}>
            <TextInput label={t('common.code')} {...form.register('code')} error={form.formState.errors.code?.message} />
            <Controller control={form.control} name="type" render={({ field }) => (
              <Select label={t('common.type')} withAsterisk data={lookups?.item_types ?? []} value={field.value} onChange={(v) => field.onChange(v)} />
            )} />
            <Controller control={form.control} name="is_active" render={({ field }) => (
              <Switch mt={28} label={t('common.active')} checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
            )} />
          </SimpleGrid>
          <TextInput label={t('common.name')} withAsterisk {...form.register('name')} error={form.formState.errors.name?.message} />
          <SimpleGrid cols={{ base: 1, sm: 2 }}>
            <Controller control={form.control} name="category_id" render={({ field, fieldState }) => (
              <Select label={t('common.category')} withAsterisk searchable data={toOptions(lookups?.categories)} value={field.value || null} onChange={(v) => field.onChange(v ?? '')} error={fieldState.error?.message} />
            )} />
            <Controller control={form.control} name="unit_id" render={({ field, fieldState }) => (
              <Select label={t('common.unit')} withAsterisk searchable data={toOptions(lookups?.units, (u) => `${u.name} (${u.short_name})`)} value={field.value || null} onChange={(v) => field.onChange(v ?? '')} error={fieldState.error?.message} />
            )} />
          </SimpleGrid>
          <Textarea label={t('catalog.itemDescription')} autosize minRows={2} {...form.register('description')} />
          <Stack gap="xs">
            <Text size="sm" fw={500}>{t('catalog.specifications')}</Text>
            {specs.fields.map((f, idx) => (
              <Group key={f.id} gap="xs" align="flex-start" wrap="nowrap">
                <TextInput placeholder={t('catalog.specName')} style={{ flex: 1 }} {...form.register(`specifications.${idx}.name`)} error={form.formState.errors.specifications?.[idx]?.name?.message} />
                <TextInput placeholder={t('catalog.specValue')} style={{ flex: 2 }} {...form.register(`specifications.${idx}.value`)} error={form.formState.errors.specifications?.[idx]?.value?.message} />
                <ActionIcon variant="subtle" color="red" mt={4} onClick={() => specs.remove(idx)} aria-label={t('common.delete')}><IconX size={16} /></ActionIcon>
              </Group>
            ))}
            <Button variant="light" size="xs" leftSection={<IconPlus size={14} />} onClick={() => specs.append({ name: '', value: '' })} w="fit-content">{t('catalog.addSpec')}</Button>
          </Stack>
          <Group justify="flex-end">
            <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
            <Button type="submit" loading={form.formState.isSubmitting}>{t('common.save')}</Button>
          </Group>
        </Stack>
      </form>
    </Modal>
  );
}
