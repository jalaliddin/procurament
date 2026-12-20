import { useState } from 'react';
import { Button, FileInput, Group, Modal, Stack, Text, TextInput, Textarea } from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { useMutation } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { notifyError, notifySuccess } from '@/components/notify';
import { formatFileSize, todayTashkent, toApiDate } from '@/lib/format';
import type { PurchaseRequest } from '@/types/api';
import { EDO_MAX_FILES, validateEdoFiles } from './edoFiles';

export function SendToSscModal({ request, onClose, onDone }: { request: PurchaseRequest; onClose: () => void; onDone: () => void }) {
  const { t } = useTranslation();
  const [files, setFiles] = useState<File[]>([]);
  const [number, setNumber] = useState('');
  const [date, setDate] = useState<string | null>(todayTashkent());
  const [comment, setComment] = useState('');
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [clientFilesError, setClientFilesError] = useState<string | null>(null);

  const send = useMutation({
    mutationFn: () => {
      const body = new FormData();
      files.forEach((f) => body.append('files[]', f));
      body.append('letter_number', number.trim());
      body.append('letter_date', toApiDate(date) ?? '');
      if (comment.trim()) body.append('comment', comment.trim());
      body.append('expected_status', request.status);
      return api.post(`/purchase-requests/${request.id}/send-to-ssc`, body);
    },
    onSuccess: () => { notifySuccess(t('requests.edo.sent')); onDone(); onClose(); },
    onError: (e) => {
      const err = toApiError(e);
      if (err.status === 409) { notifyError(err); onDone(); onClose(); return; }
      setErrors(err.errors);
      if (!Object.keys(err.errors).length) notifyError(err);
    },
  });

  const filesKey = validateEdoFiles(files);
  const serverFileErrors = Object.entries(errors).filter(([k]) => k === 'files' || k.startsWith('files.')).flatMap(([, v]) => v);
  const filesError = clientFilesError ?? serverFileErrors[0];

  const submit = () => {
    if (filesKey) { setClientFilesError(t(filesKey)); return; }
    setClientFilesError(null);
    setErrors({});
    send.mutate();
  };

  return (
    <Modal opened onClose={onClose} title={t('requests.edo.title')} size="lg" centered>
      <Stack>
        <Text size="sm" c="dimmed">{t('requests.edo.hint', { max: EDO_MAX_FILES })}</Text>
        <FileInput multiple label={t('requests.edo.files')} withAsterisk placeholder={t('requests.edo.filesPlaceholder')} clearable
          value={files} onChange={(v) => { setFiles(v); setClientFilesError(null); }} error={filesError}
          valueComponent={() => <Text size="sm">{t('requests.edo.selected', { count: files.length })}</Text>} />
        {files.length > 0 && (
          <Stack gap={2}>
            {files.map((f, i) => <Text key={`${f.name}-${i}`} size="xs" c="dimmed">{f.name} · {formatFileSize(f.size)}</Text>)}
          </Stack>
        )}
        <Group grow align="flex-start">
          <TextInput label={t('requests.edo.number')} withAsterisk maxLength={100} value={number} onChange={(e) => setNumber(e.currentTarget.value)} error={errors.letter_number?.[0]} />
          <DateInput label={t('requests.edo.date')} withAsterisk valueFormat="DD.MM.YYYY" maxDate={todayTashkent()} value={date} onChange={setDate} error={errors.letter_date?.[0]} />
        </Group>
        <Textarea label={t('common.comment')} autosize minRows={2} value={comment} onChange={(e) => setComment(e.currentTarget.value)} />
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          <Button loading={send.isPending} disabled={!number.trim() || !date} onClick={submit}>{t('requests.edo.submit')}</Button>
        </Group>
      </Stack>
    </Modal>
  );
}
