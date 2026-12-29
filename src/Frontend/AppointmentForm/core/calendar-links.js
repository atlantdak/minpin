// "Add to calendar" for the visits of a booking that was just made. The same links as
// CustomerPages/CalendarLinks.php gives on the page of the booking.

/** @typedef {{title: string, startGmt: string, endGmt: string, location?: string}} Visit */

/** '2026-09-21T09:00:00Z' → '20260921T090000Z' */
const stamp = (iso) => new Date(iso).toISOString().replace(/[-:]|\.\d+/g, '');

export function googleLink({ title, startGmt, endGmt, location = '' }) {
  return `https://calendar.google.com/calendar/render?${new URLSearchParams({
    action: 'TEMPLATE', text: title, dates: `${stamp(startGmt)}/${stamp(endGmt)}`, location,
  })}`;
}

export function yahooLink({ title, startGmt, endGmt, location = '' }) {
  return `https://calendar.yahoo.com/?${new URLSearchParams({
    v: '60', title, st: stamp(startGmt), et: stamp(endGmt), in_loc: location,
  })}`;
}

/** RFC 5545: special characters of a text, and lines of at most 75 bytes. */
const escape = (text) => text.replace(/([\\;,])/g, '\\$1').replace(/\r?\n/g, '\\n');

function fold(line) {
  const size = (char) => new TextEncoder().encode(char).length;
  let folded = '';
  let bytes = 0;
  for (const char of line) {
    if (bytes + size(char) > 75) {
      folded += '\r\n ';
      bytes = 1;
    }
    folded += char;
    bytes += size(char);
  }
  return folded;
}

/** One .ics file with every visit. @param {Visit[]} visits @param {string} uid of the booking */
export function calendarFile(visits, uid, host = window.location.hostname) {
  const lines = visits.flatMap(({ title, startGmt, endGmt, location = '' }, i) => [
    'BEGIN:VEVENT',
    `DTSTAMP:${stamp(new Date().toISOString())}`,
    `UID:${uid}-${i + 1}@${host}`,
    `DTSTART:${stamp(startGmt)}`,
    `DTEND:${stamp(endGmt)}`,
    `SUMMARY:${escape(title)}`,
    `LOCATION:${escape(location)}`,
    'END:VEVENT',
  ]);
  return `${['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Appointments//Booking form//EN', ...lines, 'END:VCALENDAR'].map(fold).join('\r\n')}\r\n`;
}
