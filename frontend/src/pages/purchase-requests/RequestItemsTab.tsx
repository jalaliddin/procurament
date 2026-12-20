import { useState } from 'react';
import { ActionIcon, Alert, Badge, Button, Checkbox, Group, Modal, NumberInput, Paper, Radio, Stack, Table, Text, Textarea, Tooltip } from '@mantine/core';
import { IconAlertTriangle, IconBuildingWarehouse, IconLockOpen } from '@tabler/icons-react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { notifyError, notifySuccess } from '@/components/notify';
import { formatDateTime, formatMoney, formatQty } from '@/lib/format';
import type { PurchaseRequest, PurchaseRequestItem, StockCheckResult, StockReservation } from '@/types/api';

export function RequestItemsTab({ request, onChanged }: { request: PurchaseRequest; onChanged: () => void }) {
  const { t } = useTranslation();
  const [stockItem, setStockItem] = useState<PurchaseRequestItem | null>(null);
  const [releasing, setReleasing] = useState<StockReservation | null>(null);
  const limits = new Map((request.limits?.items ?? []).map((l) => [l.annual_plan_item_id, l]));
  const items = request.items ?? [];

  return (
    <Paper p={0}>
      <Table.ScrollContainer minWidth={1100}>
        <Table verticalSpacing="sm" highlightOnHover>
          <Table.Thead>
            <Table.Tr>
              <Table.Th w={40}>№</Table.Th>
              <Table.Th>{t('common.name')}</Table.Th>
              <Table.Th ta="right">{t('common.quantity')}</Table.Th>
              <Table.Th ta="right">{t('requests.unitPrice')}</Table.Th>
              <Table.Th ta="right">{t('common.amount')}</Table.Th>
              <Table.Th>{t('requests.limitLeft')}</Table.Th>
              <Table.Th>{t('requests.stock')}</Table.Th>
              <Table.Th ta="right">{t('requests.toPurchase')}</Table.Th>
            </Table.Tr>
          </Table.Thead>
          <Table.Tbody>
            {items.map((item, index) => {
              const limit = limits.get(item.annual_plan_item_id);
              const unit = item.unit?.short_name ?? '';
              const activeReservations = (item.reservations ?? []).filter((r) => r.status !== 'released' || Number(r.issued_quantity) > 0);
              return (
                <Table.Tr key={item.id}>
                  <Table.Td>{index + 1}</Table.Td>
                  <Table.Td>
                    <Stack gap={2} maw={380}>
                      <Group gap={6} wrap="nowrap">
                        <Text size="sm" fw={500}>{item.name}</Text>
                        {item.exceeds_limit && <Tooltip label={t('requests.exceedsLimit')}><IconAlertTriangle size={14} color="var(--mantine-color-orange-6)" /></Tooltip>}
                      </Group>
                      <Text size="xs" c="dimmed">
                        {item.catalog_item?.code ? `${item.catalog_item.code} · ` : ''}{t('requests.planLine', { line: item.plan_item?.line_no ?? '—' })}
                      </Text>
                      {item.specifications && <Text size="xs" c="dimmed" lineClamp={2}>{item.specifications}</Text>}
                    </Stack>
                  </Table.Td>
                  <Table.Td ta="right"><Text size="sm">{formatQty(item.quantity)} {unit}</Text></Table.Td>
                  <Table.Td ta="right"><Text size="sm">{formatMoney(item.unit_price, request.currency, false)}</Text></Table.Td>
                  <Table.Td ta="right"><Text size="sm" fw={500}>{formatMoney(item.total_amount, request.currency, false)}</Text></Table.Td>
                  <Table.Td>
                    {limit ? (
                      <Stack gap={0}>
                        <Text size="xs" c={limit.quantity_exceeded ? 'red' : undefined}>{t('requests.qtyOf', { left: formatQty(limit.remaining_quantity), total: formatQty(limit.approved_quantity) })} {unit}</Text>
                        <Text size="xs" c={limit.amount_exceeded ? 'red' : 'dimmed'}>{formatMoney(limit.remaining_amount, request.currency, false)}</Text>
                      </Stack>
                    ) : '—'}
                  </Table.Td>
                  <Table.Td>
                    <Stack gap={4}>
                      {item.catalog_item_id ? (
                        <Group gap={6} wrap="nowrap">
                          {item.stock_available_quantity !== null && (
                            <Tooltip label={t('requests.checkedAt', { at: formatDateTime(item.stock_checked_at) })}>
                              <Badge variant="light" color={Number(item.stock_available_quantity) > 0 ? 'teal' : 'gray'}>{t('requests.inStock', { qty: formatQty(item.stock_available_quantity), unit })}</Badge>
                            </Tooltip>
                          )}
                          {request.can?.stock_check && (
                            <Button size="compact-xs" variant="subtle" leftSection={<IconBuildingWarehouse size={14} />} onClick={() => setStockItem(item)}>
                              {request.can?.reserve ? t('requests.checkAndReserve') : t('requests.checkStock')}
                            </Button>
                          )}
                        </Group>
                      ) : <Text size="xs" c="dimmed">{t('requests.notInCatalog')}</Text>}
                      {activeReservations.map((r) => (
                        <Group key={r.id} gap={4} wrap="nowrap">
                          <Badge size="sm" variant="dot" color={r.status === 'active' ? 'blue' : 'green'}>
                            {t('requests.reservedFrom', { qty: formatQty(r.status === 'released' ? r.issued_quantity : r.quantity), warehouse: r.warehouse?.name ?? '' })} · {r.status_label}
                          </Badge>
                          {r.status === 'active' && request.can?.reserve && (
                            <Tooltip label={t('stock.release')}>
                              <ActionIcon size="sm" variant="subtle" color="red" aria-label={t('stock.release')} onClick={() => setReleasing(r)}><IconLockOpen size={14} /></ActionIcon>
                            </Tooltip>
                          )}
                        </Group>
                      ))}
                    </Stack>
                  </Table.Td>
                  <Table.Td ta="right">
                    <Text size="sm" fw={600}>{formatQty(item.purchase_quantity)} {unit}</Text>
                    {Number(item.reserved_quantity) > 0 && <Text size="xs" c="dimmed">{formatMoney(item.purchase_amount, request.currency, false)}</Text>}
                  </Table.Td>
                </Table.Tr>
              );
            })}
          </Table.Tbody>
          <Table.Tfoot>
            <Table.Tr>
              <Table.Th colSpan={4} ta="right">{t('requests.total')}</Table.Th>
              <Table.Th ta="right">{formatMoney(request.total_amount, request.currency, false)}</Table.Th>
              <Table.Th colSpan={2} />
              <Table.Th ta="right">{formatMoney(request.purchase_amount, request.currency, false)}</Table.Th>
            </Table.Tr>
          </Table.Tfoot>
        </Table>
      </Table.ScrollContainer>
      {stockItem && <StockModal request={request} item={stockItem} onClose={() => setStockItem(null)} onChanged={onChanged} />}
      {releasing && <ReleaseModal reservation={releasing} onClose={() => setReleasing(null)} onChanged={onChanged} />}
    </Paper>
  );
}

function StockModal({ request, item, onClose, onChanged }: { request: PurchaseRequest; item: PurchaseRequestItem; onClose: () => void; onChanged: () => void }) {
  const { t } = useTranslation();
  const unit = item.unit?.short_name ?? '';
  const free = Math.max(0, Number(item.quantity) - Number(item.reserved_quantity));
  const [warehouseId, setWarehouseId] = useState<string | null>(null);
  const [quantity, setQuantity] = useState<string>('');
  const [confirmed, setConfirmed] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  const check = useQuery({
    queryKey: ['request-stock-check', request.id, item.id],
    queryFn: async () => (await api.post<{ data: StockCheckResult }>(`/purchase-requests/${request.id}/items/${item.id}/stock-check`)).data.data,
    gcTime: 0,
  });
  const selected = check.data?.warehouses.find((w) => String(w.warehouse_id) === warehouseId);

  const reserve = useMutation({
    mutationFn: () => api.post(`/purchase-requests/${request.id}/items/${item.id}/reserve`, { warehouse_id: Number(warehouseId), quantity, match_confirmed: confirmed }),
    onSuccess: () => { notifySuccess(t('requests.reserved')); onChanged(); onClose(); },
    onError: (e) => { const err = toApiError(e); setErrors(err.errors); if (!Object.keys(err.errors).length) notifyError(err); },
  });

  return (
    <Modal opened onClose={() => { onChanged(); onClose(); }} title={t('requests.stockTitle')} size="lg" centered>
      <Stack>
        <Paper withBorder p="sm">
          <Text fw={600} size="sm">{item.name}</Text>
          <Text size="xs" c="dimmed">{item.catalog_item?.code}</Text>
          <SimpleSpecs title={t('requests.requestSpecs')} text={item.specifications} />
          <SimpleSpecs title={t('requests.catalogSpecs')} text={item.catalog_item?.specifications_text ?? null} />
          <Text size="sm" mt={6}>{t('requests.needLeft', { qty: formatQty(String(free)), unit })}</Text>
        </Paper>

        {check.isLoading ? <Text size="sm" c="dimmed">{t('common.loading')}</Text> : !check.data?.warehouses.length ? (
          <Alert color="gray">{t('requests.noStock')}</Alert>
        ) : (
          <Radio.Group value={warehouseId} onChange={(v) => { setWarehouseId(v); const w = check.data!.warehouses.find((x) => String(x.warehouse_id) === v); if (w) setQuantity(String(Math.min(free, Number(w.available_quantity)))); }}>
            <Table verticalSpacing={6}>
              <Table.Thead>
                <Table.Tr>
                  {request.can?.reserve && <Table.Th w={30} />}
                  <Table.Th>{t('stock.warehouse')}</Table.Th>
                  <Table.Th ta="right">{t('stock.quantity')}</Table.Th>
                  <Table.Th ta="right">{t('stock.reserved')}</Table.Th>
                  <Table.Th ta="right">{t('stock.available')}</Table.Th>
                </Table.Tr>
              </Table.Thead>
              <Table.Tbody>
                {check.data.warehouses.map((w) => (
                  <Table.Tr key={w.warehouse_id}>
                    {request.can?.reserve && <Table.Td><Radio value={String(w.warehouse_id)} disabled={Number(w.available_quantity) <= 0} aria-label={w.warehouse} /></Table.Td>}
                    <Table.Td>{w.warehouse}</Table.Td>
                    <Table.Td ta="right">{formatQty(w.quantity)}</Table.Td>
                    <Table.Td ta="right">{formatQty(w.reserved_quantity)}</Table.Td>
                    <Table.Td ta="right"><Text size="sm" fw={600} c={Number(w.available_quantity) > 0 ? 'teal.8' : 'dimmed'}>{formatQty(w.available_quantity)} {unit}</Text></Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Radio.Group>
        )}

        {request.can?.reserve && !!check.data?.warehouses.length && (
          <>
            <NumberInput label={t('requests.reserveQty')} min={0} max={Math.min(free, Number(selected?.available_quantity ?? 0))} decimalScale={3} decimalSeparator=","
              disabled={!selected} value={quantity} onChange={(v) => setQuantity(String(v))} error={errors.quantity?.[0]}
              rightSection={<Text size="xs" c="dimmed">{unit}</Text>} />
            <Checkbox checked={confirmed} onChange={(e) => setConfirmed(e.currentTarget.checked)} disabled={!selected}
              label={t('requests.matchConfirm')} description={t('requests.matchConfirmHint')} error={errors.match_confirmed?.[0]} />
            <Group justify="flex-end">
              <Button variant="default" onClick={onClose}>{t('common.close')}</Button>
              <Button onClick={() => reserve.mutate()} loading={reserve.isPending} disabled={!selected || !confirmed || !(Number(quantity) > 0)}>{t('requests.reserve')}</Button>
            </Group>
          </>
        )}
      </Stack>
    </Modal>
  );
}

function SimpleSpecs({ title, text }: { title: string; text: string | null }) {
  if (!text) return null;
  return <Text size="xs" mt={4}><Text span fw={600} size="xs">{title}: </Text>{text}</Text>;
}

function ReleaseModal({ reservation, onClose, onChanged }: { reservation: StockReservation; onClose: () => void; onChanged: () => void }) {
  const { t } = useTranslation();
  const [comment, setComment] = useState('');
  const [error, setError] = useState<string | null>(null);
  const release = useMutation({
    mutationFn: () => api.post(`/stock-reservations/${reservation.id}/release`, { comment }),
    onSuccess: () => { notifySuccess(t('stock.released')); onChanged(); onClose(); },
    onError: (e) => { const err = toApiError(e); if (err.errors.comment) setError(err.errors.comment[0]); else notifyError(err); },
  });
  return (
    <Modal opened onClose={onClose} title={t('stock.releaseTitle')} centered>
      <Stack>
        <Text size="sm">{t('requests.releaseText', { qty: formatQty(reservation.remaining_quantity), warehouse: reservation.warehouse?.name ?? '' })}</Text>
        <Textarea label={t('stock.reason')} withAsterisk autosize minRows={2} value={comment} onChange={(e) => { setComment(e.currentTarget.value); setError(null); }} error={error} />
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>{t('common.cancel')}</Button>
          <Button color="red" disabled={!comment.trim()} loading={release.isPending} onClick={() => release.mutate()}>{t('stock.release')}</Button>
        </Group>
      </Stack>
    </Modal>
  );
}
