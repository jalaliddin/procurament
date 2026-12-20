import { useMemo, useState } from 'react';
import { Select, type SelectProps } from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import { useList } from '@/api/crud';
import type { CatalogItem } from '@/types/api';

type Ref = { id: number; code: string | null; name: string };
const label = (i: Ref) => (i.code ? `${i.code} — ${i.name}` : i.name);

/** Katalogdan server qidiruvi bilan tanlash (kod yoki nom bo‘yicha). */
export function CatalogItemSelect({ value, onChange, onItem, initial, ...props }: Omit<SelectProps, 'data' | 'value' | 'onChange'> & {
  value: number | null;
  onChange: (id: number | null) => void;
  onItem?: (item: CatalogItem | null) => void;
  initial?: Ref | null;
}) {
  const [search, setSearch] = useState('');
  const [selected, setSelected] = useState<Ref | null>(initial ?? null);
  // Tanlangandan keyin qidiruv maydonida tanlangan nom turadi — uni qidiruv deb hisoblamaymiz
  const term = selected && search === label(selected) ? '' : search;
  const [debounced] = useDebouncedValue(term, 300);
  const query = useList<CatalogItem>('catalog-items', '/catalog-items', { search: debounced || undefined, per_page: 20, filter: { is_active: '1' } });
  const items = useMemo(() => query.data?.data ?? [], [query.data]);

  const data = useMemo(() => {
    const options = items.map((i) => ({ value: String(i.id), label: label(i) }));
    if (selected && value === selected.id && !options.some((o) => o.value === String(selected.id))) {
      options.unshift({ value: String(selected.id), label: label(selected) });
    }
    return options;
  }, [items, selected, value]);

  return (
    <Select
      {...props}
      searchable
      clearable
      filter={({ options }) => options}
      data={data}
      value={value ? String(value) : null}
      onSearchChange={setSearch}
      onChange={(v) => {
        const item = items.find((i) => String(i.id) === v) ?? null;
        setSelected(item ? { id: item.id, code: item.code, name: item.name } : v ? selected : null);
        onChange(v ? Number(v) : null);
        onItem?.(item);
      }}
      nothingFoundMessage={query.isFetching ? '…' : undefined}
    />
  );
}
