// src/Frontend/AdminApp/web/features/overview/widgets/KpiStripWidget.tsx
import React from 'react';
import { __ } from '@wordpress/i18n';
import type { KpiTile } from '../kpiTiles';
import { Sparkline } from './Sparkline';
import { Link } from '@web/router/Link';
import { useCanOpenModule } from '@web/capabilities/useCanOpenModule';
import { IconChevronRight } from '@web/components/ui/Icons';

const TONES: Record<KpiTile['tone'], string> = {
  up: 'text-success-ink',
  down: 'text-error-ink',
  warn: 'text-warning-ink',
  plain: 'text-ink-muted',
};

function TileContent({ item, linked }: { item: KpiTile; linked: boolean }) {
  return (
    <>
      <span className="ov-kpi__label">{item.label}</span>
      {linked && <span className="ov-kpi__go"><IconChevronRight size={16} /></span>}
      {/* Вес 500, а не 700: крупные числа не жирные — работает размер. Не заголовок:
          число под h1 ломало порядок заголовков страницы. */}
      <span className="ov-kpi__num" style={{ '--len': String(item.value).length } as React.CSSProperties}>{item.value}</span>
      {item.trend && <Sparkline values={item.trend} />}
      {item.note && <span className={`ov-kpi__note ${TONES[item.tone]}`}>{item.note}</span>}
    </>
  );
}

/** Two cards: the numbers that open a list first, then the ones that only inform. */
export function KpiStripWidget({ items }: { items: KpiTile[] }) {
  const canOpen = useCanOpenModule();
  if (items.length === 0) return null;
  const groups = [items.filter((item) => item.to), items.filter((item) => !item.to)].filter((group) => group.length > 0);

  return (
    <section className="ov-kpi-groups" aria-label={__('Key numbers', 'minpin')}>
      {groups.map((group) => (
        <div key={group[0].id} className="ov-kpis" data-count={group.length} style={{ '--n': group.length } as React.CSSProperties}>
          {group.map((item) => (item.to && canOpen('bookings') ? (
            <Link key={item.id} to={item.to} className="ov-kpi ov-kpi--link">
              <TileContent item={item} linked />
            </Link>
          ) : (
            <div key={item.id} className="ov-kpi">
              <TileContent item={item} linked={false} />
            </div>
          )))}
        </div>
      ))}
    </section>
  );
}
