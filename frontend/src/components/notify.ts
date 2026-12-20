import { notifications } from '@mantine/notifications';
import i18n from '@/i18n';
import { toApiError } from '@/api/client';

export function notifySuccess(message: string, title?: string) {
  notifications.show({ color: 'green', title: title ?? i18n.t('common.successTitle'), message });
}

export function notifyError(error: unknown, title?: string) {
  const e = toApiError(error);
  notifications.show({ color: 'red', title: title ?? i18n.t('common.errorTitle'), message: e.message, autoClose: 7000 });
}
