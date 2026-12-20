import { useState } from 'react';
import { Avatar, Button, Group, Paper, Stack, Text, Textarea } from '@mantine/core';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { notifyError } from '@/components/notify';
import { EmptyState, ErrorState, PageLoader } from '@/components/states';
import { formatDateTime } from '@/lib/format';
import type { CommentItem, Paginated } from '@/types/api';

export function CommentsPanel({ type, id, canComment }: { type: string; id: number; canComment: boolean }) {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const [body, setBody] = useState('');
  const [error, setError] = useState<string | null>(null);
  const query = useQuery({
    queryKey: ['comments', type, id],
    queryFn: async () => (await api.get<Paginated<CommentItem>>(`/${type}/${id}/comments`, { params: { per_page: 100 } })).data,
  });
  const add = useMutation({
    mutationFn: () => api.post(`/${type}/${id}/comments`, { body }),
    onSuccess: () => {
      setBody('');
      void qc.invalidateQueries({ queryKey: ['comments', type, id] });
      void qc.invalidateQueries({ queryKey: ['timeline', type, id] });
    },
    onError: (e) => {
      const err = toApiError(e);
      if (err.errors.body) setError(err.errors.body[0]);
      else notifyError(err);
    },
  });

  if (query.isLoading) return <PageLoader />;
  if (query.isError) return <ErrorState onRetry={() => void query.refetch()} />;

  return (
    <Stack>
      {query.data?.data.length ? query.data.data.map((c) => (
        <Paper key={c.id} p="md">
          <Group gap="sm" align="flex-start" wrap="nowrap">
            <Avatar radius="xl" color="primary" size="md">{c.user?.name?.slice(0, 1)}</Avatar>
            <div style={{ flex: 1 }}>
              <Group gap={6}>
                <Text size="sm" fw={600}>{c.user?.name}</Text>
                {c.user?.position && <Text size="xs" c="dimmed">{c.user.position}</Text>}
                <Text size="xs" c="dimmed">· {formatDateTime(c.created_at)}</Text>
              </Group>
              <Text size="sm" mt={4} style={{ whiteSpace: 'pre-wrap' }}>{c.body}</Text>
            </div>
          </Group>
        </Paper>
      )) : <EmptyState title={t('docs.commentsEmpty')} />}
      {canComment && (
        <Paper p="md">
          <Stack gap="xs">
            <Textarea placeholder={t('docs.commentPlaceholder')} autosize minRows={2} maxLength={5000} value={body}
              onChange={(e) => { setBody(e.currentTarget.value); setError(null); }} error={error} aria-label={t('docs.commentPlaceholder')} />
            <Group justify="flex-end">
              <Button onClick={() => add.mutate()} loading={add.isPending} disabled={!body.trim()}>{t('docs.send')}</Button>
            </Group>
          </Stack>
        </Paper>
      )}
    </Stack>
  );
}
