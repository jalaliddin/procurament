import { Alert, Anchor, Badge, Button, Code, CopyButton, Group, Paper, Stack, Text, Title } from '@mantine/core';
import { IconBrandTelegram, IconCopy, IconExternalLink, IconLinkOff, IconRefresh } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { formatDateTime } from '@/lib/format';
import type { TelegramStatus } from '@/types/api';

export function useTelegramStatus() {
  return useQuery({ queryKey: ['profile-telegram'], queryFn: async () => (await api.get<{ data: TelegramStatus }>('/profile/telegram')).data.data });
}

/** Telegram hisobini bog‘lash: bir martalik kod (15 daqiqa) → botga /start <kod>. Bot faqat xabar yuboradi. */
export function TelegramCard() {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const status = useTelegramStatus();

  const link = useMutation({
    mutationFn: async () => (await api.post<{ data: TelegramStatus }>('/profile/telegram/link')).data.data,
    onSuccess: (data) => qc.setQueryData(['profile-telegram'], data),
    onError: notifyError,
  });
  const unlink = useMutation({
    mutationFn: async () => (await api.delete<{ data: TelegramStatus }>('/profile/telegram')).data.data,
    onSuccess: (data) => { qc.setQueryData(['profile-telegram'], data); link.reset(); notifySuccess(t('telegram.unlinked')); },
    onError: notifyError,
  });

  const s = status.data;
  // Bog‘langandan keyin (oynaga qaytganda status avtomatik yangilanadi) kod yashiriladi
  const code = link.data?.code && !(s?.linked && s.active) ? link.data : null;

  return (
    <Paper p="lg">
      <Group justify="space-between" mb="sm">
        <Group gap="xs">
          <IconBrandTelegram size={22} color="#229ED9" />
          <Title order={4}>{t('telegram.title')}</Title>
        </Group>
        {s?.linked && <Badge color={s.active ? 'green' : 'orange'}>{s.active ? t('telegram.linked') : t('telegram.inactive')}</Badge>}
      </Group>
      {status.isLoading ? <Text size="sm" c="dimmed">{t('common.loading')}</Text> : !s ? null : !s.configured ? (
        <Alert color="gray">{t('telegram.notConfigured')}</Alert>
      ) : (
        <Stack gap="sm">
          {!s.enabled && <Alert color="yellow">{t('telegram.disabled')}</Alert>}
          {s.linked ? (
            <>
              <Text size="sm">
                {t('telegram.linkedAs', { username: s.username ? '@' + s.username : t('telegram.noUsername') })}
                {s.linked_at && <Text span size="sm" c="dimmed"> · {formatDateTime(s.linked_at)}</Text>}
              </Text>
              {!s.active && <Alert color="orange">{t('telegram.inactiveHint')}</Alert>}
              <Group gap="xs">
                {!s.active && <Button variant="default" leftSection={<IconRefresh size={16} />} onClick={() => link.mutate()} loading={link.isPending}>{t('telegram.relink')}</Button>}
                <Button variant="light" color="red" leftSection={<IconLinkOff size={16} />} loading={unlink.isPending}
                  onClick={() => confirmAction({ title: t('telegram.unlinkTitle'), message: t('telegram.unlinkText'), confirmLabel: t('telegram.unlink'), onConfirm: () => unlink.mutate() })}>
                  {t('telegram.unlink')}
                </Button>
              </Group>
            </>
          ) : (
            <>
              <Text size="sm" c="dimmed">{t('telegram.hint')}</Text>
              {!code && <Group><Button leftSection={<IconBrandTelegram size={16} />} onClick={() => link.mutate()} loading={link.isPending}>{t('telegram.connect')}</Button></Group>}
            </>
          )}
          {code && (
            <Alert color="blue" title={t('telegram.codeTitle')}>
              <Stack gap="xs">
                <Text size="sm">{t('telegram.codeStep1')}</Text>
                <Group gap="xs">
                  <Button component="a" href={code.deep_link} target="_blank" rel="noopener noreferrer" size="xs" leftSection={<IconExternalLink size={14} />}>
                    {t('telegram.openBot', { bot: '@' + code.bot_username })}
                  </Button>
                  <Button size="xs" variant="default" leftSection={<IconRefresh size={14} />} onClick={() => void status.refetch()}>{t('telegram.check')}</Button>
                </Group>
                <Text size="sm">{t('telegram.codeStep2')}</Text>
                <Group gap="xs">
                  <Code>/start {code.code}</Code>
                  <CopyButton value={`/start ${code.code}`}>
                    {({ copied, copy }) => <Anchor component="button" size="xs" onClick={copy}><IconCopy size={12} /> {copied ? t('telegram.copied') : t('telegram.copy')}</Anchor>}
                  </CopyButton>
                </Group>
                <Text size="xs" c="dimmed">{t('telegram.expires', { time: formatDateTime(code.expires_at) })}</Text>
              </Stack>
            </Alert>
          )}
          <Text size="xs" c="dimmed">{t('telegram.safety')}</Text>
        </Stack>
      )}
    </Paper>
  );
}
