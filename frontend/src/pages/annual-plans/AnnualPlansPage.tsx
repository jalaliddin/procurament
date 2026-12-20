import { useState } from 'react';
import { Button, Group, Modal, NumberInput, Select, Stack, Text, TextInput } from '@mantine/core';
import { IconPlus } from '@tabler/icons-react';
import { useNavigate } from 'react-router';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import dayjs from 'dayjs';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { StatusBadge } from '@/components/StatusBadge';
import { useCrud, useList } from '@/api/crud';
import { toOptions, useLookups } from '@/api/lookups';
import { useAuth } from '@/auth/AuthProvider';
import { notifySuccess } from '@/components/notify';
import { applyServerErrors } from '@/lib/forms';
import { formatDateTime, formatMoney } from '@/lib/format';
import type { AnnualPlan } from '@/types/api';

const currentYear = dayjs().year();
const yearOptions = Array.from({ length: 6 }, (_, i) => String(currentYear + 1 - i));

export function AnnualPlansPage() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const navigate = useNavigate();
  const { data: lookups } = useLookups();
  const table = useTableState({ column: 'year', direction: 'desc' });
  const query = useList<AnnualPlan>('annual-plans', '/annual-plans', table.params);
  const [creating, setCreating] = useState(false);
  const wide = can('scope.all') || can('scope.organization');

  return (
    <>
      <PageHeader title={t('plans.title')} description={t('plans.description')}
        actions={can('annual_plans.create') && <Button leftSection={<IconPlus size={16} />} onClick={() => setCreating(true)}>{t('plans.create')}</Button>} />
      <ServerTable<AnnualPlan>
        table={table}
        query={query}
        columnsKey="annual-plans-table"
        searchPlaceholder={t('plans.search')}
        onRowClick={(p) => navigate(`/annual-plans/${p.id}`)}
        emptyTitle={t('plans.empty')}
        emptyDescription={can('annual_plans.create') ? t('plans.emptyHint') : undefined}
        emptyAction={can('annual_plans.create') ? <Button variant="light" onClick={() => setCreating(true)}>{t('plans.create')}</Button> : undefined}
        toolbar={
          <>
            <Select placeholder={t('plans.year')} data={yearOptions} value={(table.filters.year as string) ?? null} onChange={(v) => table.setFilter('year', v)} clearable allowDeselect w={110} />
            <Select placeholder={t('common.status')} data={lookups?.annual_plan_statuses ?? []} value={(table.filters.status as string) ?? null} onChange={(v) => table.setFilter('status', v)} clearable allowDeselect w={190} />
            {wide && (
              <>
                <Select placeholder={t('common.organization')} data={toOptions(lookups?.organizations)} value={(table.filters.organization_id as string) ?? null}
                  onChange={(v) => { table.setFilter('organization_id', v); table.setFilter('department_id', null); }} searchable clearable allowDeselect w={220} />
                <Select placeholder={t('common.department')} searchable clearable allowDeselect w={220}
                  data={toOptions(lookups?.departments.filter((d) => !table.filters.organization_id || String(d.organization_id) === table.filters.organization_id))}
                  value={(table.filters.department_id as string) ?? null} onChange={(v) => table.setFilter('department_id', v)} />
              </>
            )}
          </>
        }
        columns={[
          { accessor: 'year', title: t('plans.year'), sortable: true, width: 80 },
          { accessor: 'title', title: t('plans.planTitle'), sortable: true, render: (p) => (
            <Stack gap={0}>
              <Text size="sm" fw={500}>{p.title}</Text>
              <Text size="xs" c="dimmed">{p.department?.name} · {p.organization?.name}</Text>
            </Stack>
          ) },
          { accessor: 'status', title: t('common.status'), sortable: true, render: (p) => <StatusBadge label={p.status_label} color={p.status_color} /> },
          { accessor: 'version', title: t('plans.version'), toggleable: true, render: (p) => (p.version ? `v${p.version}` : '—') },
          { accessor: 'items_count', title: t('plans.itemsCount'), toggleable: true, textAlign: 'right' },
          { accessor: 'total_amount', title: t('plans.total'), sortable: true, textAlign: 'right', render: (p) => <Text size="sm" fw={500} style={{ whiteSpace: 'nowrap' }}>{formatMoney(p.total_amount, p.currency)}</Text> },
          { accessor: 'approved_total_amount', title: t('plans.approvedTotal'), toggleable: true, textAlign: 'right', render: (p) => (p.approved_total_amount ? formatMoney(p.approved_total_amount, p.currency) : '—') },
          { accessor: 'updated_at', title: t('common.updatedAt'), sortable: true, toggleable: true, render: (p) => formatDateTime(p.updated_at) },
        ]}
      />
      {creating && <CreatePlanModal onClose={() => setCreating(false)} onCreated={(p) => navigate(`/annual-plans/${p.id}`)} />}
    </>
  );
}

function CreatePlanModal({ onClose, onCreated }: { onClose: () => void; onCreated: (p: AnnualPlan) => void }) {
  const { t } = useTranslation();
  const { user, can } = useAuth();
  const { data: lookups } = useLookups();
  const crud = useCrud<AnnualPlan, Record<string, unknown>>('/annual-plans', ['annual-plans']);
  const wide = can('scope.all') || can('scope.organization');

  const schema = z.object({
    year: z.number({ error: t('common.required') }).int().min(2000).max(2100),
    department_id: z.string({ error: t('common.required') }).min(1, t('common.required')),
    title: z.string().max(255).optional(),
  });
  type Form = z.infer<typeof schema>;
  const { control, register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Form>({
    resolver: zodResolver(schema),
    defaultValues: { year: dayjs().month() >= 8 ? currentYear + 1 : currentYear, department_id: user?.department_id ? String(user.department_id) : '', title: '' },
  });

  const submit = handleSubmit(async (values) => {
    try {
      const plan = await crud.create.mutateAsync({ year: values.year, department_id: Number(values.department_id), title: values.title || null });
      notifySuccess(t('plans.created'));
      onCreated(plan);
    } catch (e) {
      applyServerErrors(e, setError, ['year', 'department_id', 'title']);
    }
  });

  const departments = (lookups?.departments ?? []).map((d) => ({
    value: String(d.id),
    label: `${d.name} — ${lookups?.organizations.find((o) => o.id === d.organization_id)?.short_name ?? lookups?.organizations.find((o) => o.id === d.organization_id)?.name ?? ''}`,
  }));

  return (
    <Modal opened onClose={onClose} title={t('plans.create')} centered>
      <form onSubmit={submit} noValidate>
        <Stack>
          <Controller control={control} name="year" render={({ field }) => (
            <NumberInput label={t('plans.year')} withAsterisk min={2000} max={2100} value={field.value} onChange={(v) => field.onChange(Number(v))} error={errors.year?.message} />
          )} />
          <Controller control={control} name="department_id" render={({ field }) => (
            <Select label={t('common.department')} withAsterisk searchable data={departments} value={field.value || null} onChange={(v) => field.onChange(v ?? '')}
              disabled={!wide && !!user?.department_id} error={errors.department_id?.message} />
          )} />
          <TextInput label={t('plans.planTitle')} placeholder={t('plans.titlePlaceholder')} {...register('title')} error={errors.title?.message} />
          <Group justify="flex-end">
            <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
            <Button type="submit" loading={isSubmitting}>{t('common.create')}</Button>
          </Group>
        </Stack>
      </form>
    </Modal>
  );
}
