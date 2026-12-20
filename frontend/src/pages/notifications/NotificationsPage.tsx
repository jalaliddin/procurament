import { useState } from 'react';
import { Badge, Button, Group, Pagination, Paper, SegmentedControl, Stack, Text, ThemeIcon, UnstyledButton } from '@mantine/core';
import { IconBell, IconBellCheck, IconChecks, IconSettings } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import dayjs from 'dayjs';
import { api } from '@/api/client';
import { PageHeader } from '@/components/PageHeader';
import { EmptyState, ErrorState, PageLoader } from '@/components/states';
import { notifyError, notifySuccess } from '@/components/notify';
import { DISPLAY_TZ, formatDateTime } from '@/lib/format';
import type { AppNotification, Paginated } from '@/types/api';

const EVENT_COLORS: Record<string, string> = {
  'request.returned': 'orange', 'request.rejected': 'red', 'request.cancelled': 'gray', 'request.awaiting_edo_letter': 'blue', 'request.returned_by_ssc': 'orange', 'request.sent_to_ssc': 'teal',
  'request.completed': 'green', 'deadline.overdue': 'red', 'deadline.approaching': 'yellow', 'assignment.new': 'grape',
  'plan.returned': 'orange', 'plan.approved': 'teal',
};

export function NotificationsPage() {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const navigate = useNavigate();
  const [filter, setFilter] = useState<'all' | 'unread'>('all');
  const [page, setPage] = useState(1);

  const query = useQuery({
    queryKey: ['notifications', filter, page],
    queryFn: async () => (await api.get<Paginated<AppNotification>>('/notifications', {
      params: { page, per_page: 20, ...(filter === 'unread' ? { 'filter[unread]': 1 } : {}) },
    })).data,
    placeholderData: (prev) => prev,
  });

  const refresh = () => {
    void qc.invalidateQueries({ queryKey: ['notifications'] });
    void qc.invalidateQueries({ queryKey: ['nav-counts'] });
  };

  const markRead = useMutation({ mutationFn: (id: string) => api.post(`/notifications/${id}/read`), onSuccess: refresh, onError: notifyError });
  const markAll = useMutation({
    mutationFn: () => api.post('/notifications/read-all'),
    onSuccess: () => { refresh(); notifySuccess(t('notifications.allRead')); },
    onError: notifyError,
  });

  const open = async (n: AppNotification) => {
    if (!n.read_at) {
      try { await markRead.mutateAsync(n.id); } catch { /* xabar ko‘rsatildi */ }
    }
    if (n.link) navigate(n.link);
  };

  return (
    <>
      <PageHeader title={t('notifications.title')} description={t('notifications.description')}
        actions={
          <Group gap="xs">
            <Button variant="default" leftSection={<IconSettings size={16} />} component={Link} to="/profile">{t('notifications.settings')}</Button>
            <Button leftSection={<IconChecks size={16} />} onClick={() => markAll.mutate()} loading={markAll.isPending}>
              {t('notifications.markAllRead')}
            </Button>
          </Group>
        } />
      <Paper p="sm" mb="md">
        <SegmentedControl value={filter} onChange={(v) => { setFilter(v as 'all' | 'unread'); setPage(1); }}
          data={[{ value: 'all', label: t('notifications.all') }, { value: 'unread', label: t('notifications.unread') }]} />
      </Paper>

      {query.isLoading ? <PageLoader /> : query.isError ? <ErrorState onRetry={() => void query.refetch()} /> : !query.data?.data.length ? (
        <Paper><EmptyState icon={<IconBellCheck size={32} />} title={filter === 'unread' ? t('notifications.emptyUnread') : t('notifications.empty')} /></Paper>
      ) : (
        <Stack gap="xs">
          {query.data.data.map((n) => (
            <UnstyledButton key={n.id} onClick={() => void open(n)} aria-label={n.title}>
              <Paper p="md" style={{ borderLeft: n.read_at ? undefined : '3px solid var(--mantine-color-brand-6)', background: n.read_at ? undefined : 'var(--mantine-color-brand-0)' }}>
                <Group justify="space-between" align="flex-start" wrap="nowrap" gap="sm">
                  <Group align="flex-start" wrap="nowrap" gap="sm" style={{ minWidth: 0 }}>
                    <ThemeIcon variant="light" color={EVENT_COLORS[n.event] ?? 'brand'} radius="xl" size={34}><IconBell size={18} /></ThemeIcon>
                    <Stack gap={2} style={{ minWidth: 0 }}>
                      <Group gap={6} wrap="wrap">
                        <Text fw={n.read_at ? 500 : 700} size="sm">{n.title}</Text>
                        {n.status_label && <Badge size="xs" variant="light" color={EVENT_COLORS[n.event] ?? 'gray'}>{n.status_label}</Badge>}
                      </Group>
                      <Text size="sm">
                        {n.number && <Text span ff="monospace" fw={600} size="sm">{n.number} </Text>}
                        {n.subject_title}
                      </Text>
                      {n.comment && <Text size="sm" c="dimmed" lineClamp={3}>«{n.comment}»</Text>}
                      {n.actor && <Text size="xs" c="dimmed">{t('notifications.actor', { name: n.actor })}</Text>}
                    </Stack>
                  </Group>
                  <Stack gap={2} align="flex-end" style={{ flexShrink: 0 }}>
                    <Text size="xs" c="dimmed" title={formatDateTime(n.created_at)}>{dayjs(n.created_at).tz(DISPLAY_TZ).fromNow()}</Text>
                    {!n.read_at && <Badge size="xs" circle color="brand" aria-label={t('notifications.unread')}> </Badge>}
                  </Stack>
                </Group>
              </Paper>
            </UnstyledButton>
          ))}
          {query.data.meta.last_page > 1 && (
            <Group justify="center" mt="sm">
              <Pagination total={query.data.meta.last_page} value={page} onChange={setPage} />
            </Group>
          )}
        </Stack>
      )}
    </>
  );
}
