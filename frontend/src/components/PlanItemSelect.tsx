import { useMemo, useState } from 'react';
import { Group, Select, Text, type SelectProps } from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import { useList } from '@/api/crud';
import { formatQty } from '@/lib/format';
import type { AnnualPlanItem } from '@/types/api';

export type PlanItemRef = Pick<AnnualPlanItem, 'id' | 'line_no' | 'name'> & Partial<AnnualPlanItem>;
const label = (i: PlanItemRef) => `${i.line_no}. ${i.name}`;

/** Yillik talabnomaning tasdiqlangan bandlaridan server qidiruvi bilan tanlash (qolgan limit bilan). */
export function PlanItemSelect({ planId, value, onChange, initial, excludeIds = [], ...props }: Omit<SelectProps, 'data' | 'value' | 'onChange'> & {
  planId: number;
  value: number | null;
  onChange: (item: AnnualPlanItem | null) => void;
  initial?: PlanItemRef | null;
  excludeIds?: number[];
}) {
  const [search, setSearch] = useState('');
  const [selected, setSelected] = useState<PlanItemRef | null>(initial ?? null);
  const term = selected && search === label(selected) ? '' : search;
  const [debounced] = useDebouncedValue(term, 300);
  const query = useList<AnnualPlanItem>('annual-plan-items', `/annual-plans/${planId}/items`, {
    search: debounced || undefined, per_page: 30, sort: 'line_no', filter: { approved: 1 },
  });
  const items = useMemo(() => query.data?.data ?? [], [query.data]);

  const data = useMemo(() => {
    const options = items
      .filter((i) => i.id === value || !excludeIds.includes(i.id))
      .map((i) => ({ value: String(i.id), label: label(i) }));
    if (selected && value === selected.id && !options.some((o) => o.value === String(selected.id))) {
      options.unshift({ value: String(selected.id), label: label(selected) });
    }
    return options;
  }, [items, selected, value, excludeIds]);

  return (
    <Select
      {...props}
      searchable
      filter={({ options }) => options}
      data={data}
      value={value ? String(value) : null}
      onSearchChange={setSearch}
      renderOption={({ option }) => {
        const item = items.find((i) => String(i.id) === option.value);
        return (
          <Group justify="space-between" wrap="nowrap" w="100%" gap="xs">
            <Text size="sm" lineClamp={1}>{option.label}</Text>
            {item?.remaining_quantity != null && (
              <Text size="xs" c={Number(item.remaining_quantity) > 0 ? 'dimmed' : 'red'} style={{ whiteSpace: 'nowrap' }}>
                {formatQty(item.remaining_quantity)} {item.unit?.short_name}
              </Text>
            )}
          </Group>
        );
      }}
      onChange={(v) => {
        const item = items.find((i) => String(i.id) === v) ?? null;
        setSelected(item ?? (v ? selected : null));
        onChange(item);
      }}
      nothingFoundMessage={query.isFetching ? '…' : undefined}
    />
  );
}
