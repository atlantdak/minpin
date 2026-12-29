import styles from '../../styles/ui.module.css';

export function Spinner({ center = false }) {
  if (center) return <div class={styles.spinnerCenter}><div class={styles.spinner} /></div>;
  return <div class={styles.spinner} />;
}
