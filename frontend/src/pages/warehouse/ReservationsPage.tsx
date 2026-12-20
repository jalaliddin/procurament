import { useState } from 'react';
import { Badge, Button, Group, Modal, NumberInput, Select, Stack, Text, TextInput, Textarea } from '@mantine/core';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router';
import { useTranslation } from 'react-i18next';
import { PageHeader } from '@/components/PageHeader';
import { ServerTable, useTableState } from '@/components/ServerTable';
import { api, toApiError } from '@/api/client';
import { useList } from '@/api/crud';
import { useLookups } from '@/api/lookups';
import { useAuth } from '@/auth/AuthProvider';
import { notifyError, notifySuccess } from '@/components/notify';
import { formatDateTime, formatQty } from '@/lib/format';
import type { StockReservation } from '@/types/api';

const COLORS: Record<string, string> = { active: 'blue', issued: 'green', released: 'gray' };

export function ReservationsPage() {
  const { t } = useTranslation();
  const { can } = useAuth();
  const { data: lookups } = useLookups();
  const table = useTableState({ column: 'id', direction: 'desc' }, { status: 'active' });
  const query = useList<StockReservation>('stock-reservations', '/stock-reservations', table.params);
  const [action, setAction] = useState<{ type: 'issue' | 'release'; reservation: StockReservation } | null>(null);
  const manage = can('stock.manage');

  return (
    <>
      <PageHeader title={t('stock.reservationsTitle')} description={t('stock.reservationsDescription')} breadcrumbs={[{ label: t('nav.warehouse') }, { label: t('stock.reservationsTitle') }]} />
      <ServerTable<StockReservation>
        table={table}
        query={query}
        searchPlaceholder={t('stock.searchReservation')}
        emptyTitle={t('stock.emptyReservations')}
        toolbar={
          <>
            <Select placeholder={t('common.status')} data={[{ value: 'active', label: t('stock.resStatus.active') }, { value: 'issued', label: t('stock.resStatus.issued') }, { value: 'released', label: t('stock.resStatus.released') }]}
              value={(table.filters.status as string) ?? null} onChange={(v) => table.setFilter('status', v)} clearable allowDeselect w={160} />
            <Select placeholder={t('stock.warehouse')} data={(lookups?.warehouses ?? []).map((w) => ({ value: String(w.id), label: w.name }))}
              value={(table.filters.warehouse_id as string) ?? null} onChange={(v) => table.setFilter('warehouse_id', v)} clearable allowDeselect w={180} />
          </>
        }
        columns={[
          { accessor: 'created_at', title: t('common.date'), render: (r) => formatDateTime(r.created_at) },
          { accessor: 'purchase_request', title: t('stock.request'), render: (r) => r.purchase_request ? (
            <Stack gap={0}>
              <Text size="sm" component={Link} to={`/purchase-requests/${r.purchase_request.id}`} c="primary" fw={500} onClick={(e) => e.stopPropagation()}>{r.purchase_request.number}</Text>
              <Text size="xs" c="dimmed" lineClamp={1}>{r.purchase_request.title}</Text>
            </Stack>
          ) : '—' },
          { accessor: 'catalog_item', title: t('common.name'), render: (r) => (
            <Stack gap={0}><Text size="sm">{r.catalog_item?.name}</Text><Text size="xs" c="dimmed">{r.catalog_item?.code} · {r.warehouse?.name}</Text></Stack>
          ) },
          { accessor: 'quantity', title: t('stock.reservedQty'), textAlign: 'right', render: (r) => `${formatQty(r.quantity)} ${r.catalog_item?.unit ?? ''}` },
          { accessor: 'issued_quantity', title: t('stock.issuedQty'), textAlign: 'right', render: (r) => formatQty(r.issued_quantity) },
          { accessor: 'status', title: t('common.status'), render: (r) => <Badge color={COLORS[r.status]} variant="light">{r.status_label}</Badge> },
          { accessor: 'user', title: t('stock.reservedBy'), render: (r) => r.user?.name },
          ...(manage ? [{ accessor: 'actions', title: '', width: 190, render: (r: StockReservation) => r.status === 'active' && (
            <Group gap={4} justify="flex-end" wrap="nowrap">
              <Button size="xs" variant="light" color="green" onClick={() => setAction({ type: 'issue', reservation: r })}>{t('stock.issue')}</Button>
              <Button size="xs" variant="subtle" color="red" onClick={() => setAction({ type: 'release', reservation: r })}>{t('stock.release')}</Button>
            </Group>
          ) }] : []),
        ]}
      />
      {action && <ReservationActionModal {...action} onClose={() => setAction(null)} />}
    </>
  );
}

function ReservationActionModal({ type, reservation, onClose }: { type: 'issue' | 'release'; reservation: StockReservation; onClose: () => void }) {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const [quantity, setQuantity] = useState<string>(reservation.remaining_quantity);
  const [documentNumber, setDocumentNumber] = useState('');
  const [comment, setComment] = useState('');
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  const submit = useMutation({
    mutationFn: async () => {
      if (type === 'issue') {
        await api.post(`/stock-reservations/${reservation.id}/issue`, { quantity, document_number: documentNumber || null, comment: comment || null });
      } else {
        await api.post(`/stock-reservations/${reservation.id}/release`, { comment });
      }
    },
    onSuccess: () => {
      notifySuccess(type === 'issue' ? t('stock.issued') : t('stock.released'));
      ['stock-reservations', 'stock-balances', 'stock-movements'].forEach((k) => void qc.invalidateQueries({ queryKey: [k] }));
      onClose();
    },
    onError: (e) => { const err = toApiError(e); setErrors(err.errors); if (!Object.keys(err.errors).length) notifyError(err); },
  });

  return (
    <Modal opened onClose={onClose} title={type === 'issue' ? t('stock.issueTitle') : t('stock.releaseTitle')} centered>
      <Stack>
        <Text size="sm">{reservation.catalog_item?.name} — {reservation.purchase_request?.number}</Text>
        <Text size="sm" c="dimmed">{t('stock.remainingInReservation', { qty: formatQty(reservation.remaining_quantity), unit: reservation.catalog_item?.unit ?? '' })}</Text>
        {type === 'issue' && (
          <>
            <NumberInput label={t('common.quantity')} withAsterisk min={0} max={Number(reservation.remaining_quantity)} decimalScale={3} decimalSeparator=","
              value={quantity} onChange={(v) => setQuantity(String(v))} error={errors.quantity?.[0]} />
            <TextInput label={t('stock.issueDocument')} placeholder={t('stock.issueDocumentHint')} value={documentNumber} onChange={(e) => setDocumentNumber(e.currentTarget.value)} />
          </>
        )}
        <Textarea label={type === 'release' ? t('stock.reason') : t('common.comment')} withAsterisk={type === 'release'} autosize minRows={2}
          value={comment} onChange={(e) => setComment(e.currentTarget.value)} error={errors.comment?.[0]} />
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          <Button color={type === 'issue' ? 'green' : 'red'} loading={submit.isPending} onClick={() => submit.mutate()} disabled={type === 'release' && !comment.trim()}>
            {type === 'issue' ? t('stock.issue') : t('stock.release')}
          </Button>
        </Group>
      </Stack>
    </Modal>
  );
}
