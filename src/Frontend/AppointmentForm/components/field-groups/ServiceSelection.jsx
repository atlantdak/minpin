import { useState } from 'preact/hooks';
import { __, sprintf } from '../../core/i18n.js';
import { depositLabel, priceLabel } from '../../core/price-calculator.js';
import { peopleLabel, peopleRange } from '../../core/cart.js';
import { Choices } from '../ui/Choices.jsx';
import { Icon } from '../ui/Icon.jsx';
import { Select } from '../ui/Select.jsx';
import { termsRange } from '../../core/own-terms.js';
import { paysOnline } from '../PaymentStep.jsx';
import groups from '../../styles/field-groups.module.css';
import ui from '../../styles/ui.module.css';
import styles from '../../styles/services.module.css';

/** A longer list is opened by a button, so that the rest of the step stays in sight. */
const SHOWN = { list: 5, tiles: 6 };
/** A list longer than this folds up to the chosen service. */
const FOLDS = 3;
/** With more services than this they can be searched. */
const SEARCHED = 10;

const plain = (text) => (text || '').toLocaleLowerCase();

function durationText(minutes) {
  if (!(minutes[0] > 0)) return null;
  return minutes.length > 1
    ? sprintf(/* translators: 1: fewest, 2: most minutes. */ __('%1$d–%2$d min', 'minpin'), minutes[0], minutes[1])
    : sprintf(/* translators: %d: minutes. */ __('%d min', 'minpin'), minutes[0]);
}

function Service({ service, employees, settings, selected, onSelect }) {
  const { prices, minutes } = termsRange(service, employees);
  const price = priceLabel(prices[0], settings);
  const people = peopleRange(service);
  return (
    <button type="button" class={styles.service} aria-pressed={selected} onClick={() => onSelect(service.id)}>
      {service.image_url && <img class={styles.image} src={service.image_url} alt="" loading="lazy" />}
      <span class={styles.info}>
        <span class={styles.name}>{service.name}</span>
        <span class={styles.facts}>
          {durationText(minutes) && <span>{durationText(minutes)}</span>}
          {people.max > 1 && <span>{peopleLabel(service, people.min === people.max ? people.max : `${people.min}–${people.max}`)}</span>}
          {service.deposit && paysOnline(settings) && <span>{depositLabel(service.deposit, settings)}</span>}
        </span>
        {service.description && <span class={styles.about}>{service.description}</span>}
      </span>
      <span class={styles.price}>
        <span>{prices.length > 1 ? sprintf(/* translators: %s: the lowest price. */ __('From %s', 'minpin'), price) : price}</span>
        {people.max > 1 && service.multiply_price && prices[prices.length - 1] > 0 && <span class={styles.per}>{__('per person', 'minpin')}</span>}
      </span>
      <span class={styles.mark}><Icon name="check" size={14} /></span>
    </button>
  );
}

/** @param {{ category?: {options: Array<{id: number, name: string}>, value: number|null, onChange: (id: number|null) => void} }} props category — the filter above the list; unfolded — the whole list also after a choice */
export function ServiceSelection({ services, employees = [], selectedId, onSelect, settings, disabled, labels = {}, category, view = {}, unfolded = false }) {
  const [opened, setOpened] = useState(false);
  const [choosing, setChoosing] = useState(false);
  const [query, setQuery] = useState('');
  const chosen = services.find((s) => s.id === selectedId);
  const folded = Boolean(chosen) && !choosing && !unfolded && services.length > FOLDS;
  const words = plain(query).split(/\s+/).filter(Boolean);
  const found = words.length === 0 ? services : services.filter((s) => words.every((word) => plain(`${s.name} ${s.description || ''}`).includes(word)));
  const limit = SHOWN[view.service_view] || SHOWN.list;
  // One hidden service is not worth a button, and the chosen one is always in sight.
  const short = !opened && found.length > limit + 1 && found.findIndex((s) => s.id === selectedId) < limit;
  const shown = folded ? [chosen] : found.slice(0, short ? limit : undefined);
  const select = (id) => { setChoosing(false); setQuery(''); onSelect(id); };
  const filter = category && {
    label: labels.category || __('Category', 'minpin'),
    options: category.options.map(({ id, name }) => ({ value: String(id), label: name })),
    value: category.value ? String(category.value) : '',
  };
  const pick = (value) => {
    setOpened(false);
    category.onChange(value ? Number(value) : null);
  };
  const all = __('All services', 'minpin');
  return (
    <div class={`${groups.group} ${disabled ? groups.groupDisabled : ''}`}>
      <h3 class={groups.groupTitle} data-own={labels.service ? '' : undefined}>{labels.service || __('Choose a Service', 'minpin')}</h3>
      {!folded && filter && (view.choices === 'dropdown'
        ? <Select {...filter} placeholder={all} onChange={(e) => pick(e.target.value)} />
        : <Choices {...filter} chips options={[{ value: '', label: all }, ...filter.options]} onChange={pick} />)}
      {!folded && services.length > SEARCHED && (
        <input type="search" class={`${ui.input} ${styles.search}`} value={query} onInput={(e) => setQuery(e.target.value)} placeholder={__('Find a service', 'minpin')} aria-label={__('Find a service', 'minpin')} />
      )}
      <div class={view.service_view === 'tiles' && !folded ? styles.tiles : styles.list}>
        {shown.map((service) => (
          <Service key={service.id} service={service} employees={employees} settings={settings} selected={service.id === selectedId} onSelect={select} />
        ))}
      </div>
      {found.length === 0 && <p class={styles.nothing} role="status">{__('No services found.', 'minpin')}</p>}
      {folded && <button type="button" class={ui.link} onClick={() => setChoosing(true)}>{__('Choose another service', 'minpin')}</button>}
      {!folded && short && (
        <button type="button" class={ui.link} onClick={() => setOpened(true)}>
          {sprintf(/* translators: %d: number of services, always more than 6. */ __('Show all %d services', 'minpin'), found.length)}
        </button>
      )}
    </div>
  );
}
