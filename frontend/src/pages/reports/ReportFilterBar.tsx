import { Button, Group, MultiSelect, Select } from '@mantine/core';
import { DatePickerInput } from '@mantine/dates';
import { IconFilterOff } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { useLookups } from '@/api/lookups';
import { toApiDate } from '@/lib/format';
import type { Lookups, ReportFilterKey } from '@/types/api';

export interface ReportFilterValues {
  /** 'all' — barcha yillar */
  year: string;
  organization_id: string | null;
  department_id: string | null;
  category_id: string | null;
  status: string[];
  assignment_status: string[];
  ssc_organization_id: string | null;
  warehouse_id: string | null;
  date_from: string | null;
  date_to: string | null;
}

export function currentYear(): number {
  return Number(new Intl.DateTimeFormat('en', { timeZone: 'Asia/Tashkent', year: 'numeric' }).format(new Date()));
}

export function defaultFilters(): ReportFilterValues {
  return {
    year: String(currentYear()), organization_id: null, department_id: null, category_id: null, status: [], assignment_status: [],
    ssc_organization_id: null, warehouse_id: null, date_from: null, date_to: null,
  };
}

/** Har bir filtr boshqaradigan qiymat maydonlari. */
const FIELD_VALUES: Record<ReportFilterKey, (keyof ReportFilterValues)[]> = {
  year: ['year'], date_range: ['date_from', 'date_to'], organization: ['organization_id'], department: ['department_id'],
  category: ['category_id'], status: ['status'], assignment_status: ['assignment_status'],
  ssc_organization: ['ssc_organization_id'], warehouse: ['warehouse_id'],
};

/** Faqat berilgan filtrlarni standart holatga qaytaradi (bir sahifada bir nechta panel bo‘lsa, boshqalariga tegmaydi). */
export function resetFilters(value: ReportFilterValues, fields: ReportFilterKey[]): ReportFilterValues {
  const defaults = defaultFilters();
  const keys = fields.flatMap((f) => FIELD_VALUES[f]);
  return { ...value, ...Object.fromEntries(keys.map((k) => [k, defaults[k]])) };
}

/** API parametrlari: `year=` (bo‘sh) — barcha yillar; berilmagan filtrlar yuborilmaydi. */
export function toReportParams(v: ReportFilterValues, fields: ReportFilterKey[]): Record<string, string> {
  const has = (k: ReportFilterKey) => fields.includes(k);
  const params: Record<string, string> = {};
  if (has('year')) params.year = v.year === 'all' ? '' : v.year;
  if (has('organization') && v.organization_id) params.organization_id = v.organization_id;
  if (has('department') && v.department_id) params.department_id = v.department_id;
  if (has('category') && v.category_id) params.category_id = v.category_id;
  if (has('status') && v.status.length) params.status = v.status.join(',');
  if (has('assignment_status') && v.assignment_status.length) params.assignment_status = v.assignment_status.join(',');
  if (has('ssc_organization') && v.ssc_organization_id) params.ssc_organization_id = v.ssc_organization_id;
  if (has('warehouse') && v.warehouse_id) params.warehouse_id = v.warehouse_id;
  if (has('date_range') && v.date_from) params.date_from = v.date_from;
  if (has('date_range') && v.date_to) params.date_to = v.date_to;
  return params;
}

function categoryOptions(categories: Lookups['categories'] | undefined) {
  const list = categories ?? [];
  const byId = new Map(list.map((c) => [c.id, c]));
  const path = (id: number): string => {
    const names: string[] = [];
    let cur = byId.get(id);
    let guard = 0;
    while (cur && guard++ < 10) {
      names.unshift(cur.name);
      cur = cur.parent_id ? byId.get(cur.parent_id) : undefined;
    }
    return names.join(' / ');
  };
  return list.map((c) => ({ value: String(c.id), label: path(c.id) })).sort((a, b) => a.label.localeCompare(b.label));
}

export function ReportFilterBar({ value, onChange, fields }: {
  value: ReportFilterValues;
  onChange: (v: ReportFilterValues) => void;
  fields: ReportFilterKey[];
}) {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const has = (k: ReportFilterKey) => fields.includes(k);
  const set = (patch: Partial<ReportFilterValues>) => onChange({ ...value, ...patch });

  const year = currentYear();
  const years = [{ value: 'all', label: t('reports.allYears') }, ...Array.from({ length: 7 }, (_, i) => String(year + 1 - i)).map((y) => ({ value: y, label: y }))];
  const departments = (lookups?.departments ?? []).filter((d) => !value.organization_id || String(d.organization_id) === value.organization_id);
  const changed = JSON.stringify(toReportParams(value, fields)) !== JSON.stringify(toReportParams(defaultFilters(), fields));

  return (
    <Group gap="sm" wrap="wrap" align="flex-end">
      {has('year') && (
        <Select label={t('common.year')} data={years} value={value.year} onChange={(v) => set({ year: v ?? String(year) })} w={130} />
      )}
      {has('date_range') && (
        <DatePickerInput type="range" label={t('reports.period')} placeholder={t('reports.periodPlaceholder')} valueFormat="DD.MM.YYYY" clearable w={230}
          value={[value.date_from, value.date_to]}
          onChange={([from, to]) => set({ date_from: toApiDate(from), date_to: toApiDate(to) })} />
      )}
      {has('organization') && (
        <Select label={t('common.organization')} placeholder={t('common.all')} searchable clearable allowDeselect w={220}
          data={(lookups?.organizations ?? []).map((o) => ({ value: String(o.id), label: o.short_name || o.name }))}
          value={value.organization_id} onChange={(v) => set({ organization_id: v, department_id: null })} />
      )}
      {has('department') && (
        <Select label={t('common.department')} placeholder={t('common.all')} searchable clearable allowDeselect w={200}
          data={departments.map((d) => ({ value: String(d.id), label: d.name }))}
          value={value.department_id} onChange={(v) => set({ department_id: v })} />
      )}
      {has('category') && (
        <Select label={t('common.category')} placeholder={t('common.all')} searchable clearable allowDeselect w={220}
          data={categoryOptions(lookups?.categories)} value={value.category_id} onChange={(v) => set({ category_id: v })} />
      )}
      {has('status') && (
        <MultiSelect label={t('common.status')} placeholder={value.status.length ? undefined : t('common.all')} clearable w={240} maxDropdownHeight={320}
          data={(lookups?.request_statuses ?? []).filter((s) => s.value !== 'draft').map((s) => ({ value: s.value, label: s.name }))}
          value={value.status} onChange={(v) => set({ status: v })} />
      )}
      {has('ssc_organization') && (
        <Select label={t('reports.ssc')} placeholder={t('common.all')} clearable allowDeselect w={200}
          data={(lookups?.organizations ?? []).filter((o) => o.type === 'ssc').map((o) => ({ value: String(o.id), label: o.short_name || o.name }))}
          value={value.ssc_organization_id} onChange={(v) => set({ ssc_organization_id: v })} />
      )}
      {has('assignment_status') && (
        <MultiSelect label={t('reports.assignmentStatus')} placeholder={value.assignment_status.length ? undefined : t('common.all')} clearable w={220}
          data={lookups?.assignment_statuses ?? []} value={value.assignment_status} onChange={(v) => set({ assignment_status: v })} />
      )}
      {has('warehouse') && (
        <Select label={t('reports.warehouse')} placeholder={t('common.all')} searchable clearable allowDeselect w={200}
          data={(lookups?.warehouses ?? []).map((w) => ({ value: String(w.id), label: w.name }))}
          value={value.warehouse_id} onChange={(v) => set({ warehouse_id: v })} />
      )}
      {changed && (
        <Button variant="subtle" color="gray" leftSection={<IconFilterOff size={16} />} onClick={() => onChange(resetFilters(value, fields))}>
          {t('common.reset')}
        </Button>
      )}
    </Group>
  );
}
