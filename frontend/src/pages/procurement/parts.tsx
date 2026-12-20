import { Badge, Select, Tooltip } from '@mantine/core';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import type { SscUser } from '@/types/api';

const ASSIGNMENT_COLORS: Record<string, string> = { new: 'grape', accepted: 'blue', in_progress: 'cyan', completed: 'green', cancelled: 'gray' };
const STAGE_COLORS: Record<string, string> = { pending: 'gray', in_progress: 'blue', completed: 'green', skipped: 'yellow' };

export function AssignmentStatusBadge({ status, label }: { status: string; label: string }) {
  return <Badge color={ASSIGNMENT_COLORS[status] ?? 'gray'} style={{ flexShrink: 0, overflow: 'visible' }}>{label}</Badge>;
}

export function StageStatusBadge({ status, label }: { status: string; label: string }) {
  return <Badge variant="light" color={STAGE_COLORS[status] ?? 'gray'} style={{ flexShrink: 0, overflow: 'visible' }}>{label}</Badge>;
}

/** Kechikish belgisi: 0 bo‘lsa ko‘rsatilmaydi. */
export function DelayBadge({ days }: { days: number }) {
  const { t } = useTranslation();
  if (!days) return null;
  return (
    <Tooltip label={t('procurement.delay', { count: days })}>
      <Badge size="sm" color="red" variant="light">{t('procurement.delayShort', { count: days })}</Badge>
    </Tooltip>
  );
}

export function useSscUsers(organizationId: number | undefined, enabled = true) {
  return useQuery({
    queryKey: ['ssc-users', organizationId],
    queryFn: async () => (await api.get<{ data: SscUser[] }>('/ssc-users', { params: { organization_id: organizationId } })).data.data,
    enabled: enabled && !!organizationId,
    staleTime: 60_000,
  });
}

/** SSC xarid mutaxassisini tanlash (faqat shu SSC tashkilotidagi `procurement.manage` egalari). */
export function ResponsibleSelect({ organizationId, value, onChange, error, label, required }: {
  organizationId: number | undefined;
  value: number | null;
  onChange: (id: number | null) => void;
  error?: string;
  label?: string;
  required?: boolean;
}) {
  const { t } = useTranslation();
  const users = useSscUsers(organizationId);
  const data = (users.data ?? []).map((u) => ({ value: String(u.id), label: u.position ? `${u.name} — ${u.position}` : u.name }));
  return (
    <Select
      label={label ?? t('procurement.responsible')}
      withAsterisk={required}
      placeholder={t('procurement.responsiblePlaceholder')}
      data={data}
      searchable
      clearable={!required}
      nothingFoundMessage={t('procurement.noSscUsers')}
      value={value ? String(value) : null}
      onChange={(v) => onChange(v ? Number(v) : null)}
      error={error ?? (users.isSuccess && !data.length ? t('procurement.noSscUsers') : undefined)}
      disabled={users.isLoading}
    />
  );
}
