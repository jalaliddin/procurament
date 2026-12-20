import { Badge } from '@mantine/core';
import { useLookups } from '@/api/lookups';

/** Xarid so‘rovi statusi (nom va rang admin tomonidan sozlanadi). */
export function RequestStatusBadge({ status, label }: { status: string; label?: string }) {
  const { data } = useLookups();
  const s = data?.request_statuses.find((x) => x.value === status);
  return <Badge color={s?.color ?? 'gray'}>{label ?? s?.name ?? status}</Badge>;
}

export function StatusBadge({ label, color }: { label: string; color?: string }) {
  return <Badge color={color ?? 'gray'}>{label}</Badge>;
}

export function ActiveBadge({ active }: { active: boolean }) {
  return <Badge color={active ? 'green' : 'gray'}>{active ? 'Faol' : 'Nofaol'}</Badge>;
}
