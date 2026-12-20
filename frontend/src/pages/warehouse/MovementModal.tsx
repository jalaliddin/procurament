import { Button, Group, Modal, NumberInput, SegmentedControl, Select, SimpleGrid, Stack, Text, TextInput, Textarea } from '@mantine/core';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import { useLookups } from '@/api/lookups';
import { CatalogItemSelect } from '@/components/CatalogItemSelect';
import { notifySuccess } from '@/components/notify';
import { applyServerErrors } from '@/lib/forms';
import { formatQty } from '@/lib/format';
import type { StockBalance } from '@/types/api';

/** Qo‘lda kirim / chiqim / inventarizatsiya tuzatishi (ombor mudiri). */
export function MovementModal({ balance, onClose }: { balance?: StockBalance | null; onClose: () => void }) {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const { data: lookups } = useLookups();

  const schema = z.object({
    type: z.enum(['receipt', 'issue', 'adjustment']),
    direction: z.enum(['increase', 'decrease']),
    warehouse_id: z.string({ error: t('common.required') }).min(1, t('common.required')),
    catalog_item_id: z.number({ error: t('common.required') }),
    quantity: z.string().min(1, t('common.required')).refine((v) => Number(v) > 0, t('items.qtyPositive')),
    unit_price: z.string(),
    document_number: z.string().max(100),
    comment: z.string().max(2000),
  }).superRefine((v, ctx) => {
    if (v.type !== 'receipt' && !v.comment.trim()) ctx.addIssue({ code: 'custom', path: ['comment'], message: t('stock.commentRequired') });
  });
  type Form = z.infer<typeof schema>;

  const { control, register, handleSubmit, watch, setError, formState: { errors } } = useForm<Form>({
    resolver: zodResolver(schema),
    defaultValues: {
      type: 'receipt', direction: 'increase',
      warehouse_id: balance ? String(balance.warehouse_id) : (lookups?.warehouses.length === 1 ? String(lookups.warehouses[0].id) : ''),
      catalog_item_id: balance?.catalog_item_id,
      quantity: '', unit_price: '', document_number: '', comment: '',
    },
  });
  const type = watch('type');

  const save = useMutation({
    mutationFn: (v: Form) => api.post('/stock-movements', {
      warehouse_id: Number(v.warehouse_id),
      catalog_item_id: v.catalog_item_id,
      type: v.type,
      direction: v.type === 'adjustment' ? v.direction : null,
      quantity: v.quantity,
      unit_price: v.type === 'receipt' && v.unit_price ? v.unit_price : null,
      document_number: v.document_number.trim() || null,
      comment: v.comment.trim() || null,
    }),
    onSuccess: () => {
      notifySuccess(t('stock.movementSaved'));
      ['stock-balances', 'stock-movements', 'warehouses'].forEach((k) => void qc.invalidateQueries({ queryKey: [k] }));
      onClose();
    },
    onError: (e) => applyServerErrors(e, setError, ['warehouse_id', 'catalog_item_id', 'quantity', 'unit_price', 'document_number', 'comment', 'direction', 'type']),
  });

  return (
    <Modal opened onClose={onClose} title={t('stock.newMovement')} size="lg">
      <form onSubmit={handleSubmit((v) => save.mutate(v))} noValidate>
        <Stack>
          <Controller control={control} name="type" render={({ field }) => (
            <SegmentedControl {...field} data={[
              { value: 'receipt', label: t('stock.types.receipt') },
              { value: 'issue', label: t('stock.types.issue') },
              { value: 'adjustment', label: t('stock.types.adjustment') },
            ]} />
          )} />
          <SimpleGrid cols={{ base: 1, sm: 2 }}>
            <Controller control={control} name="warehouse_id" render={({ field }) => (
              <Select label={t('stock.warehouse')} withAsterisk data={(lookups?.warehouses ?? []).map((w) => ({ value: String(w.id), label: w.name }))}
                value={field.value || null} onChange={(v) => field.onChange(v ?? '')} error={errors.warehouse_id?.message} disabled={!!balance} />
            )} />
            <Controller control={control} name="catalog_item_id" render={({ field }) => (
              <CatalogItemSelect label={t('items.catalogItem')} withAsterisk value={field.value ?? null} onChange={(v) => field.onChange(v ?? undefined)}
                initial={balance?.catalog_item ?? null} error={errors.catalog_item_id?.message} disabled={!!balance} />
            )} />
          </SimpleGrid>
          {balance && (
            <Text size="sm" c="dimmed">{t('stock.currentBalance', { qty: formatQty(balance.quantity), available: formatQty(balance.available_quantity), unit: balance.catalog_item?.unit ?? '' })}</Text>
          )}
          {type === 'adjustment' && (
            <Controller control={control} name="direction" render={({ field }) => (
              <SegmentedControl {...field} color={field.value === 'decrease' ? 'red' : 'green'} data={[
                { value: 'increase', label: t('stock.increase') },
                { value: 'decrease', label: t('stock.decrease') },
              ]} />
            )} />
          )}
          <SimpleGrid cols={{ base: 1, sm: type === 'receipt' ? 3 : 2 }}>
            <Controller control={control} name="quantity" render={({ field }) => (
              <NumberInput label={t('common.quantity')} withAsterisk min={0} decimalScale={3} thousandSeparator=" " decimalSeparator=","
                value={field.value} onChange={(v) => field.onChange(String(v))} error={errors.quantity?.message} />
            )} />
            {type === 'receipt' && (
              <Controller control={control} name="unit_price" render={({ field }) => (
                <NumberInput label={t('stock.unitPrice')} min={0} decimalScale={2} thousandSeparator=" " decimalSeparator=","
                  value={field.value} onChange={(v) => field.onChange(String(v))} error={errors.unit_price?.message} />
              )} />
            )}
            <TextInput label={t('stock.documentNumber')} placeholder={t('stock.documentPlaceholder')} {...register('document_number')} error={errors.document_number?.message} />
          </SimpleGrid>
          <Textarea label={type === 'receipt' ? t('common.comment') : t('stock.reason')} withAsterisk={type !== 'receipt'} autosize minRows={2} {...register('comment')} error={errors.comment?.message} />
          <Group justify="flex-end">
            <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
            <Button type="submit" loading={save.isPending} color={type === 'issue' || (type === 'adjustment' && watch('direction') === 'decrease') ? 'red' : undefined}>{t('common.save')}</Button>
          </Group>
        </Stack>
      </form>
    </Modal>
  );
}
