import { useState } from 'react';
import { ActionIcon, Button, Group, Menu, Modal, Select, SimpleGrid, Stack, Switch, Text, TextInput } from '@mantine/core';
import { IconDots, IconEdit, IconFileImport, IconPackage, IconPlus, IconTrash } from '@tabler/icons-react';
import { useNavigate } from 'react-router';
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
import type { Warehouse } from '@/types/api';

export function WarehousesPage() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const navigate = useNavigate();
  const table = useTableState({ column: 'name', direction: 'asc' });
  const query = useList<Warehouse>('warehouses', '/warehouses', table.params);
  const crud = useCrud<Warehouse, Record<string, unknown>>('/warehouses', ['warehouses']);
  const [editing, setEditing] = useState<Warehouse | null | undefined>(undefined);
  const manage = can('warehouses.manage');

  return (
    <>
      <PageHeader title={t('warehouse.title')} description={t('warehouse.description')} breadcrumbs={[{ label: t('nav.warehouse') }, { label: t('warehouse.title') }]}
        actions={manage && <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing(null)}>{t('warehouse.add')}</Button>} />
      <ServerTable<Warehouse>
        table={table}
        query={query}
        emptyTitle={t('warehouse.empty')}
        onRowClick={(w) => can('stock.view') && navigate(`/stock?warehouse=${w.id}`)}
        toolbar={
          <Select placeholder={t('common.status')} data={[{ value: '1', label: t('common.active') }, { value: '0', label: t('common.inactive') }]}
            value={(table.filters.is_active as string) ?? null} onChange={(v) => table.setFilter('is_active', v)} clearable allowDeselect w={130} />
        }
        columns={[
          { accessor: 'code', title: t('common.code'), sortable: true, width: 120 },
          { accessor: 'name', title: t('common.name'), sortable: true, render: (w) => (
            <Stack gap={0}><Text size="sm" fw={500}>{w.name}</Text>{w.address && <Text size="xs" c="dimmed">{w.address}</Text>}</Stack>
          ) },
          { accessor: 'organization', title: t('common.organization'), render: (w) => w.organization?.name },
          { accessor: 'manager', title: t('warehouse.manager'), render: (w) => w.manager?.name ?? '—' },
          { accessor: 'items_count', title: t('warehouse.itemsCount'), textAlign: 'right' },
          { accessor: 'is_active', title: t('common.status'), render: (w) => <ActiveBadge active={w.is_active} /> },
          { accessor: 'actions', title: '', width: 60, render: (w) => (
            <Menu position="bottom-end" withinPortal>
              <Menu.Target>
                <ActionIcon variant="subtle" onClick={(e) => e.stopPropagation()} aria-label={t('common.actions')}><IconDots size={16} /></ActionIcon>
              </Menu.Target>
              <Menu.Dropdown onClick={(e) => e.stopPropagation()}>
                {can('stock.view') && <Menu.Item leftSection={<IconPackage size={16} />} onClick={() => navigate(`/stock?warehouse=${w.id}`)}>{t('warehouse.balances')}</Menu.Item>}
                {w.can_manage_stock && w.is_active && <Menu.Item leftSection={<IconFileImport size={16} />} onClick={() => navigate(`/warehouses/${w.id}/import`)}>{t('warehouse.importInitial')}</Menu.Item>}
                {manage && <Menu.Item leftSection={<IconEdit size={16} />} onClick={() => setEditing(w)}>{t('common.edit')}</Menu.Item>}
                {manage && (
                  <Menu.Item color="red" leftSection={<IconTrash size={16} />} onClick={() => confirmAction({ onConfirm: async () => {
                    try { await crud.remove.mutateAsync(w.id); notifySuccess(t('common.deleted')); } catch (e) { notifyError(e); }
                  } })}>{t('common.delete')}</Menu.Item>
                )}
              </Menu.Dropdown>
            </Menu>
          ) },
        ]}
      />
      {editing !== undefined && <WarehouseForm warehouse={editing} onClose={() => setEditing(undefined)}
        save={(payload) => (editing ? crud.update.mutateAsync({ id: editing.id, payload }) : crud.create.mutateAsync(payload))} />}
    </>
  );
}

function WarehouseForm({ warehouse, onClose, save }: { warehouse: Warehouse | null; onClose: () => void; save: (p: Record<string, unknown>) => Promise<unknown> }) {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const schema = z.object({
    organization_id: z.string().min(1, t('common.required')),
    name: z.string().trim().min(1, t('common.required')).max(255),
    code: z.string().trim().min(1, t('common.required')).max(50).regex(/^[A-Za-z0-9._-]+$/, t('warehouse.codeFormat')),
    address: z.string().max(255),
    is_active: z.boolean(),
  });
  type Form = z.infer<typeof schema>;
  const ssc = lookups?.organizations.filter((o) => o.type === 'ssc') ?? [];
  const { control, register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Form>({
    resolver: zodResolver(schema),
    defaultValues: {
      organization_id: warehouse ? String(warehouse.organization_id) : ssc.length === 1 ? String(ssc[0].id) : '',
      name: warehouse?.name ?? '', code: warehouse?.code ?? '', address: warehouse?.address ?? '', is_active: warehouse?.is_active ?? true,
    },
  });

  const submit = handleSubmit(async (v) => {
    try {
      await save({ ...v, organization_id: Number(v.organization_id), address: v.address || null, manager_id: warehouse?.manager_id ?? null });
      notifySuccess(t('common.saved'));
      onClose();
    } catch (e) {
      applyServerErrors(e, setError, ['organization_id', 'name', 'code', 'address']);
    }
  });

  return (
    <Modal opened onClose={onClose} title={warehouse ? t('warehouse.edit') : t('warehouse.add')} centered>
      <form onSubmit={submit} noValidate>
        <Stack>
          <Controller control={control} name="organization_id" render={({ field }) => (
            <Select label={t('common.organization')} withAsterisk searchable data={toOptions(ssc.length ? ssc : lookups?.organizations)} value={field.value || null}
              onChange={(v) => field.onChange(v ?? '')} error={errors.organization_id?.message} />
          )} />
          <SimpleGrid cols={2}>
            <TextInput label={t('common.name')} withAsterisk {...register('name')} error={errors.name?.message} />
            <TextInput label={t('common.code')} withAsterisk {...register('code')} error={errors.code?.message} />
          </SimpleGrid>
          <TextInput label={t('warehouse.address')} {...register('address')} error={errors.address?.message} />
          <Controller control={control} name="is_active" render={({ field }) => (
            <Switch label={t('common.active')} checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
          )} />
          <Group justify="flex-end">
            <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
            <Button type="submit" loading={isSubmitting}>{t('common.save')}</Button>
          </Group>
        </Stack>
      </form>
    </Modal>
  );
}
