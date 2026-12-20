import { useState, type ReactNode } from 'react';
import { Anchor, Badge, Group, Paper, Progress, SimpleGrid, Stack, Table, Text, ThemeIcon, Title, UnstyledButton } from '@mantine/core';
import { BarChart } from '@mantine/charts';
import {
  IconAlertTriangle, IconCircleCheck, IconClipboardList, IconClockExclamation, IconClockHour4, IconHourglassHigh,
  IconPackage, IconProgress, IconScale, IconSend, IconShoppingCart, IconUserCheck, IconCash,
} from '@tabler/icons-react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import { useAuth } from '@/auth/AuthProvider';
import { PageHeader } from '@/components/PageHeader';
import { ErrorState, PageLoader } from '@/components/states';
import { formatCompact, formatDate, formatInt, formatMoney, MONTHS } from '@/lib/format';
import type { DashboardData, ReportFilterKey } from '@/types/api';
import { defaultFilters, ReportFilterBar, toReportParams, type ReportFilterValues } from '@/pages/reports/ReportFilterBar';
import { FULL_BADGE_STYLES } from '@/components/badgeStyles';

const FILTERS: ReportFilterKey[] = ['year', 'organization', 'department', 'category', 'status'];

/** Ma’lumot vizualizatsiyasi palitrasi (kategorik slotlar va status ranglari). */
const SERIES = { first: '#257de0', second: '#f47230' };
const STATUS = { good: '#0aac23', warning: '#fbb315', serious: '#f18a59', critical: '#dc3c3d' };

function StatTile({ label, value, hint, icon, to, tone }: {
  label: string; value: ReactNode; hint?: ReactNode; icon: ReactNode; to?: string; tone?: 'critical';
}) {
  const body = (
    <Paper p="md" h="100%" style={to ? { cursor: 'pointer' } : undefined}>
      <Group justify="space-between" align="flex-start" wrap="nowrap" gap="xs">
        <Stack gap={4} style={{ minWidth: 0 }}>
          <Text size="xs" c="dimmed" tt="uppercase" fw={600} lh={1.3}>{label}</Text>
          <Text fz={26} fw={700} lh={1.1} c={tone === 'critical' ? 'red.7' : undefined} style={{ fontVariantNumeric: 'tabular-nums' }}>{value}</Text>
          {hint && <Text size="xs" c="dimmed">{hint}</Text>}
        </Stack>
        <ThemeIcon variant="light" color={tone === 'critical' ? 'red' : 'brand'} size={38} radius="md">{icon}</ThemeIcon>
      </Group>
    </Paper>
  );
  return to ? <UnstyledButton component={Link} to={to} display="block" h="100%">{body}</UnstyledButton> : body;
}

function ChartCard({ title, description, children, empty }: { title: string; description?: string; children: ReactNode; empty?: boolean }) {
  const { t } = useTranslation();
  return (
    <Paper p="md">
      <Title order={5}>{title}</Title>
      {description && <Text size="xs" c="dimmed" mb="sm">{description}</Text>}
      {empty ? <Text c="dimmed" size="sm" ta="center" py={60}>{t('common.noData')}</Text> : children}
    </Paper>
  );
}

function MonthTooltip({ payload }: { payload?: { payload: { name: string; count: number; amount: string } }[] }) {
  const { t } = useTranslation();
  const row = payload?.[0]?.payload;
  if (!row) return null;
  return (
    <Paper p="xs" shadow="md" withBorder>
      <Text size="sm" fw={600}>{row.name}</Text>
      <Text size="sm">{t('dashboard.requestsCount')}: <b>{row.count}</b></Text>
      <Text size="sm">{t('common.amount')}: <b>{formatMoney(row.amount)}</b></Text>
    </Paper>
  );
}

export function DashboardPage() {
  const { t } = useTranslation();
  const { user } = useAuth();
  const [filters, setFilters] = useState<ReportFilterValues>(defaultFilters);
  const params = toReportParams(filters, FILTERS);

  const query = useQuery({
    queryKey: ['dashboard', params],
    queryFn: async () => (await api.get<{ data: DashboardData }>('/dashboard', { params })).data.data,
    placeholderData: (prev) => prev,
  });

  const header = (
    <PageHeader title={t('home.welcome', { name: user?.name })} description={t('dashboard.description')} />
  );

  if (query.isLoading) return <>{header}<PageLoader /></>;
  if (query.isError || !query.data) return <>{header}<ErrorState onRetry={() => void query.refetch()} /></>;

  const { kpi, charts, sections } = query.data;
  const months = (charts.requests_by_month ?? []).map((m) => ({ name: MONTHS[m.month - 1].slice(0, 3), count: m.count, amount: m.amount }));
  const statuses = (charts.requests_by_status ?? []).map((s) => ({ name: s.label, count: s.count }));
  const orgs = (charts.amount_by_organization ?? []).map((o) => ({
    name: o.name, plan: o.plan_amount !== null ? Number(o.plan_amount) : undefined, request: o.request_amount !== null ? Number(o.request_amount) : undefined,
  }));
  const orgSeries = [
    ...(sections.plans ? [{ name: 'plan', label: t('dashboard.planAmount'), color: SERIES.first }] : []),
    ...(sections.requests ? [{ name: 'request', label: t('dashboard.requestAmount'), color: SERIES.second }] : []),
  ];

  return (
    <>
      {header}
      <Paper p="sm" mb="lg">
        <ReportFilterBar value={filters} onChange={setFilters} fields={FILTERS} />
      </Paper>

      <SimpleGrid cols={{ base: 1, xs: 2, md: 4 }} spacing="md" mb="lg" style={{ opacity: query.isFetching ? 0.7 : 1 }}>
        {sections.plans && (
          <>
            <StatTile label={t('dashboard.kpi.plans')} value={formatInt(kpi.plans_count)} icon={<IconClipboardList size={20} />} to="/annual-plans"
              hint={t('dashboard.kpi.approvedHint', { amount: formatMoney(kpi.plans_approved_amount) })} />
            <StatTile label={t('dashboard.kpi.plansAmount')} value={formatCompact(kpi.plans_amount)} hint={formatMoney(kpi.plans_amount)} icon={<IconCash size={20} />} />
          </>
        )}
        {sections.requests && (
          <>
            <StatTile label={t('dashboard.kpi.requests')} value={formatInt(kpi.requests_total)} hint={formatMoney(kpi.requests_amount)} icon={<IconShoppingCart size={20} />} to="/purchase-requests" />
            <StatTile label={t('dashboard.kpi.inApproval')} value={formatInt(kpi.requests_in_approval)} hint={t('dashboard.kpi.inApprovalHint')} icon={<IconScale size={20} />} to="/purchase-requests" />
            <StatTile label={t('dashboard.kpi.awaitingEdoLetter')} value={formatInt(kpi.requests_awaiting_edo_letter)} icon={<IconUserCheck size={20} />} to="/purchase-requests?status=procurement_agreed" />
          </>
        )}
        {sections.procurement && (
          <>
            <StatTile label={t('dashboard.kpi.sentToSsc')} value={formatInt(kpi.assignments_sent)} hint={t('dashboard.kpi.newHint', { count: kpi.assignments_new ?? 0 })} icon={<IconSend size={20} />} to="/procurement" />
            <StatTile label={t('dashboard.kpi.inProgress')} value={formatInt(kpi.assignments_in_progress)} icon={<IconProgress size={20} />} to="/procurement" />
            <StatTile label={t('dashboard.kpi.completed')} value={formatInt(kpi.assignments_completed)} icon={<IconCircleCheck size={20} />} to="/procurement" />
            <StatTile label={t('dashboard.kpi.overdue')} value={formatInt(kpi.assignments_overdue)} icon={<IconAlertTriangle size={20} />} to="/procurement"
              tone={(kpi.assignments_overdue ?? 0) > 0 ? 'critical' : undefined} />
          </>
        )}
        {sections.stock && (
          <StatTile label={t('dashboard.kpi.stock')} value={formatInt(kpi.stock_positions)} icon={<IconPackage size={20} />} to="/stock"
            hint={t('dashboard.kpi.stockHint', { value: formatMoney(kpi.stock_value), warehouses: kpi.stock_warehouses ?? 0 })} />
        )}
      </SimpleGrid>

      <SimpleGrid cols={{ base: 1, lg: 2 }} spacing="md">
        {sections.requests && (
          <ChartCard title={t('dashboard.charts.byMonth')} description={t('dashboard.charts.byMonthHint')} empty={!months.some((m) => m.count > 0)}>
            <BarChart h={260} data={months} dataKey="name" series={[{ name: 'count', label: t('dashboard.requestsCount'), color: SERIES.first }]}
              barProps={{ radius: [4, 4, 0, 0] }} maxBarWidth={28} gridAxis="y" tickLine="none" yAxisProps={{ allowDecimals: false, width: 36 }}
              tooltipProps={{ content: ({ payload }) => <MonthTooltip payload={payload as never} /> }} />
          </ChartCard>
        )}
        {sections.requests && (
          <ChartCard title={t('dashboard.charts.byStatus')} description={t('dashboard.charts.byStatusHint')} empty={!statuses.length}>
            <BarChart h={Math.max(160, statuses.length * 34 + 40)} data={statuses} dataKey="name" orientation="vertical"
              series={[{ name: 'count', label: t('dashboard.requestsCount'), color: SERIES.first }]}
              barProps={{ radius: [0, 4, 4, 0] }} maxBarWidth={22} gridAxis="x" tickLine="none" withBarValueLabel
              xAxisProps={{ allowDecimals: false }} yAxisProps={{ width: 190 }} />
          </ChartCard>
        )}
        {(sections.plans || sections.requests) && (
          <ChartCard title={t('dashboard.charts.byOrganization')} description={t('dashboard.charts.byOrganizationHint')} empty={!orgs.length}>
            <BarChart h={Math.max(180, orgs.length * 56 + 60)} data={orgs} dataKey="name" orientation="vertical" series={orgSeries}
              withLegend={orgSeries.length > 1} legendProps={{ verticalAlign: 'top', height: 36 }}
              barProps={{ radius: [0, 4, 4, 0] }} maxBarWidth={16} gridAxis="x" tickLine="none"
              valueFormatter={(v) => formatMoney(v)} xAxisProps={{ tickFormatter: (v: number) => formatCompact(v) }} yAxisProps={{ width: 170 }} />
          </ChartCard>
        )}
        {sections.procurement && charts.deadlines && <DeadlineCard deadlines={charts.deadlines} />}
      </SimpleGrid>
    </>
  );
}

function DeadlineCard({ deadlines }: { deadlines: NonNullable<DashboardData['charts']['deadlines']> }) {
  const { t } = useTranslation();
  const count = Object.fromEntries(deadlines.buckets.map((b) => [b.key, b.count])) as Record<string, number>;
  const active = (count.on_time ?? 0) + (count.due_soon ?? 0) + (count.overdue ?? 0);
  const completed = (count.completed_on_time ?? 0) + (count.completed_late ?? 0);
  const rows: { key: string; label: string; color: string; icon: ReactNode; total: number }[] = [
    { key: 'on_time', label: t('dashboard.deadline.onTime'), color: STATUS.good, icon: <IconClockHour4 size={16} />, total: active },
    { key: 'due_soon', label: t('dashboard.deadline.dueSoon', { days: deadlines.warning_days }), color: STATUS.warning, icon: <IconHourglassHigh size={16} />, total: active },
    { key: 'overdue', label: t('dashboard.deadline.overdue'), color: STATUS.critical, icon: <IconClockExclamation size={16} />, total: active },
    { key: 'completed_on_time', label: t('dashboard.deadline.completedOnTime'), color: STATUS.good, icon: <IconCircleCheck size={16} />, total: completed },
    { key: 'completed_late', label: t('dashboard.deadline.completedLate'), color: STATUS.serious, icon: <IconAlertTriangle size={16} />, total: completed },
  ];

  return (
    <ChartCard title={t('dashboard.charts.deadlines')} description={t('dashboard.charts.deadlinesHint')}>
      <Stack gap="xs">
        {rows.map((r, i) => (
          <div key={r.key}>
            {i === 3 && <Text size="xs" c="dimmed" fw={600} tt="uppercase" mt="xs" mb={4}>{t('dashboard.deadline.completedGroup')}</Text>}
            {i === 0 && <Text size="xs" c="dimmed" fw={600} tt="uppercase" mb={4}>{t('dashboard.deadline.activeGroup')}</Text>}
            <Group justify="space-between" gap="xs" wrap="nowrap">
              <Group gap={6} wrap="nowrap">
                <ThemeIcon size={22} variant="light" color="gray" style={{ color: r.color }}>{r.icon}</ThemeIcon>
                <Text size="sm">{r.label}</Text>
              </Group>
              <Text size="sm" fw={700} style={{ fontVariantNumeric: 'tabular-nums' }}>{count[r.key] ?? 0}</Text>
            </Group>
            <Progress value={r.total ? ((count[r.key] ?? 0) / r.total) * 100 : 0} color={r.color} size={6} radius="xl" mt={4} aria-label={r.label} />
          </div>
        ))}
      </Stack>
      {deadlines.overdue.length > 0 && (
        <>
          <Text size="sm" fw={600} mt="md" mb={4}>{t('dashboard.deadline.topOverdue')}</Text>
          <Table.ScrollContainer minWidth={420}>
            <Table fz="xs" verticalSpacing={4} striped>
              <Table.Thead>
                <Table.Tr>
                  <Table.Th>{t('procurement.number')}</Table.Th>
                  <Table.Th>{t('common.name')}</Table.Th>
                  <Table.Th>{t('procurement.responsible')}</Table.Th>
                  <Table.Th>{t('procurement.dueDate')}</Table.Th>
                  <Table.Th ta="right">{t('dashboard.deadline.delay')}</Table.Th>
                </Table.Tr>
              </Table.Thead>
              <Table.Tbody>
                {deadlines.overdue.map((o) => (
                  <Table.Tr key={o.id}>
                    <Table.Td><Anchor component={Link} to={`/procurement/${o.id}`} size="xs" ff="monospace">{o.number}</Anchor></Table.Td>
                    <Table.Td><Text size="xs" lineClamp={1}>{o.title}</Text>{o.overdue_stage && <Text size="xs" c="dimmed" lineClamp={1}>{o.overdue_stage}</Text>}</Table.Td>
                    <Table.Td>{o.responsible ?? '—'}</Table.Td>
                    <Table.Td>{formatDate(o.due_date)}</Table.Td>
                    <Table.Td ta="right"><Badge size="sm" color="red" variant="light" styles={FULL_BADGE_STYLES}>{t('procurement.delayShort', { count: o.delay_days })}</Badge></Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Table.ScrollContainer>
        </>
      )}
    </ChartCard>
  );
}
