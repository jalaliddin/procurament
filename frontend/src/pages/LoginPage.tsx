import { useState } from 'react';
import { Alert, Anchor, Button, Center, Checkbox, Paper, PasswordInput, Stack, Text, TextInput, Title } from '@mantine/core';
import { IconAlertCircle, IconArrowLeft } from '@tabler/icons-react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Link, Navigate, useLocation, useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import { useAuth } from '@/auth/AuthProvider';
import { toApiError } from '@/api/client';

export function LoginPage() {
  const { t } = useTranslation();
  const { user, login } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [error, setError] = useState<string | null>(null);

  const schema = z.object({
    email: z.string().trim().email(t('auth.invalidEmail')),
    password: z.string().min(1, t('auth.passwordRequired')),
    remember: z.boolean(),
  });
  type FormValues = z.infer<typeof schema>;

  const { register, handleSubmit, formState } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: { email: '', password: '', remember: false },
  });

  // Kirishdan oldin ochilmoqchi bo‘lgan sahifa (RequireAuth uzatadi). Ikkala yo‘naltirish ham shu manzilga boradi.
  const from = (location.state as { from?: string } | null)?.from;
  const target = from && from.startsWith('/') && !from.startsWith('//') && !from.startsWith('/login') ? from : '/';

  if (user) return <Navigate to={target} replace />;

  const onSubmit = async (values: FormValues) => {
    setError(null);
    try {
      await login(values.email, values.password, values.remember);
      navigate(target, { replace: true });
    } catch (e) {
      const err = toApiError(e);
      setError(err.errors.email?.[0] ?? err.message);
    }
  };

  return (
    <Center mih="100vh" bg="gray.0" p="md">
      <Stack w="100%" maw={400} gap="sm">
        <Anchor component={Link} to="/" size="sm" c="dimmed" className="back-link">
          <IconArrowLeft size={16} aria-hidden />
          {t('nav.about')}
        </Anchor>
        <Paper w="100%" p="xl" shadow="sm">
          <form onSubmit={handleSubmit(onSubmit)} noValidate>
            <Stack gap="md">
              <Stack gap={4} align="center">
                <img src="/favicon.svg" width={44} height={44} alt="" />
                <Title order={3}>{t('auth.title')}</Title>
                <Text size="sm" c="dimmed" ta="center">
                  {t('app.fullName')}
                </Text>
              </Stack>
              {error && (
                <Alert color="red" icon={<IconAlertCircle size={18} />} role="alert">
                  {error}
                </Alert>
              )}
              <TextInput label={t('auth.email')} type="email" autoComplete="username" autoFocus {...register('email')} error={formState.errors.email?.message} />
              <PasswordInput label={t('auth.password')} autoComplete="current-password" {...register('password')} error={formState.errors.password?.message} />
              <Checkbox label={t('auth.remember')} {...register('remember')} />
              <Button type="submit" fullWidth loading={formState.isSubmitting}>
                {t('auth.submit')}
              </Button>
            </Stack>
          </form>
        </Paper>
      </Stack>
    </Center>
  );
}
