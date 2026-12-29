/** Hands the file to the browser as a download. */
export function saveFile(file: Blob, fileName: string): void {
  const url = URL.createObjectURL(file);
  const link = document.createElement('a');
  link.href = url;
  link.download = fileName;
  document.body.appendChild(link);
  link.click();
  link.remove();
  // Later, not now: Safari reads the address after click() has returned.
  window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

export function saveCsv(parts: string[], fileName: string): void {
  saveFile(new Blob(parts, { type: 'text/csv;charset=utf-8' }), fileName);
}
