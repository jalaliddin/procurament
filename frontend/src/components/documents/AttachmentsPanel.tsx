import { useState } from 'react';
import { ActionIcon, Badge, Button, Group, Modal, Paper, Select, Stack, Table, Text, TextInput, Tooltip } from '@mantine/core';
import { Dropzone } from '@mantine/dropzone';
import { IconDownload, IconFileUpload, IconHistory, IconRefresh, IconTrash, IconUpload } from '@tabler/icons-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api, downloadFile, toApiError } from '@/api/client';
import { useLookups } from '@/api/lookups';
import { confirmAction } from '@/components/confirm';
import { notifyError, notifySuccess } from '@/components/notify';
import { EmptyState, ErrorState, PageLoader } from '@/components/states';
import { formatDateTime, formatFileSize } from '@/lib/format';
import type { Attachment } from '@/types/api';

/** Obyekt hujjatlari: yuklash, versiyalash, yuklab olish, o‘chirish (ruxsatlar backend’da). */
export function AttachmentsPanel({ type, id, canAttach, documentTypes }: { type: string; id: number; canAttach: boolean; documentTypes?: string[] }) {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const [uploadOpen, setUploadOpen] = useState(false);
  const [replacing, setReplacing] = useState<Attachment | null>(null);
  const [versionsOf, setVersionsOf] = useState<Attachment | null>(null);
  const key = ['attachments', type, id];
  const query = useQuery({ queryKey: key, queryFn: async () => (await api.get<{ data: Attachment[] }>(`/${type}/${id}/attachments`)).data.data });
  const refresh = () => {
    void qc.invalidateQueries({ queryKey: key });
    void qc.invalidateQueries({ queryKey: ['timeline', type, id] });
  };
  const remove = useMutation({ mutationFn: (a: Attachment) => api.delete(`/attachments/${a.id}`), onSuccess: refresh });

  if (query.isLoading) return <PageLoader />;
  if (query.isError) return <ErrorState onRetry={() => void query.refetch()} />;

  const download = (a: Attachment) => downloadFile(`/attachments/${a.id}/download`, undefined, a.original_name).catch(notifyError);

  return (
    <Stack>
      {canAttach && (
        <Group justify="flex-end">
          <Button leftSection={<IconUpload size={16} />} onClick={() => setUploadOpen(true)}>{t('docs.upload')}</Button>
        </Group>
      )}
      {query.data?.length ? (
        <Paper p={0}>
          <Table.ScrollContainer minWidth={760}>
            <Table verticalSpacing="sm" highlightOnHover>
              <Table.Thead>
                <Table.Tr>
                  <Table.Th>{t('docs.title')}</Table.Th>
                  <Table.Th>{t('docs.documentType')}</Table.Th>
                  <Table.Th>{t('docs.version')}</Table.Th>
                  <Table.Th>{t('docs.uploadedBy')}</Table.Th>
                  <Table.Th />
                </Table.Tr>
              </Table.Thead>
              <Table.Tbody>
                {query.data.map((a) => (
                  <Table.Tr key={a.id}>
                    <Table.Td>
                      <Text size="sm" fw={500}>{a.title}</Text>
                      <Text size="xs" c="dimmed">{a.original_name} · {formatFileSize(a.size)}</Text>
                    </Table.Td>
                    <Table.Td><Badge variant="light">{a.document_type_label}</Badge></Table.Td>
                    <Table.Td>v{a.version}</Table.Td>
                    <Table.Td>
                      <Text size="sm">{a.uploader?.name}</Text>
                      <Text size="xs" c="dimmed">{formatDateTime(a.created_at)}</Text>
                    </Table.Td>
                    <Table.Td>
                      <Group gap={4} justify="flex-end" wrap="nowrap">
                        <Tooltip label={t('docs.download')}><ActionIcon variant="subtle" onClick={() => void download(a)} aria-label={t('docs.download')}><IconDownload size={16} /></ActionIcon></Tooltip>
                        {a.version > 1 && <Tooltip label={t('docs.versions')}><ActionIcon variant="subtle" onClick={() => setVersionsOf(a)} aria-label={t('docs.versions')}><IconHistory size={16} /></ActionIcon></Tooltip>}
                        {canAttach && !a.is_system && <Tooltip label={t('docs.replace')}><ActionIcon variant="subtle" onClick={() => setReplacing(a)} aria-label={t('docs.replace')}><IconRefresh size={16} /></ActionIcon></Tooltip>}
                        {a.can_delete && (
                          <Tooltip label={t('common.delete')}>
                            <ActionIcon variant="subtle" color="red" aria-label={t('common.delete')} onClick={() => confirmAction({ onConfirm: async () => {
                              try { await remove.mutateAsync(a); notifySuccess(t('common.deleted')); } catch (e) { notifyError(e); }
                            } })}><IconTrash size={16} /></ActionIcon>
                          </Tooltip>
                        )}
                      </Group>
                    </Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Table.ScrollContainer>
        </Paper>
      ) : (
        <EmptyState title={t('docs.empty')} description={canAttach ? t('docs.emptyHint') : undefined}
          action={canAttach ? <Button variant="light" onClick={() => setUploadOpen(true)}>{t('docs.upload')}</Button> : undefined} />
      )}

      {uploadOpen && <UploadModal url={`/${type}/${id}/attachments`} documentTypes={documentTypes} onClose={() => setUploadOpen(false)} onDone={refresh} />}
      {replacing && <UploadModal url={`/attachments/${replacing.id}/replace`} replacing={replacing} onClose={() => setReplacing(null)} onDone={refresh} />}
      {versionsOf && <VersionsModal attachment={versionsOf} onClose={() => setVersionsOf(null)} onDownload={download} />}
    </Stack>
  );
}

function UploadModal({ url, replacing, documentTypes, onClose, onDone }: { url: string; replacing?: Attachment; documentTypes?: string[]; onClose: () => void; onDone: () => void }) {
  const { t } = useTranslation();
  const { data: lookups } = useLookups();
  const [file, setFile] = useState<File | null>(null);
  const [docType, setDocType] = useState<string | null>(documentTypes?.[0] ?? null);
  const [title, setTitle] = useState('');
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const rules = lookups?.attachment_rules;
  const types = (lookups?.document_types ?? []).filter((d) => !d.system && (!documentTypes || documentTypes.includes(d.value)));

  const upload = useMutation({
    mutationFn: () => {
      const form = new FormData();
      form.append('file', file as File);
      if (!replacing) {
        form.append('document_type', docType ?? '');
        if (title.trim()) form.append('title', title.trim());
      }
      return api.post(url, form);
    },
    onSuccess: () => {
      notifySuccess(t('docs.uploaded'));
      onDone();
      onClose();
    },
    onError: (e) => {
      const err = toApiError(e);
      setErrors(err.errors);
      if (!Object.keys(err.errors).length) notifyError(err);
    },
  });

  return (
    <Modal opened onClose={onClose} title={replacing ? t('docs.replaceTitle', { title: replacing.title }) : t('docs.upload')} centered>
      <Stack>
        <Dropzone onDrop={(files) => { setFile(files[0] ?? null); setErrors({}); }} multiple={false}
          maxSize={(rules?.max_kb ?? 20480) * 1024}
          onReject={() => setErrors({ file: [t('docs.fileRejected', { types: rules?.mimes.join(', '), max: Math.round((rules?.max_kb ?? 20480) / 1024) })] })}>
          <Group justify="center" gap="sm" mih={90} style={{ pointerEvents: 'none' }}>
            <IconFileUpload size={32} stroke={1.5} />
            <div>
              <Text size="sm" fw={500}>{file ? file.name : t('docs.dropHere')}</Text>
              <Text size="xs" c="dimmed">{file ? formatFileSize(file.size) : t('docs.allowed', { types: rules?.mimes.join(', '), max: Math.round((rules?.max_kb ?? 20480) / 1024) })}</Text>
            </div>
          </Group>
        </Dropzone>
        {errors.file && <Text size="sm" c="red">{errors.file[0]}</Text>}
        {!replacing && (
          <>
            <Select label={t('docs.documentType')} withAsterisk data={types} value={docType} onChange={setDocType} error={errors.document_type?.[0]} allowDeselect={false} />
            <TextInput label={t('docs.title')} placeholder={t('docs.titlePlaceholder')} value={title} onChange={(e) => setTitle(e.currentTarget.value)} maxLength={255} error={errors.title?.[0]} />
          </>
        )}
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          <Button onClick={() => upload.mutate()} loading={upload.isPending} disabled={!file || (!replacing && !docType)}>{t('docs.uploadButton')}</Button>
        </Group>
      </Stack>
    </Modal>
  );
}

function VersionsModal({ attachment, onClose, onDownload }: { attachment: Attachment; onClose: () => void; onDownload: (a: Attachment) => void }) {
  const { t } = useTranslation();
  const query = useQuery({
    queryKey: ['attachment-versions', attachment.id],
    queryFn: async () => (await api.get<{ data: Attachment[] }>(`/attachments/${attachment.id}/versions`)).data.data,
  });

  return (
    <Modal opened onClose={onClose} title={t('docs.versionsTitle', { title: attachment.title })} size="lg" centered>
      {query.isLoading ? <PageLoader /> : (
        <Table verticalSpacing="xs">
          <Table.Tbody>
            {query.data?.map((v) => (
              <Table.Tr key={v.id}>
                <Table.Td w={60}><Badge variant={v.is_current ? 'filled' : 'light'}>v{v.version}</Badge></Table.Td>
                <Table.Td>
                  <Text size="sm">{v.original_name}</Text>
                  <Text size="xs" c="dimmed">{v.uploader?.name} · {formatDateTime(v.created_at)} · {formatFileSize(v.size)}</Text>
                </Table.Td>
                <Table.Td w={50}><ActionIcon variant="subtle" onClick={() => onDownload(v)} aria-label={t('docs.download')}><IconDownload size={16} /></ActionIcon></Table.Td>
              </Table.Tr>
            ))}
          </Table.Tbody>
        </Table>
      )}
    </Modal>
  );
}
