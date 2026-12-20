import type { ReactNode } from 'react';
import { Button, Center, Loader, Stack, Text, ThemeIcon, Title } from '@mantine/core';
import { IconAlertTriangle, IconInbox, IconLock, IconMapOff } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

export function PageLoader() {
  return (
    <Center py={80}>
      <Loader />
    </Center>
  );
}

export function EmptyState({ title, description, action, icon }: { title?: string; description?: string; action?: ReactNode; icon?: ReactNode }) {
  const { t } = useTranslation();
  return (
    <Stack align="center" gap="xs" py={48} px="md">
      <ThemeIcon size={52} radius="xl" variant="light" color="gray">
        {icon ?? <IconInbox size={28} />}
      </ThemeIcon>
      <Text fw={600}>{title ?? t('common.noData')}</Text>
      {description && (
        <Text size="sm" c="dimmed" ta="center" maw={420}>
          {description}
        </Text>
      )}
      {action}
    </Stack>
  );
}

export function ErrorState({ message, onRetry }: { message?: string; onRetry?: () => void }) {
  const { t } = useTranslation();
  return (
    <Stack align="center" gap="xs" py={48} px="md">
      <ThemeIcon size={52} radius="xl" variant="light" color="red">
        <IconAlertTriangle size={28} />
      </ThemeIcon>
      <Text fw={600}>{t('errors.loadTitle')}</Text>
      <Text size="sm" c="dimmed" ta="center" maw={460}>
        {message ?? t('errors.loadText')}
      </Text>
      {onRetry && (
        <Button variant="light" onClick={onRetry}>
          {t('common.retry')}
        </Button>
      )}
    </Stack>
  );
}

export function ForbiddenState() {
  const { t } = useTranslation();
  return (
    <Stack align="center" gap="xs" py={80}>
      <ThemeIcon size={60} radius="xl" variant="light" color="orange">
        <IconLock size={32} />
      </ThemeIcon>
      <Title order={3}>{t('errors.forbiddenTitle')}</Title>
      <Text c="dimmed">{t('errors.forbiddenText')}</Text>
      <Button component={Link} to="/" variant="light">
        {t('errors.goHome')}
      </Button>
    </Stack>
  );
}

export function NotFoundState() {
  const { t } = useTranslation();
  return (
    <Stack align="center" gap="xs" py={80}>
      <ThemeIcon size={60} radius="xl" variant="light" color="gray">
        <IconMapOff size={32} />
      </ThemeIcon>
      <Title order={3}>{t('errors.notFoundTitle')}</Title>
      <Text c="dimmed">{t('errors.notFoundText')}</Text>
      <Button component={Link} to="/" variant="light">
        {t('errors.goHome')}
      </Button>
    </Stack>
  );
}
