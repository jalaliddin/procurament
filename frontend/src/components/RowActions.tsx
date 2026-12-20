import { ActionIcon, Group, Tooltip } from '@mantine/core';
import { IconEdit, IconTrash } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';

export function RowActions({ onEdit, onDelete }: { onEdit?: () => void; onDelete?: () => void }) {
  const { t } = useTranslation();
  return (
    <Group gap={4} justify="flex-end" wrap="nowrap">
      {onEdit && (
        <Tooltip label={t('common.edit')}>
          <ActionIcon variant="subtle" onClick={(e) => { e.stopPropagation(); onEdit(); }} aria-label={t('common.edit')}><IconEdit size={16} /></ActionIcon>
        </Tooltip>
      )}
      {onDelete && (
        <Tooltip label={t('common.delete')}>
          <ActionIcon variant="subtle" color="red" onClick={(e) => { e.stopPropagation(); onDelete(); }} aria-label={t('common.delete')}><IconTrash size={16} /></ActionIcon>
        </Tooltip>
      )}
    </Group>
  );
}
