# MinPin – Appointment Booking & Scheduling

[MinPin](https://minpin.kishkin.dev/) is a free appointment booking plugin for WordPress. Clients choose a service, a person
and a free time from their phone, and your team sees every visit in one calendar. Made for salons, barbershops, clinics,
studios, tutors and anyone else who works by appointment.

**Website:** [minpin.kishkin.dev](https://minpin.kishkin.dev/) · **Download:** [Releases](https://github.com/atlantdak/minpin/releases) · **Help:** [Support](https://minpin.kishkin.dev/support/)

## Features

- A step-by-step booking form as a block or a shortcode, with five looks and your own colors.
- A team calendar by day, week and month, weekly schedules, breaks, days off and several locations.
- Deposits or full payment with Stripe and PayPal, or payment on site.
- Confirmation and reminder emails, Google Calendar for each employee, roles, analytics.
- One-button move from Amelia, Bookly, LatePoint and MotoPress Appointment.
- No limit on bookings, services, employees or locations.

The form, the emails and the panel are written in English and translated into German, Spanish, French, Italian, Greek,
Ukrainian and Russian. Once MinPin is in the WordPress.org directory, WordPress installs the translations by itself. Until
then take `minpin-languages-1.0.0.zip` from [Releases](https://github.com/atlantdak/minpin/releases) and unpack it into
`wp-content/languages/plugins`.

## Getting started

1. Download the zip from [Releases](https://github.com/atlantdak/minpin/releases) and upload it in **Plugins > Add New > Upload Plugin**.
2. Open **MinPin** in the admin menu and add a location, a service and an employee with working hours.
3. Add the **Appointment Form** block to a page.

## Add-ons

The plugin is complete on its own. Paid add-ons extend it: see [add-ons and pricing](https://minpin.kishkin.dev/#pricing).

## About this repository

This is the **public release mirror** of the plugin: one commit for each version, with exactly the files of its zip. MinPin is
not in the WordPress.org directory yet, so the first version here is a release candidate. The scripts in `assets/js` are built
from the readable sources in `src/Frontend` with `npm ci --legacy-peer-deps` and `npm run build`.

Day-to-day development happens in a separate repository, so:

- **Bug reports and feature requests** are welcome in [Issues](https://github.com/atlantdak/minpin/issues) or on the
  [support page](https://minpin.kishkin.dev/support/).
- **Pull requests** are read and appreciated, but are not merged here directly: a useful change is re-applied upstream and
  ships in the next release, with credit.

## Requirements

WordPress 6.5+, PHP 8.1+ with bcmath, MySQL 5.7.5+ or MariaDB 10.0.2+.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
