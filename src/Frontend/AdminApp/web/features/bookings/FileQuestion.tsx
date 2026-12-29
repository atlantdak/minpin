// A question answered with files; each is sent as soon as it is chosen.
import React, { useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { AddonField } from '@core/types/boot-payload';
import { useRestClient } from '@web/providers/RestClientProvider';
import { Button } from '@web/components/ui/Button';
import { IconX } from '@web/components/ui/Icons';
import {
  attachFiles, detachFile, sizeText, type AttachedFile, type FileProblem, type FileRules,
} from '../../../../shared/attachedFiles';

const UNITS = {
  kb: (n: string) => sprintf(/* translators: %s: number of kilobytes. */ __('%s KB', 'minpin'), n),
  mb: (n: string) => sprintf(/* translators: %s: number of megabytes. */ __('%s MB', 'minpin'), n),
};

function problemText(problem: FileProblem, name: string, rules: FileRules): string {
  switch (problem) {
    case 'type':
      return sprintf(/* translators: 1: name of a file, 2: types of files: "JPG, PDF". */ __('“%1$s” was not attached. Use a file of these types: %2$s.', 'minpin'), name, rules.types.join(', '));
    case 'size':
      return sprintf(/* translators: 1: name of a file, 2: "10 MB". */ __('“%1$s” is too large. The limit is %2$s.', 'minpin'), name, sizeText(rules.max_size, UNITS));
    case 'count':
      return sprintf(/* translators: %d: number of files. */ __('Too many files. The limit is %d.', 'minpin'), rules.max_files);
    case 'failed':
      return sprintf(/* translators: %s: name of a file. */ __('“%s” could not be uploaded. Check your connection and choose it again.', 'minpin'), name);
    default:
      return `${name}: ${problem.message}`;
  }
}

export type FilesUpdate = (files: AttachedFile[]) => AttachedFile[];

interface Props {
  field: AddonField & { file: FileRules };
  id: string;
  label: string;
  notes: React.ReactNode;
  describedBy?: string;
  wrong: boolean;
  files: AttachedFile[];
  disabled: boolean;
  onChange: (update: FilesUpdate) => void;
}

export function FileQuestion({ field, id, label, notes, describedBy, wrong, files, disabled, onChange }: Props) {
  const client = useRestClient();
  const rules = field.file;
  const [problems, setProblems] = useState<string[]>([]);
  const [said, setSaid] = useState('');
  const [over, setOver] = useState(false);
  const input = useRef<HTMLInputElement>(null);

  function attach(picked: FileList | null | undefined) {
    if (disabled || !picked || picked.length === 0) return;
    setProblems([]);
    setSaid('');
    attachFiles({
      picked: [...picked], field, attached: files, client, onChange,
      onProblem: (problem, file) => setProblems((all) => [...all, problemText(problem, file.name, rules)]),
      onAttached: (file) => setSaid(sprintf(/* translators: %s: name of a file. */ __('“%s” is attached.', 'minpin'), file.name)),
    });
  }

  function remove(file: AttachedFile) {
    detachFile(file, rules, client);
    onChange((all) => all.filter((f) => f.id !== file.id));
    setProblems([]);
    // Its button is gone.
    setSaid(sprintf(/* translators: %s: name of a file. */ __('“%s” is removed.', 'minpin'), file.name));
    input.current?.focus();
  }

  const limits = [
    rules.types.join(', '),
    sprintf(/* translators: %s: "10 MB". */ __('up to %s', 'minpin'), sizeText(rules.max_size, UNITS)),
    rules.max_files > 1 && sprintf(/* translators: %d: number of files. */ __('files: up to %d', 'minpin'), rules.max_files),
  ].filter(Boolean).join(' · ');

  return (
    <div className="field">
      <label className="field__label" htmlFor={id} id={`${id}-label`}>{label}</label>
      {files.length > 0 && (
        <ul className="nb-files" aria-labelledby={`${id}-label`}>
          {files.map((file) => (
            <li key={file.id} className="nb-files__it">
              <span className="nb-files__about">
                <span>{file.name}</span>
                {file.key
                  ? <span className="field__help">{sizeText(file.size, UNITS)}</span>
                  : <progress className="nb-files__bar" max={1} value={file.sent} aria-label={sprintf(/* translators: %s: name of a file. */ __('Uploading “%s”', 'minpin'), file.name)} />}
              </span>
              <Button variant="ghost" iconOnly aria-label={sprintf(/* translators: %s: name of a file. */ __('Remove “%s”', 'minpin'), file.name)} onClick={() => remove(file)}>
                <IconX size={16} />
              </Button>
            </li>
          ))}
        </ul>
      )}
      <label
        className={`nb-drop${over ? ' nb-drop--over' : ''}${wrong ? ' nb-drop--wrong' : ''}`}
        onDragOver={(e) => { e.preventDefault(); setOver(!disabled); }}
        onDragLeave={() => setOver(false)}
        onDrop={(e) => { e.preventDefault(); setOver(false); attach(e.dataTransfer?.files); }}
      >
        <input
          ref={input}
          id={id}
          type="file"
          className="visually-hidden"
          accept={rules.accept}
          multiple={rules.max_files > 1}
          disabled={disabled}
          aria-labelledby={`${id}-label ${id}-choose`}
          aria-describedby={[`${id}-limits`, describedBy].filter(Boolean).join(' ')}
          aria-invalid={wrong || undefined}
          onChange={(e) => {
            const picker = e.target as HTMLInputElement;
            attach(picker.files);
            // The same file can be chosen again.
            picker.value = '';
          }}
        />
        <span id={`${id}-choose`} className="nb-drop__choose">
          {rules.max_files === 1 && files.length > 0 ? __('Replace the file', 'minpin') : __('Choose a file', 'minpin')}
        </span>
        <span className="nb-drop__hint" aria-hidden="true">{__('or drop it here', 'minpin')}</span>
      </label>
      <p id={`${id}-limits`} className="field__help">{limits}</p>
      <p role="status" className="visually-hidden">{said}</p>
      {notes}
      <div role="alert">{problems.map((text, i) => <p key={i} className="field__error">{text}</p>)}</div>
    </div>
  );
}
