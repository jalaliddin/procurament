export const EDO_MAX_FILES = 10;
/** nginx `client_max_body_size 26m` — jami hajm 25 MB dan oshmasligi kerak. */
export const EDO_MAX_TOTAL_BYTES = 25 * 1024 * 1024;

export type EdoFilesError = 'requests.edo.filesRequired' | 'requests.edo.tooMany' | 'requests.edo.tooLarge';

export function validateEdoFiles(files: File[]): EdoFilesError | null {
  if (files.length === 0) return 'requests.edo.filesRequired';
  if (files.length > EDO_MAX_FILES) return 'requests.edo.tooMany';
  if (files.reduce((sum, f) => sum + f.size, 0) > EDO_MAX_TOTAL_BYTES) return 'requests.edo.tooLarge';
  return null;
}
