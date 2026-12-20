import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MantineProvider } from '@mantine/core';
import { DatesProvider } from '@mantine/dates';
import { Notifications } from '@mantine/notifications';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { vi } from 'vitest';
import { mockApi } from '@/test/api-mock';
import { theme } from '@/theme';
import type { PurchaseRequest } from '@/types/api';
import { SendToSscModal } from './SendToSscModal';

const request = { id: 7, status: 'procurement_agreed' } as PurchaseRequest;
const pdf = (name: string, mb: number) => new File([new Uint8Array(mb * 1024 * 1024)], name, { type: 'application/pdf' });

function setup() {
  const onClose = vi.fn();
  const onDone = vi.fn();
  const view = render(
    <MantineProvider theme={theme}>
      <DatesProvider settings={{ locale: 'uz-latn', firstDayOfWeek: 1 }}>
        <QueryClientProvider client={new QueryClient({ defaultOptions: { mutations: { retry: false } } })}>
          <Notifications />
          <SendToSscModal request={request} onClose={onClose} onDone={onDone} />
        </QueryClientProvider>
      </DatesProvider>
    </MantineProvider>,
  );
  return { onClose, onDone, view };
}

async function fill(files: File[]) {
  const user = userEvent.setup();
  const input = document.querySelector('input[type="file"]') as HTMLInputElement;
  await user.upload(input, files);
  await user.type(screen.getByLabelText(/Xat raqami/), '12-345');
  await user.click(screen.getByRole('button', { name: 'SSCga yuborish' }));
}

describe('SendToSscModal', () => {
  it('jami 25 MB dan katta fayllarda so‘rov yuborilmaydi va xabar chiqadi', async () => {
    const api = mockApi({});
    setup();
    await fill([pdf('a.pdf', 13), pdf('b.pdf', 13)]);

    expect(await screen.findByText('Fayllarning umumiy hajmi 25 MB dan oshmasligi kerak')).toBeInTheDocument();
    expect(api.called('POST', '/purchase-requests/7/send-to-ssc')).toBe(false);
  });

  it('422 `files.1` xatosi fayl maydoni ostida ko‘rsatiladi', async () => {
    mockApi({
      'POST /purchase-requests/7/send-to-ssc': { status: 422, data: { message: 'Xato', code: 'validation_failed', errors: { 'files.1': ['Ikkinchi fayl turi ruxsat etilmagan'] } } },
    });
    const { onDone } = setup();
    await fill([pdf('a.pdf', 1), pdf('b.exe', 1)]);

    expect(await screen.findByText('Ikkinchi fayl turi ruxsat etilmagan')).toBeInTheDocument();
    expect(onDone).not.toHaveBeenCalled();
  });

  it('409 da onDone va onClose chaqiriladi', async () => {
    mockApi({
      'POST /purchase-requests/7/send-to-ssc': { status: 409, data: { message: 'Holat o‘zgargan', code: 'status_changed' } },
    });
    const { onDone, onClose } = setup();
    await fill([pdf('a.pdf', 1)]);

    await waitFor(() => expect(onDone).toHaveBeenCalledTimes(1));
    expect(onClose).toHaveBeenCalledTimes(1);
  });
});
