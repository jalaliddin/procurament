/** Jadval ustunida badge matni kesilmasin (Mantine standarti — ellipsis bilan qisqartirish). */
export const FULL_BADGE_STYLES = {
  root: { maxWidth: 'none', flexShrink: 0, overflow: 'visible' },
  label: { overflow: 'visible', textOverflow: 'clip' },
} as const;
