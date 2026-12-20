import { useMemo, useState, type ReactNode } from 'react';
import { ActionIcon, Checkbox, Group, Menu, Paper, Stack, TextInput, Tooltip } from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import { IconColumns, IconSearch } from '@tabler/icons-react';
import { DataTable, useDataTableColumns, type DataTableColumn, type DataTableSortStatus } from 'mantine-datatable';
import { useTranslation } from 'react-i18next';
import type { Paginated } from '@/types/api';
import { EmptyState, ErrorState } from './states';

export interface TableState {
  page: number;
  perPage: number;
  sortStatus: DataTableSortStatus<any>;
  search: string;
  filters: Record<string, unknown>;
}

/** Server tomonidagi pagination/sort/search/filter holati. */
export function useTableState(defaultSort: { column: string; direction: 'asc' | 'desc' } = { column: 'id', direction: 'desc' }, initialFilters: Record<string, unknown> = {}) {
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(20);
  const [sortStatus, setSortStatus] = useState<DataTableSortStatus<any>>({ columnAccessor: defaultSort.column, direction: defaultSort.direction });
  const [search, setSearchRaw] = useState('');
  const [debouncedSearch] = useDebouncedValue(search, 350);
  const [filters, setFiltersRaw] = useState<Record<string, unknown>>(initialFilters);

  const params = useMemo(
    () => ({
      page,
      per_page: perPage,
      search: debouncedSearch || undefined,
      sort: sortStatus.columnAccessor ? `${sortStatus.direction === 'desc' ? '-' : ''}${String(sortStatus.columnAccessor)}` : undefined,
      filter: filters,
    }),
    [page, perPage, debouncedSearch, sortStatus, filters],
  );

  return {
    page,
    perPage,
    sortStatus,
    search,
    filters,
    params,
    setPage,
    setPerPage: (n: number) => {
      setPerPage(n);
      setPage(1);
    },
    setSortStatus: (s: DataTableSortStatus<any>) => {
      setSortStatus(s);
      setPage(1);
    },
    setSearch: (s: string) => {
      setSearchRaw(s);
      setPage(1);
    },
    setFilter: (key: string, value: unknown) => {
      setFiltersRaw((f) => ({ ...f, [key]: value }));
      setPage(1);
    },
    resetFilters: () => {
      setFiltersRaw(initialFilters);
      setSearchRaw('');
      setPage(1);
    },
  };
}

export type TableStateApi = ReturnType<typeof useTableState>;

interface ServerTableProps<T> {
  table: TableStateApi;
  query: { data?: Paginated<T>; isLoading: boolean; isFetching: boolean; isError: boolean; error?: unknown; refetch: () => unknown };
  columns: DataTableColumn<T>[];
  columnsKey?: string;
  toolbar?: ReactNode;
  searchPlaceholder?: string;
  withSearch?: boolean;
  emptyTitle?: string;
  emptyDescription?: string;
  emptyAction?: ReactNode;
  onRowClick?: (record: T) => void;
  rowColor?: (record: T) => string | undefined;
  idAccessor?: string;
  minHeight?: number;
}

export function ServerTable<T>({
  table, query, columns, columnsKey, toolbar, searchPlaceholder, withSearch = true,
  emptyTitle, emptyDescription, emptyAction, onRowClick, rowColor, idAccessor = 'id', minHeight = 260,
}: ServerTableProps<T>) {
  const { t } = useTranslation();
  const { effectiveColumns, columnsToggle, setColumnsToggle, resetColumnsToggle } = useDataTableColumns<T>({ key: columnsKey, columns });

  return (
    <Paper p={0} style={{ overflow: 'hidden' }}>
      {(withSearch || toolbar || columnsKey) && (
        <Group justify="space-between" p="sm" gap="sm" wrap="wrap" style={{ borderBottom: '1px solid var(--mantine-color-gray-3)' }}>
          <Group gap="sm" wrap="wrap" style={{ flex: 1 }}>
            {withSearch && (
              <TextInput
                leftSection={<IconSearch size={16} />}
                placeholder={searchPlaceholder ?? t('common.search')}
                value={table.search}
                onChange={(e) => table.setSearch(e.currentTarget.value)}
                w={{ base: '100%', sm: 280 }}
                aria-label={t('common.search')}
              />
            )}
            {toolbar}
          </Group>
          {columnsKey && (
            <Menu closeOnItemClick={false} position="bottom-end" withinPortal>
              <Menu.Target>
                <Tooltip label={t('common.columns')}>
                  <ActionIcon variant="default" size="lg" aria-label={t('common.columns')}>
                    <IconColumns size={18} />
                  </ActionIcon>
                </Tooltip>
              </Menu.Target>
              <Menu.Dropdown>
                <Stack gap={6} p={6}>
                  {columnsToggle.filter((c) => c.toggleable).map((c) => (
                    <Checkbox
                      key={c.accessor}
                      size="xs"
                      label={String(columns.find((col) => col.accessor === c.accessor)?.title ?? c.accessor)}
                      checked={c.toggled}
                      onChange={(e) =>
                        setColumnsToggle(columnsToggle.map((x) => (x.accessor === c.accessor ? { ...x, toggled: e.currentTarget.checked } : x)))
                      }
                    />
                  ))}
                  <Menu.Item onClick={resetColumnsToggle} fz="xs">
                    {t('common.reset')}
                  </Menu.Item>
                </Stack>
              </Menu.Dropdown>
            </Menu>
          )}
        </Group>
      )}
      {query.isError ? (
        <ErrorState message={(query.error as Error)?.message} onRetry={() => void query.refetch()} />
      ) : (
        <DataTable<T>
          withTableBorder={false}
          borderRadius={0}
          highlightOnHover
          verticalSpacing="sm"
          minHeight={query.data?.data.length ? undefined : minHeight}
          records={query.data?.data ?? []}
          columns={columnsKey ? effectiveColumns : columns}
          storeColumnsKey={columnsKey}
          idAccessor={idAccessor as any}
          fetching={query.isLoading || query.isFetching}
          totalRecords={query.data?.meta.total ?? 0}
          recordsPerPage={table.perPage}
          page={table.page}
          onPageChange={table.setPage}
          recordsPerPageOptions={[10, 20, 50, 100]}
          onRecordsPerPageChange={table.setPerPage}
          recordsPerPageLabel={t('common.recordsPerPage')}
          paginationText={({ from, to, totalRecords }) => t('common.paginationText', { from, to, total: totalRecords })}
          sortStatus={table.sortStatus}
          onSortStatusChange={table.setSortStatus}
          onRowClick={onRowClick ? ({ record }) => onRowClick(record) : undefined}
          rowColor={rowColor ? (record) => rowColor(record) : undefined}
          emptyState={<EmptyState title={emptyTitle} description={emptyDescription} action={emptyAction} />}
          noRecordsText=""
          scrollAreaProps={{ type: 'auto' }}
          maxHeight="calc(100vh - 230px)"
        />
      )}
    </Paper>
  );
}
