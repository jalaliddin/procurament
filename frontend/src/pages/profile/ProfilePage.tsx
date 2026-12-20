import { Badge, Button, Grid, Group, Paper, PasswordInput, Stack, Text, TextInput, Title } from '@mantine/core';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import { PageHeader } from '@/components/PageHeader';
import { useAuth } from '@/auth/AuthProvider';
import { api } from '@/api/client';
import { notifySuccess } from '@/components/notify';
import { applyServerErrors } from '@/lib/forms';
import { TelegramCard } from './TelegramCard';
import { NotificationPreferencesCard } from './NotificationPreferencesCard';

export function ProfilePage() {
  const { t } = useTranslation();
  const { user, refresh } = useAuth();

  const profileSchema = z.object({ name: z.string().trim().min(1, t('common.required')).max(255), phone: z.string().max(50).optional() });
  const profile = useForm<z.infer<typeof profileSchema>>({ resolver: zodResolver(profileSchema), defaultValues: { name: user?.name ?? '', phone: user?.phone ?? '' } });

  const passwordSchema = z.object({
    current_password: z.string().min(1, t('common.required')),
    password: z.string().min(8, t('profile.passwordRule')).regex(/[A-Za-z]/, t('profile.passwordRule')).regex(/\d/, t('profile.passwordRule')),
    password_confirmation: z.string(),
  }).refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: t('profile.passwordsMismatch') });
  const password = useForm<z.infer<typeof passwordSchema>>({ resolver: zodResolver(passwordSchema), defaultValues: { current_password: '', password: '', password_confirmation: '' } });

  const saveProfile = profile.handleSubmit(async (values) => {
    try {
      await api.put('/profile', values);
      await refresh();
      notifySuccess(t('common.saved'));
    } catch (e) {
      applyServerErrors(e, profile.setError);
    }
  });

  const savePassword = password.handleSubmit(async (values) => {
    try {
      await api.put('/profile/password', values);
      password.reset();
      notifySuccess(t('profile.passwordChanged'));
    } catch (e) {
      applyServerErrors(e, password.setError);
    }
  });

  return (
    <>
      <PageHeader title={t('profile.title')} />
      <Grid gap="lg">
        <Grid.Col span={{ base: 12, md: 6 }}>
          <Stack>
            <Paper p="lg">
              <Title order={4} mb="md">{t('profile.personal')}</Title>
              <form onSubmit={saveProfile} noValidate>
                <Stack>
                  <TextInput label={t('profile.fullName')} withAsterisk {...profile.register('name')} error={profile.formState.errors.name?.message} />
                  <TextInput label="Email" value={user?.email ?? ''} disabled />
                  <TextInput label={t('org.phone')} {...profile.register('phone')} />
                  <Group gap="xs">
                    <Text size="sm" c="dimmed">{t('profile.position')}:</Text>
                    <Text size="sm">{user?.position ?? '—'}</Text>
                  </Group>
                  <Group gap="xs">
                    <Text size="sm" c="dimmed">{t('common.organization')}:</Text>
                    <Text size="sm">{user?.organization?.name}{user?.department ? ` · ${user.department.name}` : ''}</Text>
                  </Group>
                  <Group gap={6}>
                    <Text size="sm" c="dimmed">{t('profile.roles')}:</Text>
                    {user?.roles?.map((r) => <Badge key={r.id}>{r.label}</Badge>)}
                  </Group>
                  <Group justify="flex-end">
                    <Button type="submit" loading={profile.formState.isSubmitting}>{t('common.save')}</Button>
                  </Group>
                </Stack>
              </form>
            </Paper>
            <Paper p="lg">
              <Title order={4} mb="md">{t('profile.changePassword')}</Title>
              <form onSubmit={savePassword} noValidate>
                <Stack>
                  <PasswordInput label={t('profile.currentPassword')} autoComplete="current-password" {...password.register('current_password')} error={password.formState.errors.current_password?.message} />
                  <PasswordInput label={t('profile.newPassword')} description={t('profile.passwordRule')} autoComplete="new-password" {...password.register('password')} error={password.formState.errors.password?.message} />
                  <PasswordInput label={t('profile.confirmPassword')} autoComplete="new-password" {...password.register('password_confirmation')} error={password.formState.errors.password_confirmation?.message} />
                  <Group justify="flex-end">
                    <Button type="submit" loading={password.formState.isSubmitting}>{t('common.save')}</Button>
                  </Group>
                </Stack>
              </form>
            </Paper>
          </Stack>
        </Grid.Col>
        <Grid.Col span={{ base: 12, md: 6 }}>
          <Stack>
            <TelegramCard />
            <NotificationPreferencesCard />
          </Stack>
        </Grid.Col>
      </Grid>
    </>
  );
}
