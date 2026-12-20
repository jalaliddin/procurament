import { Badge, Group, Paper, Text, Timeline } from '@mantine/core';
import { IconArrowRight, IconFile, IconMessage, IconPoint, IconProgressCheck } from '@tabler/icons-react';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import { EmptyState, ErrorState, PageLoader } from '@/components/states';
import { formatDateTime } from '@/lib/format';
import type { ActivityEntry } from '@/types/api';

function icon(action: string) {
  if (action.startsWith('attachment.')) return <IconFile size={12} />;
  if (action.startsWith('comment.')) return <IconMessage size={12} />;
  if (action.includes('stage')) return <IconProgressCheck size={12} />;
  return <IconPoint size={12} />;
}

/** O‘chirib bo‘lmaydigan xronologik tarix (audit log asosida). */
export function TimelinePanel({ type, id }: { type: string; id: number }) {
  const { t } = useTranslation();
  const query = useQuery({
    queryKey: ['timeline', type, id],
    queryFn: async () => (await api.get<{ data: ActivityEntry[] }>(`/${type}/${id}/timeline`)).data.data,
  });

  if (query.isLoading) return <PageLoader />;
  if (query.isError) return <ErrorState onRetry={() => void query.refetch()} />;
  if (!query.data?.length) return <EmptyState title={t('docs.timelineEmpty')} />;

  return (
    <Paper p="lg">
      <Timeline bulletSize={22} lineWidth={2}>
        {query.data.map((e) => (
          <Timeline.Item key={e.id} bullet={icon(e.action)} title={
            <Group gap={8} wrap="wrap">
              <Text fw={600} size="sm">{e.action_label}</Text>
              {e.new_status_label && (
                <Group gap={4}>
                  {e.old_status_label && <Badge variant="light" color="gray" size="sm">{e.old_status_label}</Badge>}
                  <IconArrowRight size={12} />
                  <Badge variant="light" size="sm">{e.new_status_label}</Badge>
                </Group>
              )}
            </Group>
          }>
            <Text size="xs" c="dimmed">{e.causer?.name ?? t('docs.system')} · {formatDateTime(e.created_at)}</Text>
            {e.comment && <Text size="sm" mt={4} style={{ whiteSpace: 'pre-wrap' }}>«{e.comment}»</Text>}
            {e.action.startsWith('attachment.') && typeof e.properties?.title === 'string' && (
              <Text size="sm" mt={4}>{String(e.properties.title)} {e.properties.version ? `(v${String(e.properties.version)})` : ''}</Text>
            )}
            {typeof e.properties?.stage === 'string' && (
              <Text size="sm" mt={4}>{t('docs.stage')}: {String(e.properties.stage)}</Text>
            )}
            {e.action === 'procurement_assignment.responsible_changed' && (
              <Text size="sm" mt={4}>{String(e.properties?.from ?? '—')} → {String(e.properties?.to ?? '—')}</Text>
            )}
            {e.action === 'procurement_assignment.accepted' && typeof e.properties?.responsible === 'string' && (
              <Text size="sm" mt={4}>{t('procurement.responsible')}: {String(e.properties.responsible)}</Text>
            )}
            {e.action === 'comment.created' && typeof e.properties?.body === 'string' && (
              <Text size="sm" mt={4} c="dimmed" lineClamp={3}>{String(e.properties.body)}</Text>
            )}
          </Timeline.Item>
        ))}
      </Timeline>
    </Paper>
  );
}
