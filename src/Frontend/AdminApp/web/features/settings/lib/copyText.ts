// Copies the text of a read-only field. navigator.clipboard exists only on
// https; elsewhere the browser copies the selection.
export async function copyFrom(input: HTMLInputElement | HTMLTextAreaElement): Promise<boolean> {
  try {
    if (navigator.clipboard) {
      await navigator.clipboard.writeText(input.value);
      return true;
    }
  } catch {
    // Refused (permissions): try the selection.
  }
  input.select();
  try {
    return document.execCommand('copy');
  } catch {
    return false;
  }
}
