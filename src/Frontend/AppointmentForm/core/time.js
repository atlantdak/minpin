/**
 * A time written the way WordPress is set up (Settings → General): the letters of PHP date() that
 * stand for a time, "\" before a letter that is only text.
 *
 * @param {string} time 'HH:mm'
 * @param {{time_format?: string, meridiem?: Record<string, string>}} [settings]
 */
export function formatTime(time, { time_format: format = 'H:i', meridiem = {} } = {}) {
  const [hours, minutes] = time.split(':');
  const hour = Number(hours);
  const half = hour < 12 ? 'am' : 'pm';
  const short = hour % 12 || 12;
  const parts = {
    a: meridiem[half] ?? half,
    A: meridiem[half.toUpperCase()] ?? half.toUpperCase(),
    g: short,
    h: String(short).padStart(2, '0'),
    G: hour,
    H: hours,
    i: minutes,
    s: '00',
  };
  return format.replace(/\\(.)|[aAgGhHis]/g, (letter, text) => text ?? parts[letter]);
}

/** "10:00", or "10:00 – 11:00" where the site shows when the visit ends. "am" stays on the line of its time. */
export function timeLabel(time, endTime, settings) {
  const write = (one) => formatTime(one, settings).replaceAll(' ', '\u00a0');
  return settings?.show_end_time && endTime ? `${write(time)} – ${write(endTime)}` : write(time);
}
