import type { FieldValues, Path, UseFormSetError } from 'react-hook-form';
import { toApiError } from '@/api/client';
import { notifyError } from '@/components/notify';

/** Server validatsiya xatolarini RHF maydonlariga joylash; qolganini toast qilish. */
export function applyServerErrors<T extends FieldValues>(error: unknown, setError: UseFormSetError<T>, fields?: string[]) {
  const e = toApiError(error);
  const entries = Object.entries(e.errors);
  let placed = 0;
  for (const [field, messages] of entries) {
    if (!fields || fields.includes(field.split('.')[0])) {
      setError(field as Path<T>, { type: 'server', message: messages[0] });
      placed++;
    }
  }
  if (!placed) notifyError(e);
}

export const nullableNumber = (v: unknown) => (v === '' || v === null || v === undefined ? null : Number(v));
