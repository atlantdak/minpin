/**
 * Files attached to a question of the type "file": the same for the booking form and the admin.
 * A file is sent as soon as it is chosen; the answer to the question is the keys of the sent ones.
 */
import type { Sending, SendingError } from './sendForm';

export interface FileRules {
  /** Names of the types for people: "JPG". */
  types: string[];
  /** As in the "accept" of a file input. */
  accept: string;
  max_size: number;
  max_files: number;
  upload: string;
}

export interface AttachedFile {
  id: number;
  name: string;
  size: number;
  /** The part that is sent, from 0 to 1. */
  sent: number;
  /** Given by the server when it has the whole file. */
  key?: string;
  cancel: () => void;
}

export interface FileClient {
  upload: (path: string, form: FormData, onProgress: (sent: number) => void) => Sending;
  delete: (path: string) => Promise<unknown>;
}

/** Why a file is not attached; `message` is the answer of the server. */
export type FileProblem = 'type' | 'size' | 'count' | 'failed' | { message: string };

interface Attaching {
  picked: File[];
  field: { name: string; file: FileRules };
  attached: readonly AttachedFile[];
  client: FileClient;
  onChange: (update: (files: AttachedFile[]) => AttachedFile[]) => void;
  onProblem: (problem: FileProblem, file: File) => void;
  onAttached: (file: File) => void;
}

let lastId = 0;

/** By the name only; the server looks into the file. */
function isTaken(name: string, accept: string): boolean {
  return accept.split(',').some((part) => part.startsWith('.') && name.toLowerCase().endsWith(part));
}

export function attachFiles({ picked, field, attached, client, onChange, onProblem, onAttached }: Attaching): void {
  const rules = field.file;
  // The only file is replaced by the new one.
  const replaces = rules.max_files === 1;
  let room = replaces ? 1 : rules.max_files - attached.length;

  for (const file of picked) {
    if (!isTaken(file.name, rules.accept)) {
      onProblem('type', file);
      continue;
    }
    if (file.size > rules.max_size) {
      onProblem('size', file);
      continue;
    }
    if (room === 0) {
      onProblem('count', file);
      return;
    }
    room -= 1;

    const id = ++lastId;
    const update = (more: Partial<AttachedFile>) => onChange((files) => files.map((f) => (f.id === id ? { ...f, ...more } : f)));
    const form = new FormData();
    form.append('field', field.name);
    form.append('file', file);
    const { done, cancel } = client.upload(rules.upload, form, (sent) => update({ sent }));
    if (replaces) attached.forEach((old) => detachFile(old, rules, client));
    onChange((files) => [...(replaces ? [] : files), { id, name: file.name, size: file.size, sent: 0, cancel }]);
    done.then(
      ({ key }) => {
        update({ sent: 1, key: String(key) });
        onAttached(file);
      },
      ({ status, message }: SendingError) => {
        onChange((files) => files.filter((f) => f.id !== id));
        // 413 without words is the limit of the web server.
        onProblem(message !== '' ? { message } : status === 413 ? 'size' : 'failed', file);
      },
    );
  }
}

/** Stops the sending, or tells the server to forget the file; what it misses, it deletes itself later. */
export function detachFile(file: AttachedFile, rules: FileRules, client: FileClient): void {
  if (file.key === undefined) file.cancel();
  else client.delete(`${rules.upload}/${file.key}`).catch(() => {});
}

export const isSending = (files: unknown): boolean => Array.isArray(files) && files.some((f) => typeof f === 'object' && f.key === undefined);

export const keysOf = (files: readonly AttachedFile[]): string[] => files.flatMap((f) => f.key ?? []);

/** "1.2 MB", in the words of the caller; the number stays on the line of its unit. */
export function sizeText(bytes: number, unit: { kb: (n: string) => string; mb: (n: string) => string }): string {
  const mb = bytes / (1024 * 1024);
  const text = mb < 1
    ? unit.kb(String(Math.max(1, Math.round(bytes / 1024))))
    : unit.mb(String(mb >= 10 ? Math.floor(mb) : Math.floor(mb * 10) / 10));
  return text.replace(' ', '\u00a0');
}
