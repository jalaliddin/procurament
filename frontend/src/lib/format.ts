import dayjs from 'dayjs';
import utc from 'dayjs/plugin/utc';
import timezone from 'dayjs/plugin/timezone';
import relativeTime from 'dayjs/plugin/relativeTime';
import 'dayjs/locale/uz-latn';

dayjs.extend(utc);
dayjs.extend(timezone);
dayjs.extend(relativeTime);
dayjs.locale('uz-latn');

export const DISPLAY_TZ = 'Asia/Tashkent';

const NBSP = '\u00a0';

function groupThousands(int: string): string {
  return int.replace(/\B(?=(\d{3})+(?!\d))/g, NBSP);
}

/** "12500000.5" → "12 500 000,50 so‘m" (float ishlatmasdan, satr sifatida) */
export function formatMoney(value: string | number | null | undefined, currency = 'UZS', withCurrency = true): string {
  if (value === null || value === undefined || value === '') return '—';
  const str = typeof value === 'number' ? value.toFixed(2) : value;
  const negative = str.startsWith('-');
  const [int, frac = ''] = str.replace('-', '').split('.');
  const result = `${negative ? '-' : ''}${groupThousands(int || '0')},${(frac + '00').slice(0, 2)}`;
  if (!withCurrency) return result;
  return `${result}${NBSP}${currency === 'UZS' ? 'so‘m' : currency}`;
}

/** Miqdor: "10.000" → "10", "2.500" → "2,5" */
export function formatQty(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') return '—';
  const str = typeof value === 'number' ? String(value) : value;
  const negative = str.startsWith('-');
  const [int, frac = ''] = str.replace('-', '').split('.');
  const trimmed = frac.replace(/0+$/, '');
  return `${negative ? '-' : ''}${groupThousands(int || '0')}${trimmed ? ',' + trimmed : ''}`;
}

/** ISO sana-vaqt (UTC) yoki faqat sana → DD.MM.YYYY */
export function formatDate(value: string | null | undefined): string {
  if (!value) return '—';
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return dayjs(value).format('DD.MM.YYYY');
  return dayjs.utc(value).tz(DISPLAY_TZ).format('DD.MM.YYYY');
}

export function formatDateTime(value: string | null | undefined): string {
  if (!value) return '—';
  return dayjs.utc(value).tz(DISPLAY_TZ).format('DD.MM.YYYY HH:mm');
}

/** Bugungi sana Toshkent vaqti bo‘yicha (YYYY-MM-DD) */
export function todayTashkent(): string {
  return dayjs().tz(DISPLAY_TZ).format('YYYY-MM-DD');
}

/** Date obyekti / satr → API uchun YYYY-MM-DD */
export function toApiDate(value: Date | string | null | undefined): string | null {
  if (!value) return null;
  return dayjs(value).format('YYYY-MM-DD');
}

export const MONTHS = [
  'Yanvar', 'Fevral', 'Mart', 'Aprel', 'May', 'Iyun',
  'Iyul', 'Avgust', 'Sentabr', 'Oktabr', 'Noyabr', 'Dekabr',
];

export function monthName(month: number | null | undefined): string {
  return month ? MONTHS[month - 1] ?? '—' : '—';
}

export function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

/** Satrdagi sonni bcmath’siz xavfsiz ko‘paytirish (faqat UI ko‘rsatish uchun; server qayta hisoblaydi). */
export function multiplyToString(qty: string | number, price: string | number): string {
  const q = Number(qty) || 0;
  const p = Number(price) || 0;
  return (Math.round(q * p * 100) / 100).toFixed(2);
}

/** Grafik o‘qlari uchun qisqa summa: 1 250 000 → "1,3 mln" */
export function formatCompact(value: number | string | null | undefined): string {
  const n = Number(value ?? 0);
  if (!Number.isFinite(n)) return '—';
  const abs = Math.abs(n);
  const fmt = (v: number, unit: string) => `${(Math.round(v * 10) / 10).toString().replace('.', ',')}${NBSP}${unit}`;
  if (abs >= 1e12) return fmt(n / 1e12, 'trln');
  if (abs >= 1e9) return fmt(n / 1e9, 'mlrd');
  if (abs >= 1e6) return fmt(n / 1e6, 'mln');
  if (abs >= 1e3) return fmt(n / 1e3, 'ming');
  return String(Math.round(n));
}

/** Butun son: 12345 → "12 345" */
export function formatInt(value: number | string | null | undefined): string {
  if (value === null || value === undefined || value === '') return '—';
  return groupThousands(String(Math.trunc(Number(value))));
}
