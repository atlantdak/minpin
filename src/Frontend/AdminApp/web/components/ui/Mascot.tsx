// src/Frontend/AdminApp/web/components/ui/Mascot.tsx
//
// The mascot of the product; another brand does without it. Pictures are separate files under assets/images/mascot,
// requested by URL only when they are shown — they are not part of the bundle.
// Always decorative: the words next to it carry the meaning, so alt is empty.
import React from 'react';
import { brand } from '@core/brand';
import { useAssetUrl } from '@web/providers/AssetsUrlProvider';

/**
 * wave — an empty list; think — nothing found or a failed load; flat — a small
 * empty spot inside a card; cheer — a booking was created; hero — first run.
 */
export type MascotPose = 'wave' | 'think' | 'flat' | 'cheer' | 'hero';

/** File size in pixels and the height each pose is shown at. */
const POSES: Record<MascotPose, { width: number; height: number; shown: number }> = {
  wave: { width: 368, height: 480, shown: 200 },
  think: { width: 360, height: 480, shown: 180 },
  flat: { width: 363, height: 480, shown: 88 },
  cheer: { width: 358, height: 480, shown: 200 },
  hero: { width: 359, height: 480, shown: 220 },
};

/** Poses with a moving picture; people who asked their system for less motion see the still one. */
const MOVING: MascotPose[] = ['hero'];

/** Poses that are not drawn yet: a laughing puppy does not belong next to an error. */
const NOT_DRAWN: MascotPose[] = ['think'];

const mascotFile = (file: string): string => `images/mascot/${file}`;

export interface MascotProps {
  pose: MascotPose;
  /** Height in pixels when the pose's own size does not fit the place. */
  height?: number;
  className?: string;
  /** Shown under another brand, and when the address of the pictures is unknown. */
  fallback?: React.ReactNode;
}

export function Mascot({ pose, height, className, fallback = null }: MascotProps) {
  const src = useAssetUrl(mascotFile(`${pose}.webp`));
  const moving = useAssetUrl(mascotFile(`${pose}.anim.webp`));
  if (src === null || !brand().hasMascot || NOT_DRAWN.includes(pose)) return <>{fallback}</>;
  const { width: w, height: h, shown } = POSES[pose];
  const size = height ?? shown;
  return (
    <picture style={{ display: 'contents' }}>
      {moving !== null && MOVING.includes(pose) && (
        <source type="image/webp" media="(prefers-reduced-motion: no-preference)" srcSet={moving} />
      )}
      <img
        className={['mascot', className].filter(Boolean).join(' ')}
        src={src}
        alt=""
        // The exact box is known before the file arrives, so nothing jumps.
        width={Math.round((size * w) / h)}
        height={size}
        decoding="async"
      />
    </picture>
  );
}

/** The mascot's head, for the sidebar and the phone bar. Up to 32px the simplified drawing is used. */
export function MascotIcon({ size = 36 }: { size?: number }) {
  const src = useAssetUrl(mascotFile(size > 32 ? 'icon.svg' : 'icon-small.svg'));
  if (src === null) return null;
  return <img className="mascot-icon" src={src} alt="" width={size} height={size} />;
}
