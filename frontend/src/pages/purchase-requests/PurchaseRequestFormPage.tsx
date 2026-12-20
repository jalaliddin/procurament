import { useEffect, useMemo } from 'react';
import { ActionIcon, Alert, Badge, Button, Group, NumberInput, Paper, Select, SimpleGrid, Stack, Table, Text, TextInput, Textarea, Tooltip } from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { useDebouncedValue } from '@mantine/hooks';
import { IconAlertTriangle, IconPlus, IconTrash } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Controller, useFieldArray, useForm, useWatch } from 'react-hook-form';
import { useNavigate, useParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { useList } from '@/api/crud';
import { PageHeader } from '@/components/PageHeader';
import { PlanItemSelect, type PlanItemRef } from '@/components/PlanItemSelect';
import { ErrorState, ForbiddenState, NotFoundState, PageLoader } from '@/components/states';
import { notifySuccess } from '@/components/notify';
import { applyServerErrors } from '@/lib/forms';
import { formatMoney, formatQty, multiplyToString, todayTashkent, toApiDate } from '@/lib/format';
import type { AnnualPlan, LimitResult, PurchaseRequest } from '@/types/api';

interface ItemRow {
  id?: number;
  annual_plan_item_id: number | null;
  quantity: string;
  unit_price: string;
  specifications: string;
  comment: string;
  /** faqat UI uchun: tanlangan band ma’lumoti */
  plan?: PlanItemRef & { unit?: { short_name: string } };
  reserved?: string;
}

interface FormValues {
  annual_plan_id: number | null;
  title: string;
  justification: string;
  needed_by: string | null;
  items: ItemRow[];
}

const emptyRow = (): ItemRow => ({ annual_plan_item_id: null, quantity: '', unit_price: '', specifications: '', comment: '' });

export function PurchaseRequestFormPage() {
  const { id } = useParams();
  const editing = !!id;
  const query = useQuery({
    queryKey: ['purchase-request', id],
    queryFn: async () => (await api.get<{ data: PurchaseRequest }>(`/purchase-requests/${id}`)).data.data,
    enabled: editing,
  });

  if (!editing) return <RequestForm />;
  if (query.isLoading) return <PageLoader />;
  if (query.isError) {
    const status = toApiError(query.error).status;
    return status === 403 ? <ForbiddenState /> : status === 404 ? <NotFoundState /> : <ErrorState onRetry={() => void query.refetch()} />;
  }
  if (!query.data?.can?.update) return <ForbiddenState />;

  return <RequestForm request={query.data} />;
}

function RequestForm({ request }: { request?: PurchaseRequest }) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const plans = useList<AnnualPlan>('annual-plans', '/annual-plans', { per_page: 100, filter: { usable: 1 }, sort: '-year' });

  const { control, register, handleSubmit, setValue, setError, formState: { errors } } = useForm<FormValues>({
    defaultValues: request ? {
      annual_plan_id: request.annual_plan_id,
      title: request.title,
      justification: request.justification,
      needed_by: request.needed_by,
      items: (request.items ?? []).map((i) => ({
        id: i.id,
        annual_plan_item_id: i.annual_plan_item_id,
        quantity: i.quantity,
        unit_price: i.unit_price,
        specifications: i.specifications ?? '',
        comment: i.comment ?? '',
        plan: i.plan_item ? { id: i.plan_item.id, line_no: i.plan_item.line_no, name: i.plan_item.name, unit: i.unit } : undefined,
        reserved: i.reserved_quantity,
      })),
    } : { annual_plan_id: null, title: '', justification: '', needed_by: null, items: [emptyRow()] },
  });
  const { fields, append, remove } = useFieldArray({ control, name: 'items' });
  const planId = useWatch({ control, name: 'annual_plan_id' });
  const items = useWatch({ control, name: 'items' });

  // Plan bittagina bo‘lsa — avtomatik tanlanadi
  const planOptions = useMemo(() => plans.data?.data ?? [], [plans.data]);
  useEffect(() => {
    if (!request && !planId && planOptions.length === 1) setValue('annual_plan_id', planOptions[0].id);
  }, [planOptions, planId, request, setValue]);

  // Jonli limit tekshiruvi (bloklamasdan)
  const limitPayload = useMemo(() => JSON.stringify({
    annual_plan_id: planId,
    purchase_request_id: request?.id ?? null,
    items: (items ?? []).filter((i) => i.annual_plan_item_id && Number(i.quantity) > 0)
      .map((i) => ({ annual_plan_item_id: i.annual_plan_item_id, quantity: String(i.quantity), unit_price: i.unit_price ? String(i.unit_price) : null })),
  }), [planId, items, request?.id]);
  const [debouncedPayload] = useDebouncedValue(limitPayload, 500);
  const limits = useQuery({
    queryKey: ['request-limits', debouncedPayload],
    queryFn: async () => (await api.post<{ data: LimitResult }>('/purchase-requests/check-limits', JSON.parse(debouncedPayload))).data.data,
    enabled: !!planId && (JSON.parse(debouncedPayload).items as unknown[]).length > 0,
  });
  const limitByItem = new Map((limits.data?.items ?? []).map((l) => [l.annual_plan_item_id, l]));

  const total = (items ?? []).reduce((sum, i) => sum + Number(multiplyToString(i.quantity || 0, i.unit_price || 0)), 0);
  const selectedIds = (items ?? []).map((i) => i.annual_plan_item_id).filter((v): v is number => !!v);

  const save = useMutation({
    mutationFn: async (values: FormValues) => {
      const payload = {
        ...(request ? {} : { annual_plan_id: values.annual_plan_id }),
        title: values.title,
        justification: values.justification,
        needed_by: values.needed_by || null,
        items: values.items.map((i) => ({
          ...(i.id ? { id: i.id } : {}),
          annual_plan_item_id: i.annual_plan_item_id,
          quantity: String(i.quantity),
          unit_price: i.unit_price ? String(i.unit_price) : null,
          specifications: i.specifications || null,
          comment: i.comment || null,
        })),
      };
      return request
        ? (await api.put<{ data: PurchaseRequest }>(`/purchase-requests/${request.id}`, payload)).data.data
        : (await api.post<{ data: PurchaseRequest }>('/purchase-requests', payload)).data.data;
    },
    onSuccess: (saved) => {
      notifySuccess(t('common.saved'));
      void qc.invalidateQueries({ queryKey: ['purchase-requests'] });
      void qc.invalidateQueries({ queryKey: ['purchase-request', String(saved.id)] });
      navigate(`/purchase-requests/${saved.id}`);
    },
    onError: (e) => applyServerErrors(e, setError, ['annual_plan_id', 'title', 'justification', 'needed_by', 'items']),
  });

  const plan = planOptions.find((p) => p.id === planId);

  return (
    <form onSubmit={handleSubmit((v) => save.mutate(v))} noValidate>
      <PageHeader
        title={request ? t('requests.editTitle', { number: request.number }) : t('requests.create')}
        breadcrumbs={[{ label: t('requests.title'), to: '/purchase-requests' }, ...(request ? [{ label: request.number, to: `/purchase-requests/${request.id}` }] : []), { label: request ? t('common.edit') : t('common.new') }]}
        actions={
          <Group gap="xs">
            <Button variant="default" onClick={() => navigate(request ? `/purchase-requests/${request.id}` : '/purchase-requests')}>{t('common.cancel')}</Button>
            <Button type="submit" loading={save.isPending}>{t('requests.saveDraft')}</Button>
          </Group>
        }
      />

      <Paper p="md" mb="md">
        <SimpleGrid cols={{ base: 1, md: 2 }} spacing="md">
          <Controller control={control} name="annual_plan_id" rules={{ required: t('common.required') }} render={({ field }) => (
            <Select label={t('requests.plan')} withAsterisk disabled={!!request} placeholder={plans.isLoading ? '…' : t('requests.planPlaceholder')}
              data={planOptions.map((p) => ({ value: String(p.id), label: `${p.year} · ${p.department?.name ?? ''} — ${p.title} (v${p.version})` }))}
              value={field.value ? String(field.value) : null}
              onChange={(v) => { field.onChange(v ? Number(v) : null); setValue('items', [emptyRow()]); }}
              error={errors.annual_plan_id?.message}
              nothingFoundMessage={t('requests.noUsablePlans')} />
          )} />
          <TextInput label={t('requests.titleField')} withAsterisk {...register('title', { required: t('common.required') })} error={errors.title?.message} maxLength={255} />
          <Textarea label={t('requests.justification')} withAsterisk autosize minRows={2} {...register('justification', { required: t('common.required') })} error={errors.justification?.message} />
          <Controller control={control} name="needed_by" render={({ field }) => (
            <DateInput label={t('requests.neededBy')} valueFormat="DD.MM.YYYY" clearable minDate={todayTashkent()}
              value={field.value} onChange={(v) => field.onChange(toApiDate(v))} error={errors.needed_by?.message} />
          )} />
        </SimpleGrid>
        {!plans.isLoading && !planOptions.length && <Alert color="yellow" mt="md">{t('requests.noUsablePlansHint')}</Alert>}
      </Paper>

      <Paper p="md">
        <Group justify="space-between" mb="sm">
          <Text fw={600}>{t('common.items')}</Text>
          <Group gap="lg">
            {limits.data?.exceeds && <Badge color="orange" variant="light" leftSection={<IconAlertTriangle size={12} />}>{t('requests.exceedsLimit')}</Badge>}
            <Text size="sm">{t('requests.total')}: <b>{formatMoney(total.toFixed(2), plan?.currency ?? 'UZS')}</b></Text>
          </Group>
        </Group>
        {typeof errors.items?.message === 'string' && <Alert color="red" mb="sm">{errors.items.message}</Alert>}
        {errors.items?.root?.message && <Alert color="red" mb="sm">{errors.items.root.message}</Alert>}
        <Table.ScrollContainer minWidth={1000}>
          <Table verticalSpacing="xs" withRowBorders>
            <Table.Thead>
              <Table.Tr>
                <Table.Th w={320}>{t('requests.planItem')}</Table.Th>
                <Table.Th w={130}>{t('common.quantity')}</Table.Th>
                <Table.Th w={160}>{t('requests.unitPrice')}</Table.Th>
                <Table.Th w={150} ta="right">{t('common.amount')}</Table.Th>
                <Table.Th w={170}>{t('requests.limitLeft')}</Table.Th>
                <Table.Th>{t('requests.specifications')}</Table.Th>
                <Table.Th w={40} />
              </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
              {fields.map((field, index) => {
                const row = items?.[index];
                const limit = row?.annual_plan_item_id ? limitByItem.get(row.annual_plan_item_id) : undefined;
                const rowErrors = errors.items?.[index];
                return (
                  <Table.Tr key={field.id}>
                    <Table.Td>
                      {planId ? (
                        <Controller control={control} name={`items.${index}.annual_plan_item_id`} rules={{ required: t('common.required') }} render={({ field: f }) => (
                          <PlanItemSelect planId={planId} value={f.value} initial={row?.plan ?? null} excludeIds={selectedIds}
                            placeholder={t('requests.planItemPlaceholder')} error={rowErrors?.annual_plan_item_id?.message}
                            disabled={!!row?.reserved && Number(row.reserved) > 0}
                            onChange={(item) => {
                              f.onChange(item?.id ?? null);
                              setValue(`items.${index}.plan`, item ? { id: item.id, line_no: item.line_no, name: item.name, unit: item.unit } : undefined);
                              if (item) {
                                setValue(`items.${index}.unit_price`, item.approved_unit_price ?? item.unit_price);
                                if (!row?.specifications) setValue(`items.${index}.specifications`, item.specifications ?? '');
                              }
                            }} />
                        )} />
                      ) : <Text size="sm" c="dimmed">{t('requests.selectPlanFirst')}</Text>}
                    </Table.Td>
                    <Table.Td>
                      <Controller control={control} name={`items.${index}.quantity`} rules={{ required: t('common.required'), validate: (v) => Number(v) > 0 || t('items.qtyPositive') }} render={({ field: f }) => (
                        <NumberInput min={0} decimalScale={3} decimalSeparator="," thousandSeparator=" " hideControls
                          rightSection={<Text size="xs" c="dimmed">{row?.plan?.unit?.short_name}</Text>}
                          value={f.value} onChange={(v) => f.onChange(String(v))} error={rowErrors?.quantity?.message} />
                      )} />
                      {row?.reserved && Number(row.reserved) > 0 && <Text size="xs" c="blue">{t('requests.reservedShort', { qty: formatQty(row.reserved) })}</Text>}
                    </Table.Td>
                    <Table.Td>
                      <Controller control={control} name={`items.${index}.unit_price`} render={({ field: f }) => (
                        <NumberInput min={0} decimalScale={2} decimalSeparator="," thousandSeparator=" " hideControls
                          value={f.value} onChange={(v) => f.onChange(String(v))} error={rowErrors?.unit_price?.message} />
                      )} />
                    </Table.Td>
                    <Table.Td ta="right"><Text size="sm" fw={500}>{formatMoney(multiplyToString(row?.quantity || 0, row?.unit_price || 0), plan?.currency ?? 'UZS', false)}</Text></Table.Td>
                    <Table.Td>
                      {limit ? (
                        <Stack gap={0}>
                          <Text size="xs" c={limit.quantity_exceeded ? 'red' : undefined}>{t('requests.qtyLeft', { qty: formatQty(limit.remaining_quantity) })}</Text>
                          <Text size="xs" c={limit.amount_exceeded ? 'red' : 'dimmed'}>{formatMoney(limit.remaining_amount, plan?.currency ?? 'UZS', false)}</Text>
                        </Stack>
                      ) : <Text size="xs" c="dimmed">—</Text>}
                    </Table.Td>
                    <Table.Td>
                      <Textarea autosize minRows={1} maxRows={4} placeholder={t('requests.specificationsPlaceholder')} {...register(`items.${index}.specifications`)} />
                    </Table.Td>
                    <Table.Td>
                      <Tooltip label={t('common.delete')}>
                        <ActionIcon variant="subtle" color="red" aria-label={t('common.delete')} disabled={fields.length === 1 || (!!row?.reserved && Number(row.reserved) > 0)} onClick={() => remove(index)}>
                          <IconTrash size={16} />
                        </ActionIcon>
                      </Tooltip>
                    </Table.Td>
                  </Table.Tr>
                );
              })}
            </Table.Tbody>
          </Table>
        </Table.ScrollContainer>
        <Group justify="space-between" mt="sm">
          <Button variant="light" leftSection={<IconPlus size={16} />} onClick={() => append(emptyRow())} disabled={!planId}>{t('requests.addItem')}</Button>
          {limits.data?.exceeds && <Text size="sm" c="orange.8">{t('requests.exceedsHint')}</Text>}
        </Group>
      </Paper>
    </form>
  );
}
