/**
 * HMAC payment-token flow for the AppointmentForm widget.
 *
 * Implements the M10 payment integration:
 *  1. POST /bookings/public/{uid}/payment-token — get a short-lived HMAC token.
 *  2. POST /payments/intent { token, gateway } — create a gateway payment intent.
 *
 * The gateways' own scripts are the business of OnlinePayment.jsx and PayPalPayment.jsx.
 *
 */
/**
 * Create a payment flow bound to the given API client.
 *
 * @param {object} apiClient  An object with a .post(path, body) method.
 * @returns {{
 *   fetchPaymentToken: (uid: string, gatewayHint?: string, inFull?: boolean) => Promise<{token: string, amount: string, currency: string, expires_at: number}>,
 *   createPaymentIntent: (token: string, gateway: string, more?: object) => Promise<{payment_id: number, gateway_payload: object}>,
 *   capturePayment: (uid: string, intentId: string) => Promise<{status: string, booking_status: string}>,
 * }}
 */
export function createPaymentFlow(apiClient) {
  /**
   * Fetch a short-lived HMAC payment token from the server.
   *
   * @param {string}  uid          The booking uid.
   * @param {string}  [gatewayHint]  Optional gateway hint forwarded to the server.
   * @param {boolean} [inFull]  The whole price at once instead of the deposit.
   * @returns {Promise<{token: string, amount: string, currency: string, expires_at: number}>}
   */
  async function fetchPaymentToken(uid, gatewayHint = '', inFull = false) {
    return apiClient.post(`/bookings/public/${uid}/payment-token`, {
      gateway_hint: gatewayHint,
      ...(inFull ? { in_full: true } : {}),
    });
  }

  /**
   * Create a gateway payment intent using the HMAC token.
   *
   * @param {string} token    The HMAC token from fetchPaymentToken.
   * @param {string} gateway  Gateway identifier (e.g. 'stripe', 'paypal').
   * @param {{payment_code?: string, return_page?: string}} [more]  For gateways of add-ons.
   * @returns {Promise<{payment_id: number, gateway_payload: object}>}
   */
  async function createPaymentIntent(token, gateway, more = {}) {
    return apiClient.post('/payments/intent', { token, gateway, ...more });
  }

  /**
   * Ask the server to take the money the customer has approved (PayPal). Safe to repeat.
   *
   * @param {string} uid       The booking uid.
   * @param {string} intentId  gateway_intent_id from createPaymentIntent.
   * @returns {Promise<{status: 'completed'|'processing'|'failed', booking_status: string}>}
   */
  async function capturePayment(uid, intentId) {
    return apiClient.post('/payments/capture', { booking_uid: uid, gateway_intent_id: intentId });
  }

  return { fetchPaymentToken, createPaymentIntent, capturePayment };
}
