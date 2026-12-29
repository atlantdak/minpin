// GET /bookings/{id}/emails and POST /bookings/{id}/resend-confirmation (BookingEmailsController).
import { z } from 'zod';

const BookingEmailSchema = z.object({ email: z.string(), label: z.string() });

export const BookingEmailsSchema = z.object({
  /** Newest first. */
  sent: z.array(
    BookingEmailSchema.extend({
      audience: z.enum(['customer', 'employee', 'admin', 'copy', 'address']),
      /** false: it could not be sent. */
      sent: z.boolean(),
      at_gmt: z.string(),
    }),
  ),
  /** Reminders and the email after the visit; the soonest first. */
  planned: z.array(BookingEmailSchema.extend({ at_gmt: z.string() })),
  /** The email that tells the customer where the booking stands now; null: there is none to send. */
  confirmation: BookingEmailSchema.nullable(),
});

export type BookingEmails = z.infer<typeof BookingEmailsSchema>;
export type SentBookingEmail = BookingEmails['sent'][number];
