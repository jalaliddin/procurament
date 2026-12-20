import { describe, expect, it } from 'vitest';
import { validateEdoFiles } from './edoFiles';

const f = (bytes: number) => new File([new Uint8Array(bytes)], 'x.pdf', { type: 'application/pdf' });

describe('validateEdoFiles', () => {
  it('requires at least one file', () => expect(validateEdoFiles([])).toBe('requests.edo.filesRequired'));
  it('limits count', () => expect(validateEdoFiles(Array.from({ length: 11 }, () => f(10)))).toBe('requests.edo.tooMany'));
  it('limits total size', () => expect(validateEdoFiles([f(13 * 1024 * 1024), f(13 * 1024 * 1024)])).toBe('requests.edo.tooLarge'));
  it('accepts valid set', () => expect(validateEdoFiles([f(1000), f(2000)])).toBeNull());
});
