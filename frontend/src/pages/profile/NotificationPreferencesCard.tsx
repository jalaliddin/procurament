import { useEffect, useState } from 'react';
import { Button, Checkbox, Group, Paper, Table, Text, Title } from '@mantine/core';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '@/api/client';
import { notifyError, notifySuccess } from '@/components/notify';
import type { NotificationPreference } from '@/types/api';
import { useTelegramStatus } from './TelegramCard';

/** Har bir hodisa uchun kanal tanlash: tizim ichida va Telegram. */
export function NotificationPreferencesCard() {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const query = useQuery({
    queryKey: ['notification-preferences'],
    queryFn: async () => (await api.get<{ data: NotificationPreference[] }>('/profile/notification-preferences')).data.data,
  });
  const telegram = useTelegramStatus().data;
  const [rows, setRows] = useState<NotificationPreference[]>([]);

  useEffect(() => {
    if (query.data) setRows(query.data);
  }, [query.data]);

  const save = useMutation({
    mutationFn: async () => (await api.put<{ data: NotificationPreference[] }>('/profile/notification-preferences', {
      preferences: rows.map(({ event, via_database, via_telegram }) => ({ event, via_database, via_telegram })),
    })).data.data,
    onSuccess: (data) => { qc.setQueryData(['notification-preferences'], data); notifySuccess(t('common.saved')); },
    onError: notifyError,
  });

  const toggle = (event: string, key: 'via_database' | 'via_telegram', value: boolean) =>
    setRows((r) => r.map((row) => (row.event === event ? { ...row, [key]: value } : row)));
  const setAll = (key: 'via_database' | 'via_telegram', value: boolean) => setRows((r) => r.map((row) => ({ ...row, [key]: value })));
  const dirty = JSON.stringify(rows) !== JSON.stringify(query.data ?? []);
  const allOn = (key: 'via_database' | 'via_telegram') => rows.length > 0 && rows.every((r) => r[key]);
  const someOn = (key: 'via_database' | 'via_telegram') => rows.some((r) => r[key]);

  return (
    <Paper p="lg">
      <Title order={4} mb={4}>{t('notificationPrefs.title')}</Title>
      <Text size="sm" c="dimmed" mb="md">{t('notificationPrefs.hint')}</Text>
      {query.isLoading ? <Text size="sm" c="dimmed">{t('common.loading')}</Text> : (
        <>
          <Table.ScrollContainer minWidth={360}>
            <Table verticalSpacing={6} striped>
              <Table.Thead>
                <Table.Tr>
                  <Table.Th>{t('notificationPrefs.event')}</Table.Th>
                  <Table.Th w={90} ta="center">
                    <Checkbox size="xs" label={t('notificationPrefs.inApp')} checked={allOn('via_database')} indeterminate={!allOn('via_database') && someOn('via_database')}
                      onChange={(e) => setAll('via_database', e.currentTarget.checked)} styles={{ body: { justifyContent: 'center' } }} />
                  </Table.Th>
                  <Table.Th w={100} ta="center">
                    <Checkbox size="xs" label="Telegram" checked={allOn('via_telegram')} indeterminate={!allOn('via_telegram') && someOn('via_telegram')}
                      onChange={(e) => setAll('via_telegram', e.currentTarget.checked)} styles={{ body: { justifyContent: 'center' } }} />
                  </Table.Th>
                </Table.Tr>
              </Table.Thead>
              <Table.Tbody>
                {rows.map((r) => (
                  <Table.Tr key={r.event}>
                    <Table.Td><Text size="sm">{r.label}</Text></Table.Td>
                    <Table.Td ta="center">
                      <Checkbox aria-label={`${r.label}: ${t('notificationPrefs.inApp')}`} checked={r.via_database} onChange={(e) => toggle(r.event, 'via_database', e.currentTarget.checked)} styles={{ body: { justifyContent: 'center' } }} />
                    </Table.Td>
                    <Table.Td ta="center">
                      <Checkbox aria-label={`${r.label}: Telegram`} checked={r.via_telegram} onChange={(e) => toggle(r.event, 'via_telegram', e.currentTarget.checked)} styles={{ body: { justifyContent: 'center' } }} />
                    </Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Table.ScrollContainer>
          {telegram && !telegram.linked && <Text size="xs" c="dimmed" mt="xs">{t('notificationPrefs.telegramNotLinked')}</Text>}
          <Group justify="flex-end" mt="md">
            <Button variant="default" disabled={!dirty} onClick={() => setRows(query.data ?? [])}>{t('common.reset')}</Button>
            <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!dirty}>{t('common.save')}</Button>
          </Group>
        </>
      )}
    </Paper>
  );
}
