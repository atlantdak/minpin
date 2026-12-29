import * as React from 'react';

export type AvatarSize = 'xs' | 'sm' | 'md' | 'lg';

export interface AvatarProps {
  name: string;
  src?: string | null;
  size?: AvatarSize;
  className?: string;
}

function initials(name: string): string {
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0]?.toUpperCase() ?? '')
    .join('');
}

export const Avatar = React.forwardRef<HTMLSpanElement, AvatarProps>(
  ({ name, src, size = 'md', className }, ref) => {
    const cls = ['avatar', `avatar--${size}`, className].filter(Boolean).join(' ');
    return (
      <span ref={ref} className={cls} role={src ? undefined : 'img'} aria-label={src ? undefined : name}>
        {src ? (
          <img src={src} alt={name} />
        ) : (
          <span className="avatar__initials" aria-hidden="true">{initials(name)}</span>
        )}
      </span>
    );
  },
);
Avatar.displayName = 'Avatar';
