import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from './client';
import { buildParams } from './params';
import type { Paginated } from '@/types/api';

/** Paginatsiyali ro‘yxat */
export function useList<T>(key: string, url: string, params: Record<string, unknown> = {}, enabled = true) {
  return useQuery({
    queryKey: [key, params],
    queryFn: async () => (await api.get<Paginated<T>>(url, { params: buildParams(params) })).data,
    placeholderData: keepPreviousData,
    enabled,
  });
}

/** Bitta obyekt */
export function useItem<T>(key: string, url: string | null, enabled = true) {
  return useQuery({
    queryKey: [key, url],
    queryFn: async () => (await api.get<{ data: T }>(url as string)).data.data,
    enabled: enabled && !!url,
  });
}

/** Yaratish/yangilash/o‘chirish; muvaffaqiyatda berilgan kalitlar yangilanadi. */
export function useCrud<T, P = Partial<T>>(baseUrl: string, invalidate: string[]) {
  const qc = useQueryClient();
  const onSuccess = () => invalidate.forEach((k) => void qc.invalidateQueries({ queryKey: [k] }));

  const create = useMutation({
    mutationFn: async (payload: P) => (await api.post<{ data: T }>(baseUrl, payload)).data.data,
    onSuccess,
  });
  const update = useMutation({
    mutationFn: async ({ id, payload }: { id: number | string; payload: P }) => (await api.put<{ data: T }>(`${baseUrl}/${id}`, payload)).data.data,
    onSuccess,
  });
  const remove = useMutation({
    mutationFn: async (id: number | string) => (await api.delete(`${baseUrl}/${id}`)).data,
    onSuccess,
  });
  return { create, update, remove };
}
