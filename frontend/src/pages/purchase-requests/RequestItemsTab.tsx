import { useEffect, useState } from 'react';
import { useDebouncedValue } from '@mantine/hooks';
import { ActionIcon, Alert, Badge, Button, Checkbox, Group, Modal, NumberInput, Paper, Radio, Stack, Table, Text, Textarea, TextInput, Tooltip } from '@mantine/core';
import { IconAlertTriangle, IconBuildingWarehouse, IconLockOpen } from '@tabler/icons-react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api, toApiError } from '@/api/client';
import { notifyError, notifySuccess } from '@/components/notify';
import { formatDateTime, formatMoney, formatQty } from '@/lib/format';
import type { PurchaseRequest, PurchaseRequestItem, SimilarStockResult, StockCheckResult, StockReservation } from '@/types/api';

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
                      {item.catalog_item_id || request.can?.stock_check ? (
                        <Group gap={6} wrap="nowrap">
                          {!item.catalog_item_id && <Text size="xs" c="dimmed">{t('requests.notInCatalog')}</Text>}
                          {item.catalog_item_id && item.stock_available_quantity !== null && (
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
                            {t('requests.reservedFrom', { qty: formatQty(r.status === 'released' ? r.issued_quantity : r.quantity), warehouse: r.warehouse?.name ?? '' })}
                            {r.catalog_item && r.catalog_item.id !== item.catalog_item_id ? ` (${r.catalog_item.name})` : ''} · {r.status_label}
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

export function StockModal({ request, item, onClose, onChanged }: { request: PurchaseRequest; item: PurchaseRequestItem; onClose: () => void; onChanged: () => void }) {
  const { t } = useTranslation();
  const unit = item.unit?.short_name ?? '';
  const free = Math.max(0, Number(item.quantity) - Number(item.reserved_quantity));
  const [selection, setSelection] = useState<{ warehouseId: number; catalogItemId: number | null; available: number } | null>(null);
  const [search, setSearch] = useState<string | null>(null);
  const [debouncedSearch] = useDebouncedValue(search, 400);
  const [quantity, setQuantity] = useState<string>('');
  const [confirmed, setConfirmed] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  const check = useQuery({
    queryKey: ['request-stock-check', request.id, item.id],
    queryFn: async () => (await api.post<{ data: StockCheckResult }>(`/purchase-requests/${request.id}/items/${item.id}/stock-check`)).data.data,
    // Katalogsiz bandda aniq moslik yo‘q — faqat o‘xshash TMB qidiriladi.
    enabled: !!item.catalog_item_id,
    gcTime: 0,
  });
  const similarQuery = debouncedSearch?.trim() || undefined;
  const similar = useQuery({
    queryKey: ['request-similar-stock', request.id, item.id, similarQuery ?? ''],
    queryFn: async () => (await api.get<{ data: SimilarStockResult }>(`/purchase-requests/${request.id}/items/${item.id}/similar-stock`, { params: similarQuery ? { q: similarQuery } : undefined })).data.data,
    gcTime: 0,
    placeholderData: (prev) => prev,
  });
  const similarRows = similar.data?.results ?? [];
  // Qidiruv o‘zgarib tanlangan o‘xshash qator ro‘yxatdan chiqib ketsa, tanlov bekor bo‘ladi.
  const active = selection && (selection.catalogItemId === null || similarRows.some((r) => r.catalog_item_id === selection.catalogItemId && r.warehouse_id === selection.warehouseId)) ? selection : null;
  const radioValue = active ? (active.catalogItemId === null ? `e:${active.warehouseId}` : `s:${active.catalogItemId}:${active.warehouseId}`) : null;
  // Tanlov o‘zgarsa yoki qator ro‘yxatdan chiqib ketsa, «mos keladi» tasdig‘i va tanlov bekor bo‘ladi.
  useEffect(() => { setConfirmed(false); }, [radioValue]);
  useEffect(() => { if (selection && !active) setSelection(null); }, [selection, active]);
  const select = (value: string) => {
    const [kind, a, b] = value.split(':');
    if (kind === 'e') {
      const w = check.data?.warehouses.find((x) => String(x.warehouse_id) === a);
      if (!w) return;
      setSelection({ warehouseId: Number(a), catalogItemId: null, available: Number(w.available_quantity) });
      setQuantity(String(Math.min(free, Number(w.available_quantity))));
    } else {
      const r = similarRows.find((x) => String(x.catalog_item_id) === a && String(x.warehouse_id) === b);
      if (!r) return;
      setSelection({ warehouseId: r.warehouse_id, catalogItemId: r.catalog_item_id, available: Number(r.available_quantity) });
      setQuantity(String(Math.min(free, Number(r.available_quantity))));
    }
  };

  const reserve = useMutation({
    mutationFn: () => api.post(`/purchase-requests/${request.id}/items/${item.id}/reserve`, {
      warehouse_id: active!.warehouseId, quantity, match_confirmed: confirmed, ...(active!.catalogItemId !== null ? { catalog_item_id: active!.catalogItemId } : {}),
    }),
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

        <Radio.Group value={radioValue} onChange={select}>
          <Stack>
            {check.isLoading ? <Text size="sm" c="dimmed">{t('common.loading')}</Text> : !check.data?.warehouses.length ? (
              <Alert color="gray">{t('requests.noStock')}</Alert>
            ) : (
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
                      {request.can?.reserve && <Table.Td><Radio value={`e:${w.warehouse_id}`} disabled={Number(w.available_quantity) <= 0} aria-label={w.warehouse} /></Table.Td>}
                      <Table.Td>{w.warehouse}</Table.Td>
                      <Table.Td ta="right">{formatQty(w.quantity)}</Table.Td>
                      <Table.Td ta="right">{formatQty(w.reserved_quantity)}</Table.Td>
                      <Table.Td ta="right"><Text size="sm" fw={600} c={Number(w.available_quantity) > 0 ? 'teal.8' : 'dimmed'}>{formatQty(w.available_quantity)} {unit}</Text></Table.Td>
                    </Table.Tr>
                  ))}
                </Table.Tbody>
              </Table>
            )}

            <Text fw={600} size="sm">{t('requests.similarTitle')}</Text>
            <TextInput aria-label={t('requests.similarSearch')} size="xs" value={search ?? similar.data?.query ?? ''} onChange={(e) => setSearch(e.currentTarget.value)} />
            {similar.isLoading ? <Text size="sm" c="dimmed">{t('common.loading')}</Text> : similar.isError && !similarRows.length ? (
              <Text size="sm" c="red">{t('requests.similarError')}</Text>
            ) : !similarRows.length ? (
              <Text size="sm" c="dimmed">{t('requests.similarEmpty')}</Text>
            ) : (
              <Table verticalSpacing={6}>
                <Table.Tbody>
                  {similarRows.map((r) => {
                    const blocked = !r.same_unit || Number(r.available_quantity) <= 0;
                    return (
                      <Table.Tr key={`${r.catalog_item_id}:${r.warehouse_id}`}>
                        {request.can?.reserve && (
                          <Table.Td w={30}>
                            <Tooltip label={t('requests.similarUnitDiffers')} disabled={r.same_unit}>
                              <span><Radio value={`s:${r.catalog_item_id}:${r.warehouse_id}`} disabled={blocked} aria-label={`${r.name} — ${r.warehouse}`} /></span>
                            </Tooltip>
                          </Table.Td>
                        )}
                        <Table.Td>
                          <Text size="sm">{r.name}</Text>
                          <Text size="xs" c="dimmed">{r.code}</Text>
                        </Table.Td>
                        <Table.Td>{r.warehouse}</Table.Td>
                        <Table.Td ta="right"><Text size="sm" fw={600} c={Number(r.available_quantity) > 0 ? 'teal.8' : 'dimmed'}>{formatQty(r.available_quantity)} {r.unit ?? ''}</Text></Table.Td>
                        <Table.Td ta="right"><Badge variant="light" color={r.score >= 80 ? 'teal' : 'gray'}>{`${r.score}%`}</Badge></Table.Td>
                      </Table.Tr>
                    );
                  })}
                </Table.Tbody>
              </Table>
            )}
            <Text size="xs" c="dimmed">{t('requests.similarNote')}</Text>
          </Stack>
        </Radio.Group>

        {request.can?.reserve && !!active && (
          <>
            <NumberInput label={t('requests.reserveQty')} min={0} max={Math.min(free, active.available)} decimalScale={3} decimalSeparator=","
              disabled={!active} value={quantity} onChange={(v) => setQuantity(String(v))} error={errors.quantity?.[0]}
              rightSection={<Text size="xs" c="dimmed">{unit}</Text>} />
            <Checkbox checked={confirmed} onChange={(e) => setConfirmed(e.currentTarget.checked)} disabled={!active}
              label={t('requests.matchConfirm')} description={active.catalogItemId === null ? t('requests.matchConfirmHint') : t('requests.matchConfirmSimilarHint')} error={errors.match_confirmed?.[0]} />
            <Group justify="flex-end">
              <Button variant="default" onClick={onClose}>{t('common.close')}</Button>
              <Button onClick={() => reserve.mutate()} loading={reserve.isPending} disabled={!active || !confirmed || !(Number(quantity) > 0)}>{t('requests.reserve')}</Button>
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
