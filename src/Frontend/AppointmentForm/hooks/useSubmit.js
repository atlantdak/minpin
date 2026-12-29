/**
 * Submit handler for the AppointmentForm widget.
 *
 * POST /bookings/public reservations use the public write pipeline's DTO shape
 * (MinPin\Modules\Appointment\Rest\Bookings\PublicBookingsController, spec D2):
 * service_id, required employee_id, optional location_id, capacity, and start_gmt
 * (a UTC ISO instant — end_gmt is optional and computed server-side from
 * the service's effective duration when omitted). A honeypot `website` field and an
 * `Idempotency-Key` header are required for the public endpoint.
 */
import { generateUuid } from '../core/uuid.js';

export function createSubmitHandler(apiClient) {
  // The key identifies the booking attempt, not the click: when an answer got lost, the
  // booking may already exist, and only the same key makes the server return it instead
  // of refusing its own slot as taken.
  let attempt = null;

  async function submitBooking(cart, customer, coupon, answers, botToken) {
    const reservations = cart.map((item) => {
      const reservation = {
        service_id: item.serviceId,
        start_gmt: item.startGmt,
        capacity: item.capacity || 1,
      };

      // The customer's explicit choice, else the employee/location of the picked slot.
      const employeeId = item.employeeId || item.slotEmployeeId;
      const locationId = item.locationId || item.slotLocationId;
      if (employeeId) reservation.employee_id = employeeId;
      if (locationId) reservation.location_id = locationId;

      return reservation;
    });

    const phone = (customer.phone || '').trim();
    const body = {
      reservations,
      customer: {
        name: customer.name,
        last_name: customer.lastName || undefined,
        email: customer.email,
        phone: phone || undefined,
        // The server writes the number in full: "067 123 45 67" of UA is +380 67 123 4567.
        phone_country: (phone && customer.phoneCountry) || undefined,
        notes: customer.notes || undefined,
      },
      website: customer.website || '',
    };

    if (coupon && coupon.code) {
      body.coupon_code = coupon.code;
    }

    if (customer.createAccount) {
      body.create_account = true;
    }

    if (customer.termsAccepted) {
      body.terms_accepted = true;
    }

    if (answers) {
      body.form_fields = answers;
    }

    const fingerprint = JSON.stringify(body);
    if (attempt?.fingerprint !== fingerprint) {
      attempt = { fingerprint, key: generateUuid() };
    }
    // Not a part of the attempt: a repeated one may come with a new token.
    const sent = botToken ? { ...body, bot_token: botToken } : body;
    const result = await apiClient.post('/bookings/public', sent, { headers: { 'Idempotency-Key': attempt.key } });
    attempt = null;
    return result;
  }

  return { submitBooking };
}
