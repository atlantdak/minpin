import { useRef, useState } from 'preact/hooks';
import { __, sprintf } from '../../core/i18n.js';
import { attachFiles, detachFile, sizeText } from '../../../shared/attachedFiles.ts';
import ui from '../../styles/ui.module.css';
import styles from '../../styles/file-field.module.css';

const UNITS = {
  kb: (n) => sprintf(/* translators: %s: number of kilobytes. */ __('%s KB', 'minpin'), n),
  mb: (n) => sprintf(/* translators: %s: number of megabytes. */ __('%s MB', 'minpin'), n),
};

function problemText(problem, name, rules) {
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

/** A question answered with files; each is sent as soon as it is chosen. */
export function FileField({ field, id, name, notes, files = [], state, target, client, onChange }) {
  const rules = field.file;
  const [problems, setProblems] = useState([]);
  const [said, setSaid] = useState('');
  const [over, setOver] = useState(false);
  const input = useRef(null);

  function attach(picked) {
    if (picked.length === 0) return;
    setProblems([]);
    setSaid('');
    attachFiles({
      picked: [...picked], field, attached: files, client, onChange,
      onProblem: (problem, file) => setProblems((all) => [...all, problemText(problem, file.name, rules)]),
      onAttached: (file) => setSaid(sprintf(/* translators: %s: name of a file. */ __('“%s” is attached.', 'minpin'), file.name)),
    });
  }

  function remove(file) {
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
    <div class={ui.fieldGroup}>
      <label class={ui.label} for={id} id={`${id}-label`}>{name}</label>
      {files.length > 0 && (
        <ul class={styles.files} aria-labelledby={`${id}-label`}>
          {files.map((file) => (
            <li key={file.id} class={styles.file}>
              <span class={styles.about}>
                <span class={styles.name}>{file.name}</span>
                {file.key
                  ? <span class={styles.size}>{sizeText(file.size, UNITS)}</span>
                  : <progress class={styles.progress} max={1} value={file.sent} aria-label={sprintf(/* translators: %s: name of a file. */ __('Uploading “%s”', 'minpin'), file.name)} />}
              </span>
              <button type="button" class={styles.remove} aria-label={sprintf(/* translators: %s: name of a file. */ __('Remove “%s”', 'minpin'), file.name)} onClick={() => remove(file)}>
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="m4 4 8 8M12 4l-8 8" /></svg>
              </button>
            </li>
          ))}
        </ul>
      )}
      <label
        class={`${styles.drop} ${over ? styles.over : ''} ${target !== undefined ? styles.wrong : ''}`}
        onDragOver={(e) => { e.preventDefault(); setOver(true); }}
        onDragLeave={() => setOver(false)}
        onDrop={(e) => { e.preventDefault(); setOver(false); attach(e.dataTransfer.files); }}
      >
        <input
          ref={input} id={id} type="file" class={styles.input} accept={rules.accept} multiple={rules.max_files > 1}
          {...state} aria-labelledby={`${id}-label ${id}-choose`} data-wrong={target}
          aria-describedby={[`${id}-limits`, state['aria-describedby']].filter(Boolean).join(' ')}
          onChange={(e) => {
            attach(e.target.files);
            // The same file can be chosen again.
            e.target.value = '';
          }}
        />
        <span id={`${id}-choose`} class={styles.choose}>
          {rules.max_files === 1 && files.length > 0 ? __('Replace the file', 'minpin') : __('Choose a file', 'minpin')}
        </span>
        <span class={styles.hint} aria-hidden="true">{__('or drop it here', 'minpin')}</span>
      </label>
      <p id={`${id}-limits`} class={styles.limits}>{limits}</p>
      <p role="status" class={styles.srOnly}>{said}</p>
      {notes}
      <div class={styles.problems} role="alert">{problems.map((text, i) => <p key={i} class={ui.errorText}>{text}</p>)}</div>
    </div>
  );
}
