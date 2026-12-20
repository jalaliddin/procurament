import { Anchor, Group, Paper, Stack, Text } from '@mantine/core';
import { IconPaperclip } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { openFile } from '@/api/client';
import { notifyError } from '@/components/notify';
import { formatDate, formatFileSize } from '@/lib/format';
import type { EdoLetter } from '@/types/api';

export function EdoLetterCard({ letter }: { letter: EdoLetter }) {
  const { t } = useTranslation();
  return (
    <Paper p="md" mb="md" withBorder>
      <Stack gap="xs">
        <Text size="xs" c="dimmed" tt="uppercase" fw={600}>{t('requests.edo.cardTitle')}</Text>
        <Group gap="xl">
          <Stack gap={2}><Text size="xs" c="dimmed">{t('requests.edo.number')}</Text><Text size="sm" fw={600}>{letter.number ?? '—'}</Text></Stack>
          <Stack gap={2}><Text size="xs" c="dimmed">{t('requests.edo.date')}</Text><Text size="sm" fw={600}>{formatDate(letter.date)}</Text></Stack>
        </Group>
        <Stack gap={4}>
          {letter.files.map((f) => (
            <Group key={f.id} gap="xs" wrap="nowrap">
              <IconPaperclip size={14} />
              <Anchor component="button" type="button" size="sm" onClick={() => void openFile(f.download_url).catch(notifyError)}>{f.original_name}</Anchor>
              <Text size="xs" c="dimmed">{formatFileSize(f.size)}</Text>
            </Group>
          ))}
        </Stack>
      </Stack>
    </Paper>
  );
}
