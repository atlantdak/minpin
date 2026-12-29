// The brand of the app: the mascot and the name, or the logo of another brand. Pictures of another brand
// are shown only through <img>, so an SVG can neither run scripts nor touch the page.
import React, { useState } from 'react';
import { brand } from '@core/brand';
import { MascotIcon } from './Mascot';

/** The small square sign, for the rail and the phone bar. */
export function BrandIcon() {
  const { hasMascot, icon, sign } = brand();
  const [broken, setBroken] = useState(false);
  if (hasMascot) return <MascotIcon />;
  const picture = icon !== '' && !broken;
  return (
    <img
      className={picture ? 'brand-icon brand-icon--picture' : 'brand-icon'}
      src={picture ? icon : sign}
      alt=""
      width={36}
      height={36}
      onError={() => setBroken(true)}
    />
  );
}

/** The brand at the top of the menu. `compact` is the rail, where a logo of any width has no room. */
export function BrandMark({ compact }: { compact: boolean }) {
  const { name, logo } = brand();
  const [broken, setBroken] = useState(false);
  if (logo && !broken && !compact) {
    return <img className="app-brand__logo" src={logo} alt={name} onError={() => setBroken(true)} />;
  }
  return (
    <>
      <BrandIcon />
      <span className="app-brand__text" title={name}>{name}</span>
    </>
  );
}
