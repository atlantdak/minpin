=== MinPin – Appointment Booking & Scheduling ===
Contributors: atlantdak
Tags: appointment, booking, calendar, scheduling, salon
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Online booking for salons, clinics and studios: a booking form, a team calendar, payments, reminders and analytics in one place.

== Description ==

**Let customers book themselves, day or night. You get a full calendar and fewer phone calls.**

MinPin turns a WordPress site into a booking system for a service business. Customers choose a service, a person and a free time from their phone. Your team sees every visit in one clear panel.

Made for hair and beauty salons, barbershops, clinics, massage and wellness studios, tutors, consultants, repair shops and anyone else who works by appointment.

= Why MinPin =

* **Only real free time is offered.** Working hours, breaks, days off, time between visits and existing bookings are all taken into account.
* **Good on a phone.** Both the booking form and the panel are made for small screens.
* **A panel of its own.** Your team works in one tidy screen at an address of its own, with a light and a dark theme, and does not need the WordPress dashboard. For you it is also a usual page of the dashboard, with a button for the full screen.
* **No limit on bookings, services, employees or locations.**
* **Your data stays on your site.** Outside services are off until you connect them.

= For your customers =

* A step-by-step booking form: service, location, employee, time, details, payment
* Several services in one visit, and several people for group services
* Coupons, and a deposit or the full price paid online
* Confirmation and reminder emails, and cancellation by a link
* A customer account with upcoming and past bookings

= For you and your team =

* A calendar by day, week and month, and a list with search, filters and CSV export
* Weekly schedules, breaks, holidays, vacations and special hours for a date
* An own price, duration and group size for each employee
* Several locations
* Customers with the history of their visits
* Payments, refunds, deposits and cash
* Who made a booking, who cancelled it and why
* Google Calendar for each employee
* Roles: manager, receptionist, branch manager, accountant and employee

= Know how the business is doing =

Revenue, visits, working time used, new and returning customers, cancellations and no-shows. For any period, compared with the one before, by service, employee, location and source.

= Emails that look like yours =

Change the texts, logo and colors of every email. Send reminders before a visit and a message after it.

= Payments =

* Stripe: cards, and Apple Pay and Google Pay where Stripe offers them
* PayPal
* On site, in cash or by card

== Installation ==

1. In WordPress open Plugins > Add New, find MinPin, install and activate it.
2. Open MinPin in the admin menu.
3. Add a location, a service and an employee with working hours.
4. Add the "Appointment Form" block to a page. Done: customers can book.

The plugin needs PHP 8.1 with the bcmath extension, and MySQL 5.7.5 or MariaDB 10.0.2, or newer.

== Frequently Asked Questions ==

= Do I need to know how to code? =

No. You add services and working hours in the panel, and put the form on a page as a block.

= Can an AI set it up for me? =

Yes. Open Settings, Set up with AI, copy the request into any AI chat and add a few words about your business. Paste the answer back: you see the services, employees and hours before anything is created, and what is on your site already stays as it is. The plugin itself sends nothing to an AI. In the terminal the same file works with `wp minpin setup file.json --dry-run`.

= Can customers pay when they book? =

Yes: the full price or a deposit, with Stripe or PayPal. You can also take bookings and be paid on site.

= Can two customers book the same time? =

No. The time is checked again at the moment the booking is made. Group services take as many people as you allow.

= Can I move from Amelia, Bookly, LatePoint or MotoPress Appointment? =

Yes. While the other plugin is still installed, open Settings > Move from another plugin. Services, employees with their hours, customers and bookings are copied. Nobody gets a message, and nothing changes in the other plugin. Coupons, packages, events, extra form fields and form designs are not copied. MotoPress Appointment has to be version 1.18 or newer.

= Does it work with Google Calendar? =

Yes. Visits appear in the employee's Google Calendar, and time that is busy there can be closed for booking.

= Does my team need access to WordPress? =

They sign in, but work in the MinPin panel and see only what their role allows.

= Which languages are there? =

The booking form, the emails and the panel are written in English and translated into German, Spanish, French, Italian, Greek, Ukrainian and Russian. WordPress installs a translation by itself as soon as the team of your language has approved it on translate.wordpress.org. There you can also help with another language.

= Which shortcodes are there? =

* `[minpin_appointment_form]` is the booking form. It takes the same settings as the block: `[minpin_appointment_form look="soft" density="compact" open="popup"]`.
* `[minpin_customer_account]` is the customer's account with the list of bookings.

= Will the form fit my design, a sidebar or a footer? =

Yes. The form adapts to the width of its place, not of the screen. Choose one of five looks (Clean, Ticket, Soft, Night, Lines) and change its colors, font, corners and buttons. Choose the size: compact, regular or spacious. Show the steps one at a time, with the booking on the side, or all in one column. Or put only a button on the page and open the form in a window. The block editor shows the real form, and you can look at every step. Other plugins can add looks of their own, and an update never changes a look you already use.

= How can I change the pages of the customer in my theme? =

Copy a file from `/wp-content/plugins/minpin/templates/customer/` to `/wp-content/themes/your-theme/minpin/customer/` and change the copy.

= How do I stop fake bookings? =

MinPin limits how many bookings one visitor can send and how many open ones a customer can have: Settings > Booking. For more, enter the keys of Cloudflare Turnstile there.

= What happens to my data when I delete the plugin? =

It stays in the database. To erase it, first turn on "Erase all MinPin data when the plugin is deleted" in Settings > Developer.

== Screenshots ==

1. The booking form: choosing a service
2. The booking form: choosing a day and a time
3. The calendar of the team for a week
4. The overview of the day
5. The list of bookings
6. Analytics for any period
7. Services with prices and the people who do them

== External services ==

MinPin connects to other services only after an administrator turns them on and enters the keys. The list of add-ons is asked for only when an administrator presses a button.

= List of add-ons on the website of MinPin =

When an administrator presses "Show prices and new versions" in Settings > Add-ons, your site reads a public file with the names, versions and prices of the add-ons from minpin.kishkin.dev and keeps it for half a day. Nothing about your site, bookings or customers is in the request, only the version of MinPin; like any request, it comes from the IP address of your server.
Terms: https://minpin.kishkin.dev/terms/ Refunds: https://minpin.kishkin.dev/refund-policy/ Privacy: https://minpin.kishkin.dev/privacy-policy/

= Stripe =

Off by default. Takes payments by card. When a customer pays online, the payment form loads a script from js.stripe.com, and Stripe gets the card details, the IP address and technical data about the browser. Your site sends Stripe the amount, the currency and the number of the booking, and asks it about payments and refunds.
Terms: https://stripe.com/legal/ssa Privacy: https://stripe.com/privacy

= PayPal =

Off by default. The payment step of the booking form loads a script from www.paypal.com, so PayPal gets the IP address and technical data about the browser. When a customer chooses PayPal, your site sends PayPal the amount, the currency and the number of the booking, and the customer pays in the window of PayPal. Your site asks PayPal about payments and refunds.
Terms: https://www.paypal.com/legalhub/useragreement-full Privacy: https://www.paypal.com/legalhub/privacy-full

= Google Calendar =

Off by default. An administrator enters the keys of a Google project, and an employee connects their own calendar. Then your site sends Google the visits of this employee (service, time, place, number of the booking and name of the customer; the phone and the email only if you turn them on) and reads when the calendar is busy.
Terms: https://policies.google.com/terms Privacy: https://policies.google.com/privacy

= Cloudflare Turnstile =

Off by default. It works only after an administrator enters its keys in Settings > Booking. Then the booking form loads a script from challenges.cloudflare.com, so Cloudflare gets the IP address and technical data about the browser of a visitor who opens the form. When the booking is sent, your site sends Cloudflare the answer of the check and the IP address, and nothing about the booking.
Terms: https://www.cloudflare.com/website-terms/ Privacy: https://www.cloudflare.com/turnstile-privacy-policy/

== Source code ==

The scripts in `assets/js/admin-spa` and `assets/js/appointment-form` are built from the sources in `src/Frontend`, which are in the plugin. To build them: `npm ci --legacy-peer-deps`, then `npm run build`. The scripts in `assets/js/blocks` are sources themselves. The libraries inside the built scripts and their licenses are listed in `licenses.md` next to each script; the PHP libraries in `vendor` keep their license files. The same code is on GitHub: https://github.com/atlantdak/minpin

== Copyright ==

Copyright (C) 2026 Dmytro Kishkin
MinPin is distributed under the terms of the GNU GPL.

== Changelog ==

= 1.0.0 =
* The first release.

== Upgrade Notice ==

= 1.0.0 =
The first release.
