import styles from '../../styles/ui.module.css';

export function Button({ variant = 'primary', children, className = '', ...props }) {
  const cls = [
    styles.btn,
    variant === 'secondary' ? styles.btnSecondary : styles.btnPrimary,
    className,
  ].filter(Boolean).join(' ');
  return <button class={cls} {...props}>{children}</button>;
}
