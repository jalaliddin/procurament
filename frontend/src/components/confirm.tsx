import { Text } from '@mantine/core';
import { modals } from '@mantine/modals';
import i18n from '@/i18n';

/** Destructive amallar uchun tasdiqlash oynasi. */
export function confirmAction(opts: { title?: string; message?: string; confirmLabel?: string; danger?: boolean; onConfirm: () => void | Promise<void> }) {
  modals.openConfirmModal({
    title: opts.title ?? i18n.t('common.confirmDeleteTitle'),
    children: <Text size="sm">{opts.message ?? i18n.t('common.confirmDeleteText')}</Text>,
    labels: { confirm: opts.confirmLabel ?? i18n.t('common.confirm'), cancel: i18n.t('common.cancel') },
    confirmProps: { color: opts.danger === false ? undefined : 'red' },
    onConfirm: () => void opts.onConfirm(),
  });
}
