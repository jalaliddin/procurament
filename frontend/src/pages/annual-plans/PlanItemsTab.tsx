import { useState } from 'react';
import { Badge, Button, Group, Modal, NumberInput, SegmentedControl, Select, SimpleGrid, Stack, Text, TextInput, Textarea } from '@mantine/core';
import { IconPlus } from '@tabler/icons-react';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { RowActions } from '@/components/RowActions';
import { CatalogItemSelect } from '@/components/CatalogItemSelect';
import { useCrud, useList } from '@/api/crud';
import { toOptions, useLookups } from '@/api/lookups';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { applyServerErrors } from '@/lib/forms';
import { formatMoney, formatQty, monthName, MONTHS, multiplyToString } from '@/lib/format';
import type { AnnualPlan, AnnualPlanItem } from '@/types/api';

const STATUS_COLORS: Record<string, string> = { new: 'blue', approved: 'green', modified: 'yellow' };

export function PlanItemsTab({ plan, onChanged }: { plan: AnnualPlan; onChanged: () => void }) {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const table = useTableState({ column: 'line_no', direction: 'asc' });
  const query = useList<AnnualPlanItem>('annual-plan-items', `/annual-plans/${plan.id}/items`, table.params);
  const crud = useCrud<AnnualPlanItem, Record<string, unknown>>(`/annual-plans/${plan.id}/items`, ['annual-plan-items']);
  const [editing, setEditing] = useState<AnnualPlanItem | null | undefined>(undefined);
  const editable = !!plan.can?.update;
  const approved = plan.version > 0;

  return (
    <>
      <ServerTable<AnnualPlanItem>
        table={table}
        query={query}
        columnsKey="annual-plan-items-table"
        searchPlaceholder={t('items.search')}
        emptyTitle={t('items.empty')}
        emptyDescription={editable ? t('items.emptyHint') : undefined}
        emptyAction={editable ? <Button variant="light" onClick={() => setEditing(null)}>{t('items.add')}</Button> : undefined}
        onRowClick={editable ? (i) => setEditing(i) : undefined}
        toolbar={
          <>
            <Select placeholder={t('common.type')} data={lookups?.item_types ?? []} value={(table.filters.type as string) ?? null} onChange={(v) => table.setFilter('type', v)} clearable allowDeselect w={130} />
            <Select placeholder={t('common.month')} data={MONTHS.map((m, i) => ({ value: String(i + 1), label: m }))} value={(table.filters.expected_month as string) ?? null}
              onChange={(v) => table.setFilter('expected_month', v)} clearable allowDeselect w={130} />
            {editable && <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing(null)}>{t('items.add')}</Button>}
          </>
        }
        columns={[
          { accessor: 'line_no', title: '№', sortable: true, width: 60 },
          { accessor: 'name', title: t('common.name'), sortable: true, render: (i) => (
            <Stack gap={0} maw={420}>
              <Group gap={6} wrap="nowrap">
                <Text size="sm" fw={500}>{i.name}</Text>
                {!i.catalog_item_id && <Badge size="xs" variant="outline" color="grape">{t('items.newProposal')}</Badge>}
                {plan.status === 'revision' && i.status !== 'approved' && <Badge size="xs" color={STATUS_COLORS[i.status]}>{t(`items.status.${i.status}`)}</Badge>}
              </Group>
              {i.catalog_item?.code && <Text size="xs" c="dimmed">{i.catalog_item.code}</Text>}
              {i.specifications && <Text size="xs" c="dimmed" lineClamp={2}>{i.specifications}</Text>}
            </Stack>
          ) },
          { accessor: 'type', title: t('common.type'), toggleable: true, render: (i) => i.type_label },
          { accessor: 'unit', title: t('common.unit'), toggleable: true, render: (i) => i.unit?.short_name },
          { accessor: 'quantity', title: t('common.quantity'), sortable: true, textAlign: 'right', render: (i) => formatQty(i.quantity) },
          { accessor: 'unit_price', title: t('common.price'), sortable: true, textAlign: 'right', render: (i) => <Text size="sm" style={{ whiteSpace: 'nowrap' }}>{formatMoney(i.unit_price, i.currency, false)}</Text> },
          { accessor: 'total_amount', title: t('common.amount'), sortable: true, textAlign: 'right', render: (i) => <Text size="sm" fw={500} style={{ whiteSpace: 'nowrap' }}>{formatMoney(i.total_amount, i.currency, false)}</Text> },
          { accessor: 'expected_month', title: t('common.month'), sortable: true, toggleable: true, render: (i) => monthName(i.expected_month) },
          ...(approved ? [
            { accessor: 'approved_quantity', title: t('items.approvedQty'), toggleable: true, textAlign: 'right' as const, render: (i: AnnualPlanItem) => formatQty(i.approved_quantity) },
            { accessor: 'remaining_quantity', title: t('items.remainingQty'), toggleable: true, textAlign: 'right' as const, render: (i: AnnualPlanItem) => (
              <Text size="sm" c={i.remaining_quantity && Number(i.remaining_quantity) <= 0 ? 'red' : undefined}>{formatQty(i.remaining_quantity)}</Text>
            ) },
          ] : []),
          { accessor: 'justification', title: t('items.justification'), toggleable: true, defaultToggle: false, render: (i) => <Text size="xs" lineClamp={2}>{i.justification}</Text> },
          { accessor: 'actions', title: '', width: 90, render: (i) => editable && (
            <RowActions onEdit={() => setEditing(i)} onDelete={() => confirmAction({ onConfirm: async () => {
              try { await crud.remove.mutateAsync(i.id); notifySuccess(t('common.deleted')); onChanged(); } catch (e) { notifyError(e); }
            } })} />
          ) },
        ]}
      />
      <Group justify="flex-end" mt="sm">
        <Text size="sm" c="dimmed">{t('plans.total')}:</Text>
        <Text fw={700}>{formatMoney(plan.total_amount, plan.currency)}</Text>
      </Group>
      {editing !== undefined && (
        <ItemFormModal planId={plan.id} item={editing} onClose={() => setEditing(undefined)}
          onSaved={() => { setEditing(undefined); onChanged(); }}
          save={async (payload) => (editing ? crud.update.mutateAsync({ id: editing.id, payload }) : crud.create.mutateAsync(payload))} />
      )}
    </>
  );
}

function ItemFormModal({ item, onClose, onSaved, save }: {
  planId: number;
  item: AnnualPlanItem | null;
  onClose: () => void;
  onSaved: () => void;
  save: (payload: Record<string, unknown>) => Promise<unknown>;
}) {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const [mode, setMode] = useState<'catalog' | 'manual'>(item && !item.catalog_item_id ? 'manual' : 'catalog');
  const [catalogUnit, setCatalogUnit] = useState<string | null>(item?.unit?.short_name ?? null);

  const schema = z.object({
    catalog_item_id: z.number().nullable(),
    name: z.string().max(500),
    type: z.string(),
    category_id: z.string().nullable(),
    unit_id: z.string().nullable(),
    specifications: z.string().max(5000),
    quantity: z.string().min(1, t('common.required')).refine((v) => Number(v) > 0, t('items.qtyPositive')),
    unit_price: z.string().min(1, t('common.required')).refine((v) => Number(v) >= 0, t('items.pricePositive')),
    expected_month: z.string().nullable(),
    justification: z.string().max(5000),
  }).superRefine((v, ctx) => {
    if (mode === 'catalog' && !v.catalog_item_id) ctx.addIssue({ code: 'custom', path: ['catalog_item_id'], message: t('items.chooseCatalog') });
    if (mode === 'manual' && !v.name.trim()) ctx.addIssue({ code: 'custom', path: ['name'], message: t('common.required') });
    if (mode === 'manual' && !v.unit_id) ctx.addIssue({ code: 'custom', path: ['unit_id'], message: t('common.required') });
  });
  type Form = z.infer<typeof schema>;

  const { control, register, handleSubmit, watch, setError, formState: { errors, isSubmitting } } = useForm<Form>({
    resolver: zodResolver(schema),
    defaultValues: {
      catalog_item_id: item?.catalog_item_id ?? null,
      name: item?.name ?? '',
      type: item?.type ?? 'goods',
      category_id: item?.category_id ? String(item.category_id) : null,
      unit_id: item?.unit_id ? String(item.unit_id) : null,
      specifications: item?.specifications ?? '',
      quantity: item?.quantity ? String(Number(item.quantity)) : '',
      unit_price: item?.unit_price ?? '',
      expected_month: item?.expected_month ? String(item.expected_month) : null,
      justification: item?.justification ?? '',
    },
  });

  const submit = handleSubmit(async (v) => {
    const payload = mode === 'catalog'
      ? { catalog_item_id: v.catalog_item_id }
      : { catalog_item_id: null, name: v.name.trim(), type: v.type, unit_id: Number(v.unit_id), category_id: v.category_id ? Number(v.category_id) : null };
    try {
      await save({
        ...payload,
        specifications: v.specifications.trim() || null,
        quantity: v.quantity,
        unit_price: v.unit_price,
        expected_month: v.expected_month ? Number(v.expected_month) : null,
        justification: v.justification.trim() || null,
      });
      notifySuccess(t('common.saved'));
      onSaved();
    } catch (e) {
      applyServerErrors(e, setError, ['catalog_item_id', 'name', 'type', 'unit_id', 'category_id', 'specifications', 'quantity', 'unit_price', 'expected_month', 'justification']);
    }
  });

  const total = multiplyToString(watch('quantity') || 0, watch('unit_price') || 0);

  return (
    <Modal opened onClose={onClose} title={item ? t('items.editTitle', { n: item.line_no }) : t('items.add')} size="lg">
      <form onSubmit={submit} noValidate>
        <Stack>
          <SegmentedControl value={mode} onChange={(v) => setMode(v as 'catalog' | 'manual')} data={[
            { value: 'catalog', label: t('items.fromCatalog') },
            { value: 'manual', label: t('items.manual') },
          ]} />
          {mode === 'catalog' ? (
            <Controller control={control} name="catalog_item_id" render={({ field }) => (
              <CatalogItemSelect label={t('items.catalogItem')} withAsterisk placeholder={t('items.catalogSearch')} value={field.value}
                initial={item?.catalog_item ?? null} onChange={field.onChange} onItem={(c) => setCatalogUnit(c?.unit?.short_name ?? null)}
                error={errors.catalog_item_id?.message}
                description={catalogUnit ? t('items.catalogUnit', { unit: catalogUnit }) : t('items.catalogHint')} />
            )} />
          ) : (
            <>
              <TextInput label={t('common.name')} withAsterisk {...register('name')} error={errors.name?.message} />
              <SimpleGrid cols={{ base: 1, sm: 3 }}>
                <Controller control={control} name="type" render={({ field }) => (
                  <Select label={t('common.type')} data={lookups?.item_types ?? []} value={field.value} onChange={(v) => field.onChange(v ?? 'goods')} allowDeselect={false} />
                )} />
                <Controller control={control} name="unit_id" render={({ field }) => (
                  <Select label={t('common.unit')} withAsterisk searchable data={(lookups?.units ?? []).map((u) => ({ value: String(u.id), label: `${u.short_name} (${u.name})` }))}
                    value={field.value} onChange={field.onChange} error={errors.unit_id?.message} />
                )} />
                <Controller control={control} name="category_id" render={({ field }) => (
                  <Select label={t('common.category')} searchable clearable data={toOptions(lookups?.categories)} value={field.value} onChange={field.onChange} />
                )} />
              </SimpleGrid>
            </>
          )}
          <Textarea label={t('items.specifications')} autosize minRows={2} {...register('specifications')} error={errors.specifications?.message}
            description={mode === 'catalog' ? t('items.specsFromCatalog') : undefined} />
          <SimpleGrid cols={{ base: 1, sm: 3 }}>
            <Controller control={control} name="quantity" render={({ field }) => (
              <NumberInput label={t('common.quantity')} withAsterisk min={0} decimalScale={3} thousandSeparator=" " decimalSeparator=","
                value={field.value} onChange={(v) => field.onChange(String(v))} error={errors.quantity?.message} />
            )} />
            <Controller control={control} name="unit_price" render={({ field }) => (
              <NumberInput label={t('items.unitPrice')} withAsterisk min={0} decimalScale={2} thousandSeparator=" " decimalSeparator=","
                value={field.value} onChange={(v) => field.onChange(String(v))} error={errors.unit_price?.message} />
            )} />
            <Controller control={control} name="expected_month" render={({ field }) => (
              <Select label={t('items.expectedMonth')} clearable data={MONTHS.map((m, i) => ({ value: String(i + 1), label: m }))} value={field.value} onChange={field.onChange} error={errors.expected_month?.message} />
            )} />
          </SimpleGrid>
          <Textarea label={t('items.justification')} autosize minRows={2} {...register('justification')} error={errors.justification?.message} />
          <Group justify="space-between">
            <Text size="sm">{t('common.amount')}: <b>{formatMoney(total)}</b></Text>
            <Group>
              <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
              <Button type="submit" loading={isSubmitting}>{t('common.save')}</Button>
            </Group>
          </Group>
        </Stack>
      </form>
    </Modal>
  );
}
