import { useState } from 'react';
import { Button, Group, Modal, Stack, Text, Textarea } from '@mantine/core';
import { useMutation } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { notifyError, notifySuccess } from '@/components/notify';
import type { WorkflowAction } from '@/types/api';

const COLORS: Record<WorkflowAction['variant'], string> = { success: 'green', warning: 'orange', danger: 'red', primary: 'blue' };

/**
 * Backend qaytargan mavjud amallar asosida tugmalar. Har bir amal tasdiqlash oynasi orqali bajariladi;
 * `expected_status` yuboriladi — boshqa foydalanuvchi holatni o‘zgartirgan bo‘lsa 409 qaytadi.
 */
export interface WorkflowExtraField {
  /** So‘rov tanasidagi maydon nomi (masalan, limit_override_reason). */
  name: string;
  label: string;
  description?: React.ReactNode;
  required: boolean;
  /** Qaysi amal uchun ko‘rsatiladi. */
  visible: (action: WorkflowAction) => boolean;
}

export function WorkflowActions({ baseUrl, status, actions, onDone, extraPayload, extraField, onBusinessError }: {
  baseUrl: string;
  status: string;
  actions: WorkflowAction[];
  onDone: () => void;
  extraPayload?: (action: WorkflowAction) => Record<string, unknown>;
  extraField?: WorkflowExtraField;
  /** Biznes qoida xatosi (masalan, limit_exceeded) — true qaytarsa standart toast ko‘rsatilmaydi. */
  onBusinessError?: (error: ReturnType<typeof toApiError>) => boolean;
}) {
  const { t } = useTranslation();
  const [current, setCurrent] = useState<WorkflowAction | null>(null);
  const [comment, setComment] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [extra, setExtra] = useState('');
  const [extraError, setExtraError] = useState<string | null>(null);
  const showExtra = !!(current && extraField?.visible(current));

  const mutation = useMutation({
    mutationFn: (a: WorkflowAction) => api.post(`${baseUrl}/transitions/${a.action}`, {
      comment: comment.trim() || null,
      expected_status: status,
      ...(extraField && extraField.visible(a) ? { [extraField.name]: extra.trim() || null } : {}),
      ...(extraPayload?.(a) ?? {}),
    }),
    onSuccess: (_, a) => {
      notifySuccess(t('workflow.done', { action: a.label }));
      setCurrent(null);
      onDone();
    },
    onError: (e) => {
      const err = toApiError(e);
      if (err.status === 409) {
        notifyError(err);
        setCurrent(null);
        onDone();
        return;
      }
      if (err.errors.comment) setError(err.errors.comment[0]);
      else if (extraField && err.errors[extraField.name]) setExtraError(err.errors[extraField.name][0]);
      else if (onBusinessError?.(err)) setCurrent(null);
      else notifyError(err);
    },
  });

  if (!actions.length) return null;

  const open = (a: WorkflowAction) => {
    setComment('');
    setError(null);
    setExtra('');
    setExtraError(null);
    setCurrent(a);
  };

  return (
    <>
      <Group gap="xs">
        {actions.map((a) => (
          <Button key={a.action} color={COLORS[a.variant]} variant={a.variant === 'primary' || a.variant === 'success' ? 'filled' : 'light'} onClick={() => open(a)}>
            {a.label}
          </Button>
        ))}
      </Group>
      <Modal opened={!!current} onClose={() => setCurrent(null)} title={current?.label} centered>
        {current && (
          <Stack>
            <Text size="sm">{t('workflow.confirmText', { action: current.label })}</Text>
            <Textarea
              label={current.requires_comment ? t('workflow.commentRequired') : t('workflow.commentOptional')}
              withAsterisk={current.requires_comment}
              autosize minRows={3} maxLength={5000}
              value={comment}
              onChange={(e) => { setComment(e.currentTarget.value); setError(null); }}
              error={error}
              data-autofocus
            />
            {showExtra && extraField && (
              <Textarea
                label={extraField.label}
                description={extraField.description}
                withAsterisk={extraField.required}
                autosize minRows={2} maxLength={5000}
                value={extra}
                onChange={(e) => { setExtra(e.currentTarget.value); setExtraError(null); }}
                error={extraError}
              />
            )}
            <Group justify="flex-end">
              <Button variant="default" onClick={() => setCurrent(null)}>{t('common.cancel')}</Button>
              <Button color={COLORS[current.variant]} loading={mutation.isPending}
                onClick={() => {
                  if (current.requires_comment && !comment.trim()) { setError(t('workflow.commentMissing')); return; }
                  if (showExtra && extraField?.required && !extra.trim()) { setExtraError(t('workflow.commentMissing')); return; }
                  mutation.mutate(current);
                }}>
                {current.label}
              </Button>
            </Group>
          </Stack>
        )}
      </Modal>
    </>
  );
}
