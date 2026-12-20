import { useEffect, useState } from 'react';
import { Alert, Button, Group, NumberInput, Paper, Select, SimpleGrid, Stack, Switch, Tabs, Text, TextInput, Title } from '@mantine/core';
import { IconBrandTelegram } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { PageHeader } from '@/components/PageHeader';
import { ErrorState, PageLoader } from '@/components/states';
import { api } from '@/api/client';
import { toOptions, useLookups } from '@/api/lookups';
import { notifyError, notifySuccess } from '@/components/notify';
import type { SettingItem } from '@/types/api';
import { WorkflowSettings } from './WorkflowSettings';
import { StageTemplatesSettings } from './StageTemplatesSettings';

const NUMBER_KEYS = ['procurement.assignment_due_days', 'procurement.deadline_warning_days'];
const BOOL_KEYS = ['telegram.enabled'];

export function SettingsPage() {
  const { t } = useTranslation();
  return (
    <>
      <PageHeader title={t('settings.title')} description={t('settings.description')} breadcrumbs={[{ label: t('nav.administration') }, { label: t('settings.title') }]} />
      <Tabs defaultValue="general" keepMounted={false}>
        <Tabs.List mb="md">
          <Tabs.Tab value="general">{t('settings.general')}</Tabs.Tab>
          <Tabs.Tab value="workflow">{t('settings.statuses')}</Tabs.Tab>
          <Tabs.Tab value="stages">{t('settings.stages')}</Tabs.Tab>
        </Tabs.List>
        <Tabs.Panel value="general"><GeneralSettings /></Tabs.Panel>
        <Tabs.Panel value="workflow"><WorkflowSettings /></Tabs.Panel>
        <Tabs.Panel value="stages"><StageTemplatesSettings /></Tabs.Panel>
      </Tabs>
    </>
  );
}

function GeneralSettings() {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const { data: lookups } = useLookups();
  const query = useQuery({ queryKey: ['settings'], queryFn: async () => (await api.get<{ data: SettingItem[]; meta: { telegram_configured: boolean } }>('/settings')).data });
  const [values, setValues] = useState<Record<string, unknown>>({});
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  useEffect(() => {
    if (query.data) setValues(Object.fromEntries(query.data.data.map((s) => [s.key, s.value])));
  }, [query.data]);

  const save = useMutation({
    mutationFn: () => api.put('/settings', values),
    onSuccess: () => {
      setErrors({});
      void qc.invalidateQueries({ queryKey: ['settings'] });
      void qc.invalidateQueries({ queryKey: ['lookups'] });
      notifySuccess(t('common.saved'));
    },
    onError: (e: any) => {
      const errs = Object.fromEntries(Object.entries(e.errors ?? {}).map(([k, v]) => [k.replace('__', '.'), v as string[]]));
      setErrors(errs);
      notifyError(e);
    },
  });

  const telegramTest = useMutation({
    mutationFn: () => api.post('/settings/telegram/test'),
    onSuccess: () => notifySuccess(t('settings.telegramTestSent')),
    onError: notifyError,
  });

  if (query.isLoading) return <PageLoader />;
  if (query.isError) return <ErrorState onRetry={() => void query.refetch()} />;

  const groups = ['company', 'procurement', 'notifications'];
  const sscOptions = toOptions(lookups?.organizations.filter((o) => o.type === 'ssc'));

  const renderField = (s: SettingItem) => {
    const err = errors[s.key]?.[0];
    if (BOOL_KEYS.includes(s.key)) {
      return <Switch key={s.key} label={s.label} checked={Boolean(values[s.key])} onChange={(e) => setValues({ ...values, [s.key]: e.currentTarget.checked })} />;
    }
    if (NUMBER_KEYS.includes(s.key)) {
      return <NumberInput key={s.key} label={s.label} value={Number(values[s.key] ?? 0)} min={0} onChange={(v) => setValues({ ...values, [s.key]: Number(v) })} error={err} />;
    }
    if (s.key === 'procurement.default_ssc_organization_id') {
      return <Select key={s.key} label={s.label} data={sscOptions} clearable allowDeselect value={values[s.key] ? String(values[s.key]) : null} onChange={(v) => setValues({ ...values, [s.key]: v ? Number(v) : null })} error={err} />;
    }
    return <TextInput key={s.key} label={s.label} value={String(values[s.key] ?? '')} onChange={(e) => setValues({ ...values, [s.key]: e.currentTarget.value })} error={err} />;
  };

  return (
    <Stack>
      {groups.map((g) => (
        <Paper key={g} p="lg">
          <Title order={5} mb="md">{t(`settings.groups.${g}`)}</Title>
          {g === 'notifications' && !query.data?.meta.telegram_configured && <Alert color="yellow" mb="md">{t('settings.telegramNotConfigured')}</Alert>}
          <SimpleGrid cols={{ base: 1, md: 2 }}>{query.data!.data.filter((s) => s.group === g).map(renderField)}</SimpleGrid>
          {g === 'notifications' && query.data?.meta.telegram_configured && (
            <Group mt="md" gap="xs">
              <Button variant="default" size="xs" leftSection={<IconBrandTelegram size={14} />} loading={telegramTest.isPending} onClick={() => telegramTest.mutate()}>
                {t('settings.telegramTest')}
              </Button>
              <Text size="xs" c="dimmed">{t('settings.telegramTestHint')}</Text>
            </Group>
          )}
        </Paper>
      ))}
      <Group justify="flex-end">
        <Button onClick={() => save.mutate()} loading={save.isPending}>{t('common.save')}</Button>
      </Group>
    </Stack>
  );
}
