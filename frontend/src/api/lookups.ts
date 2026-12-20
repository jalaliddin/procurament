import { useQuery } from '@tanstack/react-query';
import { api } from './client';
import type { Lookups } from '@/types/api';

export function useLookups() {
  return useQuery({
    queryKey: ['lookups'],
    queryFn: async () => (await api.get<{ data: Lookups }>('/lookups')).data.data,
    staleTime: 5 * 60_000,
  });
}

/** Select uchun {value, label} ro‘yxat */
export function toOptions<T extends { id: number; name: string }>(items: T[] | undefined, label?: (item: T) => string) {
  return (items ?? []).map((i) => ({ value: String(i.id), label: label ? label(i) : i.name }));
}
