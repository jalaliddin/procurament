/** {page, filter: {status: 'x'}} → {page, 'filter[status]': 'x'}; bo‘sh qiymatlar tashlanadi. */
export function buildParams(params: Record<string, unknown>): Record<string, string | number | boolean> {
  const result: Record<string, string | number | boolean> = {};
  const put = (key: string, value: unknown) => {
    if (value === undefined || value === null || value === '') return;
    if (Array.isArray(value)) {
      if (value.length) result[key] = value.join(',');
      return;
    }
    if (typeof value === 'object') {
      Object.entries(value as Record<string, unknown>).forEach(([k, v]) => put(`${key}[${k}]`, v));
      return;
    }
    result[key] = value as string | number | boolean;
  };
  Object.entries(params).forEach(([k, v]) => put(k, v));
  return result;
}
