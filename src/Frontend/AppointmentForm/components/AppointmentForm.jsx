import { __, sprintf } from '../core/i18n.js';
import { useEffect, useLayoutEffect, useMemo, useCallback, useRef, useState } from 'preact/hooks';
import { computed, useSignal } from '@preact/signals';
import { createApiClient } from '../core/api-client.js';
import { createStore } from '../hooks/useBookingState.js';
import { createLayoutStore, readSharedConfig } from '../hooks/useFormLayout.js';
import { createServicesStore } from '../hooks/useServices.js';
import { createAvailabilityStore, dayRange, gmtToLocalParts, initialRange, monthRange, todayIn } from '../hooks/useAvailability.js';
import { isCouponChecked, useCoupon } from '../hooks/useCoupon.js';
import { createSubmitHandler } from '../hooks/useSubmit.js';
import { isSending } from '../../shared/attachedFiles.ts';
import { answerErrors, answersToSend, fieldsFor } from '../core/addon-fields.js';
import { checkedChoice, choiceIn, onBookingLink, servicesFor } from '../core/booking-link.js';
import { calculateCart, priceLabel } from '../core/price-calculator.js';
import { priceFor } from '../core/own-terms.js';
import { errorMessage } from '../core/errors.js';
import { createPreviewClient, previewCustomer } from '../core/preview.js';
import { createFormEvents } from '../core/form-events.js';
import { returnedPayment, unmarkLeft } from '../core/payment-return.js';
import { DEFAULT_CONTACT_FIELDS, fullName, isContactFilled, requirePhone } from '../core/contact-fields.js';
import { MAX_SERVICES, chosenItems, fitsBeside, isComplete, fitPeople, itemFor, peopleLabel, peopleRange } from '../core/cart.js';
import { phoneError, phoneOf } from '../core/phone.js';
import { validateField } from '../core/validators.js';
import { OnlinePayment, bookingReturnedFromBank, cleanBankAddress } from './OnlinePayment.jsx';
import { PaymentReturn } from './PaymentReturn.jsx';
import { PaymentStep, payableGateways, paysOnline } from './PaymentStep.jsx';
import { TermsConsent } from './TermsConsent.jsx';
import { BotCheck } from './BotCheck.jsx';
import { whenOf } from './cart/CartItem.jsx';
import { CartSummary } from './cart/CartSummary.jsx';
import { BookingDone } from './BookingDone.jsx';
import { LinkedChoice } from './LinkedChoice.jsx';
import { WizardShell } from './WizardShell.jsx';
import { Button } from './ui/Button.jsx';
import { Spinner } from './ui/Spinner.jsx';
import { ServiceSelection } from './field-groups/ServiceSelection.jsx';
import { EmployeeSelection } from './field-groups/EmployeeSelection.jsx';
import { LocationSelection } from './field-groups/LocationSelection.jsx';
import { DateTime } from './field-groups/DateTime.jsx';
import { CustomerInfo } from './field-groups/CustomerInfo.jsx';
import { AddonFields } from './field-groups/AddonFields.jsx';
import { Coupon } from './field-groups/Coupon.jsx';
import { Payment } from './field-groups/Payment.jsx';
import { Confirmation } from './field-groups/Confirmation.jsx';
import wizard from '../styles/wizard.module.css';
import ui from '../styles/ui.module.css';
import cartStyles from '../styles/cart.module.css';
import appStyles from '../styles/appointment-form.module.css';
import '../styles/variables.css';

/**
 * A service's `employees`/`locations` array restricts the pool when non-empty;
 * an empty array (per GET /services) means "unrestricted — every employee/location
 * is valid for this service", matching the backend's own semantics.
 *
 * @param {Array<{id: number}>} items
 * @param {number[]|undefined} allowedIds
 */
export function filterByServiceIds(items, allowedIds) {
  if (!allowedIds || allowedIds.length === 0) return items;
  const allowed = new Set(allowedIds);
  return items.filter((item) => allowed.has(item.id));
}

/**
 * Narrows an employee list to those who, per their schedule
 * (EmployeeLocationsController), work at `locationId` — or have no
 * schedule-derived location constraint at all (unrestricted, same
 * convention as filterByServiceIds).
 *
 * @param {Array<{id: number}>} employees
 * @param {Record<number, number[]>} employeeLocations
 * @param {number|null} locationId
 */
export function filterEmployeesByLocation(employees, employeeLocations, locationId) {
  if (!locationId) return employees;
  return employees.filter((e) => {
    const locIds = employeeLocations[e.id];
    return !locIds || locIds.length === 0 || locIds.includes(locationId);
  });
}

/**
 * Narrows locations to those where at least one of `employees` works. One employee
 * without a schedule-derived constraint makes every location possible.
 *
 * @param {Array<{id: number}>} locations
 * @param {Array<{id: number}>} employees
 * @param {Record<number, number[]>} employeeLocations
 */
export function filterLocationsByEmployees(locations, employees, employeeLocations) {
  const reachable = new Set();
  for (const e of employees) {
    const locIds = employeeLocations[e.id];
    if (!locIds || locIds.length === 0) return locations;
    locIds.forEach((id) => reachable.add(id));
  }
  return locations.filter((l) => reachable.has(l.id));
}

/** With more services than this the list gets a filter by category. */
const LONG_LIST = 6;

const TERMS_REQUIRED = __('Please accept the terms to book.', 'minpin');

/** A picked slot is valid only for the selection it was offered for. */
const NO_SLOT = { date: null, time: null, endTime: null, startGmt: null, endGmt: null, slotEmployeeId: null, slotLocationId: null };

/** What stands around every state of the form. */
function Frame({ children, sheet = true }) {
  return (
    <div class={appStyles.root}>
      <div class={appStyles.frame}>{sheet ? <div class={wizard.sheet}>{children}</div> : children}</div>
    </div>
  );
}

/**
 * inPopup, choice — FormLauncher: what was chosen on the page before the form was there.
 * preview — the block editor: {step, onSteps}, see index.jsx.
 */
export function AppointmentForm({ container, inPopup = false, choice = null, preview = null }) {
  // Read shared + instance config
  const shared = useMemo(() => readSharedConfig(), []);
  const apiClient = useMemo(() => {
    const client = createApiClient(shared.restBase);
    return preview ? createPreviewClient(client) : client;
  }, [shared.restBase]);
  const layoutStore = useMemo(() => createLayoutStore(container), [container]);
  const servicesStore = useMemo(() => createServicesStore(apiClient), [apiClient]);
  const availStore = useMemo(() => createAvailabilityStore(apiClient), [apiClient]);
  const submitHandler = useMemo(() => createSubmitHandler(apiClient), [apiClient]);

  const events = useMemo(() => createFormEvents({ element: container, currency: shared.settings.currency }), [container]);

  const phoneCodes = shared.settings.phone_codes || {};
  // Like the terms, a form served from a page cache may learn it only from a refusal.
  const ownCountry = { phoneCountry: shared.settings.phone_country || '' };

  const { effectiveLayout, view } = layoutStore;
  const [returned, setReturned] = useState(() => (preview ? null : bookingReturnedFromBank()));
  const [paidElsewhere, setPaidElsewhere] = useState(() => (preview ? null : returnedPayment()));
  // Back from paying: the outcome is shown in place of the steps.
  const showsOutcome = Boolean(paidElsewhere) && !returned?.failed;
  useEffect(() => {
    if (returned) cleanBankAddress();
    if (returned?.failed) events.paymentFailed(returned.uid);
  }, []);

  // Create store once using raw layout step count (stable, not affected by runtime resolution)
  const storeRef = useRef(null);
  if (!storeRef.current) {
    storeRef.current = createStore(layoutStore.layout.value.steps?.length || 4);
    storeRef.current.actions.setCustomer(ownCountry);
  }
  const store = storeRef.current;

  // The page to accept before booking. A form served from a page cache may learn it only from the server's refusal.
  const [terms, setTerms] = useState(shared.settings.terms || null);
  const [termsError, setTermsError] = useState(null);
  const termsRef = useRef(null);

  // The check that a person books. Like the terms, a cached form may learn of it from a refusal.
  const [botCheck, setBotCheck] = useState(preview ? null : shared.settings.bot_check || null);
  const botRef = useRef(null);

  // Questions of add-ons. Like the terms, a cached form may learn the current ones from a refusal.
  const [addonFields, setAddonFields] = useState(shared.settings.form_fields || []);
  const contactFields = useSignal(shared.settings.contact_fields || (shared.settings.phone_required === true ? requirePhone(DEFAULT_CONTACT_FIELDS) : DEFAULT_CONTACT_FIELDS));
  const [fieldErrors, setFieldErrors] = useState({});
  const [refusals, setRefusals] = useState(0);

  // After a jump to another step the button that was pressed is gone: keep the keyboard in the form.
  const contentRef = useRef(null);
  const [jumps, setJumps] = useState(0);
  useEffect(() => { if (jumps > 0) contentRef.current?.focus(); }, [jumps]);
  useEffect(() => { contentRef.current?.querySelector('[data-wrong]')?.focus(); }, [refusals]);
  function jumpTo(step) {
    store.actions.goToStep(step);
    setJumps((n) => n + 1);
  }

  // Load the catalogue, then apply prefills once, with the correct price
  const prefilled = useRef(false);
  const [categoryId, setCategoryId] = useState(null);
  function applyPrefills() {
    const pf = layoutStore.prefills.value;
    const service = servicesStore.services.value.find((s) => s.id === pf.service_id);
    if (service) {
      store.actions.addCartItem({ ...itemFor(service, pf.employee_id), employeeId: pf.employee_id || null, locationId: pf.location_id || null });
    }
    setCategoryId(!service || service.category_id === pf.category_id ? pf.category_id || null : null);
    prefilled.current = true;
  }
  async function loadCatalog() {
    await servicesStore.fetchAll();
    if (servicesStore.error.value) {
      if (!showsOutcome) events.failed('catalog');
      return;
    }
    if (!showsOutcome) events.shown(servicesStore.services.value);
    layoutStore.catalogData.value = {
      employees: servicesStore.employees.value,
      locations: servicesStore.locations.value,
    };

    if (!prefilled.current) {
      applyPrefills();
      if (takesLinks && !showsOutcome && !returned) takeChoice(choice || choiceIn(window.location.search));
      if (preview) await fillPreview();
    }
  }
  useEffect(() => { loadCatalog(); }, []);

  // The block editor: every step is shown as a customer who came to it sees it.
  const [previewReady, setPreviewReady] = useState(false);
  async function fillPreview() {
    if (store.cart.value.length === 0) {
      const { services } = catalogue();
      store.actions.addCartItem(itemFor(services.find((s) => s.employees?.length > 0) || services[0]));
    }
    const { serviceId, employeeId, locationId } = store.cart.value[0];
    await availStore.fetchSlots({ serviceId, employeeId, locationId, ...firstWindow });
    const days = [...availStore.getDatesWithSlots()].sort();
    const date = days[Math.min(1, days.length - 1)];
    if (date) {
      handleDateSelect(date);
      handleTimeSelect(availStore.getSlotsForDate(date)[2]);
    }
    store.actions.setCustomer(previewCustomer(contactFields.value.some(({ name }) => name === 'last_name')));
    preview.onSteps?.(effectiveLayout.value.steps.map(({ title }) => title));
    setPreviewReady(true);
  }
  useEffect(() => {
    if (!previewReady) return;
    if (preview.step === 'done') {
      store.actions.setBookingResult({ uid: 'preview', status: 'confirmed', totals: { total: store.totalPrice.value } });
      store.actions.setStatus('success');
      return;
    }
    store.actions.setStatus('idle');
    store.actions.goToStep(Math.min(preview.step, effectiveLayout.value.steps.length - 1));
  }, [previewReady, preview?.step]);

  // "Book now" of the catalogue blocks: from the address, and pressed on this page. The first form answers.
  const [takesLinks] = useState(() => !preview && document.querySelector('.minpin-appointment-form') === container);
  const [linked, setLinked] = useState(null);
  const [links, setLinks] = useState(0);
  const takeRef = useRef(null);
  takeRef.current = takeChoice;
  useEffect(() => (takesLinks ? onBookingLink((choice) => takeRef.current(choice)) : undefined), [takesLinks]);
  useEffect(() => {
    if (links === 0) return;
    const still = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    contentRef.current?.focus({ preventScroll: true });
    if (!inPopup) container.scrollIntoView?.({ behavior: still ? 'auto' : 'smooth', block: 'start' });
  }, [links]);

  const catalogue = () => ({
    services: servicesStore.services.value,
    employees: servicesStore.employees.value,
    locations: servicesStore.locations.value,
    employeeLocations: servicesStore.employeeLocations.value,
  });

  /** Puts the choice into the form and says whether it could: not while the form pays or shows a booking. */
  function takeChoice(raw) {
    const busy = showsOutcome || returned || !['idle', 'error'].includes(store.status.value);
    const choice = busy ? null : checkedChoice(raw, catalogue());
    if (!choice) return false;
    clearSubmitError();
    const { cart: items } = store.state.value;
    const addsOne = canAdd && isComplete(items[store.activeIndex.value]) && items.length < MAX_SERVICES;
    if (items.length === 0 || addsOne) store.actions.addCartItem({ serviceId: null, price: null, ...NO_SLOT });
    const i = store.activeIndex.value;
    const service = choice.serviceId ? servicesStore.services.value.find((s) => s.id === choice.serviceId) : null;
    availStore.reset();
    store.actions.updateCartItem(i, {
      ...(service ? itemFor(service, choice.employeeId) : { serviceId: null, price: null }),
      employeeId: choice.employeeId || null,
      locationId: choice.locationId || null,
      ...NO_SLOT,
    });
    setCategoryId(null); // the linked service must stay in the list
    setOpenedMonth(null);
    setLinked(choice);
    store.actions.goToStep(Math.max(0, stepWith('service_selection')));
    setLinks((n) => n + 1);
    return true;
  }

  // Update selection state for runtime resolver when cart or customer changes
  const cartVal = store.cart.value;
  const customerVal = store.customer.value;
  const activeIndex = store.activeIndex.value;
  const activeCartItem = cartVal[activeIndex];
  // Before the screen is drawn: what a choice opens must not come a moment later.
  useLayoutEffect(() => {
    const activeItem = activeCartItem;
    layoutStore.selectionState.value = {
      selectedServiceId: activeItem?.serviceId || null,
      selectedDateTime: activeItem?.date && activeItem?.time ? true : null,
      customerInfoFilled: customerVal.email ? true : null,
    };
  }, [activeCartItem, customerVal]);

  useEffect(() => {
    events.cart(cartVal, store.coupon.value, servicesStore.services.value);
  }, [cartVal]);

  /** What the customer types on the step of their details. */
  function handleDetails(data) {
    events.detailsStarted(store.cart.value, store.coupon.value, servicesStore.services.value, store.totalPrice.value);
    store.actions.setCustomer(data);
  }

  const { steps } = effectiveLayout.value;
  const currentGroups = steps[store.currentStep.value]?.fieldGroups || [];
  const onTimeStep = currentGroups.includes('date_time');
  const coupon = useCoupon(apiClient, store, currentGroups.includes('coupon')
    || currentGroups.includes('confirmation') || store.currentStep.value === steps.length - 1);

  // [year, month] the calendar was paged to by the customer; null while it shows its own
  // first month. It starts afresh with every visit to the calendar: on the month of the
  // selected date, which the first window may not cover.
  const [openedMonth, setOpenedMonth] = useState(null);
  const firstWindow = initialRange(todayIn(shared.settings.timezone));
  useEffect(() => {
    const date = activeCartItem?.date;
    const [y, m] = (date || '').split('-').map(Number);
    setOpenedMonth(onTimeStep && date >= firstWindow.dateTo ? [y, m - 1] : null);
  }, [onTimeStep]);

  // Fetch availability when service/employee/location changes, and whatever is still missing
  // when the customer arrives at the calendar
  useEffect(() => {
    if (!activeCartItem?.serviceId) return;
    availStore.fetchSlots({
      serviceId: activeCartItem.serviceId,
      employeeId: activeCartItem.employeeId,
      locationId: activeCartItem.locationId,
      ...(openedMonth ? monthRange(...openedMonth) : firstWindow),
    });
    availStore.retry();
  }, [onTimeStep, activeCartItem?.serviceId, activeCartItem?.employeeId, activeCartItem?.locationId]);

  const selectedService = activeCartItem?.serviceId
    ? servicesStore.services.value.find((s) => s.id === activeCartItem.serviceId)
    : null;
  const employeesByService = filterByServiceIds(servicesStore.employees.value, selectedService?.employees);
  const locationsByService = filterByServiceIds(servicesStore.locations.value, selectedService?.locations);
  // Mutual narrowing: the location picker only shows where the chosen employee
  // actually works (per schedule), and vice versa — spec §4 D2.
  const filteredEmployees = filterEmployeesByLocation(
    employeesByService, servicesStore.employeeLocations.value, activeCartItem?.locationId,
  );
  const chosenEmployee = employeesByService.filter((e) => e.id === activeCartItem?.employeeId);
  const filteredLocations = filterLocationsByEmployees(
    locationsByService,
    chosenEmployee.length > 0 ? chosenEmployee : employeesByService,
    servicesStore.employeeLocations.value,
  );

  useEffect(() => {
    if (!activeCartItem) return;
    const i = store.activeIndex.value;
    if (activeCartItem.employeeId && !filteredEmployees.some((e) => e.id === activeCartItem.employeeId)) {
      store.actions.updateCartItem(i, {
        employeeId: null,
        price: basePrice({ ...activeCartItem, employeeId: null }),
        capacity: fitPeople(selectedService, null, activeCartItem.capacity),
      });
    }
    if (activeCartItem.locationId && !filteredLocations.some((l) => l.id === activeCartItem.locationId)) {
      store.actions.updateCartItem(i, { locationId: null });
    }
    // Re-run whenever the service or either picked id changes (not on every
    // render — filteredEmployees/filteredLocations are new array references
    // each render, so depend on the primitive ids instead).
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [activeIndex, activeCartItem?.serviceId, activeCartItem?.employeeId, activeCartItem?.locationId]);

  // The catalogue's price, for a visit whose time is not known yet
  const basePrice = (item) => priceFor(servicesStore.services.value.find((s) => s.id === item?.serviceId), item?.employeeId) ?? item?.price;

  // Several services in one booking: an employee cannot take two of them at once.
  const otherItems = cartVal.filter((item, i) => i !== activeIndex && isComplete(item));
  const suitsPeople = (people) => (slot) => fitsBeside(slot, selectedService, otherItems, servicesStore.services.value, people);
  const suits = suitsPeople(activeCartItem?.capacity);
  const endOf = (slot) => gmtToLocalParts(slot.endGmt, availStore.timezone.value).time;

  // Categories of the services on offer
  const categories = (shared.settings.categories || []).filter((c) => servicesStore.services.value.some((s) => s.category_id === c.id));
  const shownCategory = categories.some((c) => c.id === categoryId) ? categoryId : null;
  const offersCategories = !layoutStore.hidesCategory && categories.length > 1
    && (servicesStore.services.value.length > LONG_LIST || Boolean(layoutStore.prefills.value.category_id));
  const shownServices = shownCategory
    ? servicesStore.services.value.filter((s) => s.category_id === shownCategory)
    : servicesStore.services.value;

  function handleCategory(id) {
    setCategoryId(id);
    // A service that is no longer in the list must not stay chosen unseen.
    if (id && selectedService && selectedService.category_id !== id) {
      store.actions.updateCartItem(store.activeIndex.value, { serviceId: null, price: null, ...NO_SLOT });
    }
  }

  /** Another number of people keeps the chosen time only while there is room for them. */
  function handlePeople(capacity) {
    const i = store.activeIndex.value;
    const { date, time } = store.cart.value[i];
    store.actions.updateCartItem(i, { capacity });
    if (!time) return;
    const slot = availStore.getSlotsForDate(date, suitsPeople(capacity)).find((s) => s.time === time);
    if (slot) handleTimeSelect(slot);
    else store.actions.updateCartItem(i, { ...NO_SLOT, date, price: basePrice(store.cart.value[i]) });
  }

  // Another employee or place than the link brought: its short list of services is no longer right.
  const leaveLinkedPerson = () => setLinked((was) => (was?.employeeId || was?.locationId ? null : was));

  // Handlers
  const handleServiceSelect = useCallback((serviceId) => {
    const svc = servicesStore.services.value.find((s) => s.id === serviceId);
    if (!svc) return;
    const cart = store.cart.value;
    const i = store.activeIndex.value;
    if (cart[i]?.serviceId === serviceId) return;
    availStore.reset();
    if (cart.length === 0) {
      store.actions.addCartItem(itemFor(svc));
    } else {
      store.actions.updateCartItem(i, { ...itemFor(svc, cart[i]?.employeeId), ...NO_SLOT });
    }
  }, []);

  const handleEmployeeSelect = useCallback((employeeId) => {
    leaveLinkedPerson();
    const i = store.activeIndex.value;
    // Together with the picked slot, or the old days would be offered until the new ones load.
    availStore.reset();
    const item = store.cart.value[i];
    const service = servicesStore.services.value.find((s) => s.id === item?.serviceId);
    store.actions.updateCartItem(i, { employeeId, ...NO_SLOT, price: basePrice({ ...item, employeeId }), capacity: fitPeople(service, employeeId, item?.capacity) });
  }, []);

  const handleLocationSelect = useCallback((locationId) => {
    leaveLinkedPerson();
    const i = store.activeIndex.value;
    // Together with the picked slot, or the old days would be offered until the new ones load.
    availStore.reset();
    store.actions.updateCartItem(i, { locationId, ...NO_SLOT, price: basePrice(store.cart.value[i]) });
  }, []);

  const handleDateSelect = useCallback((date) => {
    const i = store.activeIndex.value;
    store.actions.updateCartItem(i, { ...NO_SLOT, date, price: basePrice(store.cart.value[i]) });
  }, []);

  const handleTimeSelect = useCallback((slot) => {
    const i = store.activeIndex.value;
    store.actions.updateCartItem(i, {
      time: slot.time,
      endTime: endOf(slot),
      startGmt: slot.startGmt,
      endGmt: slot.endGmt,
      // An employee may have a price of their own for the service.
      price: slot.price ?? basePrice(store.cart.value[i]),
      // Whose slot it is. Submitted when the customer left the employee or location
      // open (BookingWritePipeline requires employee_id and does not auto-assign), and
      // kept apart from the customer's own choice so "Any available" stays that way.
      slotEmployeeId: slot.employeeId,
      slotLocationId: slot.locationId,
    });
  }, []);

  // Read signals inside callback body so deps stay stable
  const handleMonthChange = useCallback((year, month) => {
    setOpenedMonth([year, month]);
    const item = store.cart.value[store.activeIndex.value];
    if (!item?.serviceId) return;
    availStore.fetchSlots({
      serviceId: item.serviceId,
      employeeId: item.employeeId,
      locationId: item.locationId,
      ...monthRange(year, month),
    });
  }, []);

  /** What the step still needs, in words for the customer; '' when nothing. */
  const missing = useMemo(() => computed(() => {
    const step = effectiveLayout.value.steps[store.currentStep.value];
    if (!step) return '';
    const groups = step.fieldGroups;
    const cart = store.cart.value;
    const item = cart[store.activeIndex.value];

    for (const g of groups) {
      if (g === 'service_selection' && !item?.serviceId) return __('Choose a service', 'minpin');
      if (g === 'date_time' && (!item?.date || !item?.time)) return item?.date ? __('Choose a time', 'minpin') : __('Choose a day and a time', 'minpin');
      if (g === 'customer_info') {
        const c = store.customer.value;
        if (!isContactFilled(contactFields.value, c)) return __('Fill in the required fields', 'minpin');
        const wrong = validateField(c.email, { type: 'email' }) || phoneError(c, phoneCodes);
        if (wrong) return wrong;
      }
    }
    return '';
  }), []);
  const isCouponWaiting = store.currentStep.value === effectiveLayout.value.steps.length - 1
    && Boolean(store.coupon.value) && !isCouponChecked(store.coupon.value, store.cart.value);
  /** The step where "Next" was pressed too early: from then on the form tells there what is missing. */
  const [hurried, setHurried] = useState(null);

  // Customer field validation errors for inline feedback
  const customerErrors = useMemo(() => computed(() => {
    const c = store.customer.value;
    return {
      email: c.email ? validateField(c.email, { type: 'email' }) : null,
      phone: phoneError(c, phoneCodes),
    };
  }), []);

  const askedFields = fieldsFor(addonFields, cartVal.map((item) => item.serviceId));
  const answers = customerVal.answers || {};

  /** @param answer a function gets the present one: files are sent while the customer goes on */
  function handleAnswer(name, answer) {
    const before = store.customer.value.answers || {};
    const next = typeof answer === 'function' ? answer(before[name] || []) : answer;
    handleDetails({ answers: { ...before, [name]: next } });
    if (!isSending(next)) setFieldErrors(({ [name]: _fixed, ...others }) => others);
  }

  function showFieldErrors(errors) {
    store.actions.goToStep(stepWith('customer_info'));
    setFieldErrors(errors);
    setRefusals((n) => n + 1);
  }

  /** Shows the mistakes in the answers to add-ons and tells whether there are any. */
  function hasWrongAnswers() {
    const errors = answerErrors(askedFields, answers);
    // A half-typed date looks empty to a script.
    contentRef.current?.querySelectorAll('input[type=date]').forEach((input) => {
      if (input.validity.badInput) errors[input.name] = __('Enter a date', 'minpin');
    });
    if (Object.keys(errors).length === 0) return false;
    showFieldErrors(errors);
    return true;
  }

  /** The page of the settings shown after booking. After paying on another page its link is not known here: the form tells the outcome itself. */
  function openReceivedPage({ received_url: url }) {
    if (url) window.location.assign(url);
  }

  // Submit
  async function handleSubmit() {
    if (store.status.value === 'submitting' || hasWrongAnswers()) return;
    if (terms && !store.customer.value.termsAccepted) {
      setTermsError(TERMS_REQUIRED);
      termsRef.current?.focus();
      return;
    }
    store.actions.setStatus('submitting');
    try {
      const customer = store.customer.value;
      const botToken = botRef.current ? await botRef.current.token() : null;
      const result = await submitHandler.submitBooking(
        store.cart.value,
        customer,
        store.coupon.value,
        answersToSend(askedFields, answers),
        botToken,
      );
      events.booked(result, store.cart.value, store.coupon.value, servicesStore.services.value);
      store.actions.setBookingResult(result);
      store.actions.setStatus('success');
      if (!result.payment?.required) openReceivedPage(result);
    } catch (err) {
      events.failed('booking');
      // The server has used the token up. Without its answer the same request is sent again.
      if (err.status) botRef.current?.reset();
      if (err.code === 'minpin_bot_check_failed' && err.data?.bot_check) setBotCheck(err.data.bot_check);
      if (err.code === 'minpin_reservation_unavailable') {
        returnToTimeStep((err.data?.errors || []).map((e) => e.reservation_index));
        return;
      }
      if (err.code === 'minpin_terms_not_accepted') {
        if (err.data?.terms) setTerms(err.data.terms);
        store.actions.setCustomer({ termsAccepted: false });
        setTermsError(TERMS_REQUIRED);
        store.actions.setStatus('idle');
        return;
      }
      if (err.code === 'minpin_form_fields_invalid') {
        setAddonFields(err.data.fields);
        if (Object.keys(err.data.errors).length > 0) showFieldErrors(err.data.errors);
      }
      if (err.code === 'minpin_contact_fields_invalid' || err.code === 'minpin_phone_required') {
        contactFields.value = err.code === 'minpin_phone_required' ? requirePhone(contactFields.value) : err.data.fields;
        jumpTo(stepWith('customer_info'));
      }
      if (err.code === 'minpin_coupon_invalid') coupon.remove();
      store.actions.setStatus('error', errorMessage(err));
    }
  }

  /** paysLater: { instructions, amount } of a customer who pays on site or by bank transfer. */
  function handlePaid(status, paysLater = null) {
    unmarkLeft(); // paid here after coming "Back": a reload shows the empty form
    if (!paysLater) events.paid(store.bookingResult.value?.uid ?? paidElsewhere?.uid);
    const result = { ...store.bookingResult.value, status, payment: null, paysLater };
    store.actions.setBookingResult(result);
    store.actions.setStatus('success');
    // How to pay is told only here in the form.
    if (!paysLater?.instructions) openReceivedPage(result);
    // Paid on another page: this one knows nothing of the booking but its uid.
    const uid = returned?.uid ?? paidElsewhere?.uid;
    if (store.cart.value.length === 0 && uid) {
      apiClient.get(`/bookings/public/${uid}`).then((booking) => {
        store.actions.setBookingResult({ ...store.bookingResult.value, ...booking, payment: null });
      }).catch(() => {}); // the outcome is on the screen already
    }
  }

  const stepWith = (group) => effectiveLayout.value.steps.findIndex((s) => s.fieldGroups.includes(group));

  // Slots were taken while the form was being filled in: reload the day of the first one and let
  // the customer pick again. The others are asked for by handleNext.
  function returnToTimeStep(refused) {
    const cart = store.cart.value;
    const lost = refused.filter((i) => cart[i]);
    if (lost.length === 0) lost.push(store.activeIndex.value);
    lost.forEach((i) => store.actions.updateCartItem(i, { ...NO_SLOT, date: cart[i].date, price: basePrice(cart[i]) }));
    store.actions.setActiveItem(lost[0]);
    const { date, serviceId, employeeId, locationId } = cart[lost[0]];
    availStore.clearCache();
    availStore.fetchSlots({ serviceId, employeeId, locationId, ...dayRange(date) });
    jumpTo(stepWith('date_time'));
    const name = servicesStore.services.value.find((s) => s.id === serviceId)?.name;
    store.actions.setStatus('error', cart.length > 1 && name
      ? sprintf(/* translators: %s: name of the service. */ __('The time for “%s” is no longer available. Please choose another one.', 'minpin'), name)
      : __('This time is no longer available. Please choose another one.', 'minpin'));
  }

  // Several services in one booking
  const canAdd = shared.settings.multibooking_enabled === true && stepWith('service_selection') >= 0 && stepWith('date_time') >= 0;
  const addedFrom = useRef(null);
  /** Where the customer pressed "Edit" on a later step: they return there with a time chosen. */
  const editedFrom = useRef(null);

  function handleEdit(i) {
    clearSubmitError();
    const step = store.currentStep.value;
    editedFrom.current = step > stepWith('date_time') ? step : null;
    store.actions.setActiveItem(i);
    setCategoryId(null);
    jumpTo(Math.max(0, stepWith(stepWith('service_selection') >= 0 ? 'service_selection' : 'date_time')));
  }

  function handleAdd() {
    clearSubmitError();
    setLinked(null);
    addedFrom.current = store.currentStep.value;
    store.actions.addCartItem({ serviceId: null, price: null, ...NO_SLOT });
    setOpenedMonth(null);
    jumpTo(stepWith('service_selection'));
  }

  function handleRemove(i) {
    clearSubmitError();
    const cancelled = !isComplete(store.cart.value[i]);
    store.actions.removeCartItem(i);
    // Changed their mind about one more service: back to where they were.
    const from = editedFrom.current ?? (cancelled ? addedFrom.current : null);
    const back = from !== null && store.cart.value.every(isComplete);
    jumpTo(back ? from : store.currentStep.value);
    if (back) addedFrom.current = editedFrom.current = null;
  }

  /** Goes to a service that would be left behind without a time. */
  function goToUnfinished() {
    const step = store.currentStep.value;
    const stepOf = (item) => stepWith(item.serviceId ? 'date_time' : 'service_selection');
    const i = store.cart.value.findIndex((item) => !isComplete(item) && stepOf(item) >= 0 && stepOf(item) <= step);
    if (i < 0) return false;
    store.actions.setActiveItem(i);
    jumpTo(stepOf(store.cart.value[i]));
    return true;
  }

  function clearSubmitError() {
    coupon.clearNotice();
    if (store.status.value === 'error') store.actions.setStatus('idle');
  }

  function handlePrev() {
    clearSubmitError();
    store.actions.prevStep();
  }

  /** A coupon that was typed but not applied is applied first: nobody means to leave it behind. */
  const pendingCoupon = useRef(null);
  function handleNext() {
    if (missing.value) {
      setHurried(store.currentStep.value);
      [...(contentRef.current?.querySelectorAll('input:required, input[aria-invalid=true]') || [])]
        .find((input) => input.value.trim() === '' || input.getAttribute('aria-invalid') === 'true')?.focus();
      return;
    }
    setHurried(null);
    const applied = pendingCoupon.current?.();
    if (!applied) {
      goNext();
      return;
    }
    const step = store.currentStep.value;
    applied.then((ok) => { if (ok && store.currentStep.value === step) goNext(); });
  }

  function goNext() {
    if (goToUnfinished()) {
      clearSubmitError();
      return;
    }
    const isLast = store.currentStep.value === effectiveLayout.value.steps.length - 1;
    if (isLast) {
      handleSubmit();
    } else if (!currentGroups.includes('customer_info') || !hasWrongAnswers()) {
      clearSubmitError();
      if (onTimeStep && editedFrom.current !== null) {
        jumpTo(editedFrom.current);
        editedFrom.current = null;
      } else {
        store.actions.nextStep();
      }
    }
  }

  /** The form from the start, with the same person. */
  function handleAgain() {
    const { name, email, phone, phoneCountry } = store.customer.value;
    store.actions.reset();
    store.actions.setCustomer({ name, email, phone, phoneCountry });
    availStore.reset();
    coupon.clearNotice();
    setTermsError(null);
    setFieldErrors({});
    setOpenedMonth(null);
    setReturned(null);
    setPaidElsewhere(null);
    setLinked(null);
    addedFrom.current = editedFrom.current = null;
    applyPrefills();
    events.restart();
    events.shown(servicesStore.services.value);
    setJumps((n) => n + 1);
  }

  /** What was booked, from the cart or, after paying on another page, from the server's answer. */
  function bookedVisits() {
    const nameOf = (list, id) => list.find((x) => x.id === id)?.name;
    const items = cartVal.length > 0 ? cartVal : (store.bookingResult.value?.reservations || []).map((r) => {
      const { date, time } = gmtToLocalParts(r.start, shared.settings.timezone);
      return { serviceId: r.service_id, date, time, endTime: gmtToLocalParts(r.end, shared.settings.timezone).time, startGmt: r.start, endGmt: r.end };
    });
    return items.map((item) => {
      const service = servicesStore.services.value.find((s) => s.id === item.serviceId);
      const location = servicesStore.locations.value.find((l) => l.id === (item.locationId || item.slotLocationId));
      return {
        ...item,
        title: service?.name || __('Appointment', 'minpin'),
        location: [location?.name, location?.address].filter(Boolean).join(', '),
        details: [
          nameOf(servicesStore.employees.value, item.employeeId || item.slotEmployeeId),
          [location?.name, location?.address].filter(Boolean).join(', '),
          item.capacity > 1 ? peopleLabel(service, item.capacity) : null,
        ].filter(Boolean),
      };
    });
  }

  const { labels } = layoutStore;
  const aside = view.layout === 'summary';
  const range = peopleRange(selectedService, activeCartItem?.employeeId);
  const peopleChoice = range.max > 1
    ? { label: selectedService.quantity_label || __('Number of people', 'minpin'), value: activeCartItem.capacity, ...range }
    : null;
  const linkedNames = linked ? [
    servicesStore.employees.value.find((e) => e.id === linked.employeeId)?.name,
    servicesStore.locations.value.find((l) => l.id === linked.locationId)?.name,
  ].filter(Boolean) : [];

  // Render field group
  function renderFieldGroup(groupId) {
    const disabledGroups = effectiveLayout.value.disabledGroups || [];
    const isDisabled = disabledGroups.includes(groupId);

    switch (groupId) {
      case 'service_selection':
        return <>
          {linked && <LinkedChoice names={linkedNames} onShowAll={() => { setLinked(null); setJumps((n) => n + 1); }} />}
          <ServiceSelection view={view} unfolded={Boolean(preview)} key={`${activeIndex} ${linked ? 'linked' : ''}`} services={linked ? servicesFor(linked, catalogue()) : shownServices} employees={servicesStore.employees.value} labels={labels} category={offersCategories && !linked ? { options: categories, value: shownCategory, onChange: handleCategory } : undefined} selectedId={activeCartItem?.serviceId} onSelect={handleServiceSelect} settings={shared.settings} disabled={isDisabled} />
        </>;
      case 'employee_selection':
        return <EmployeeSelection employees={filteredEmployees} service={selectedService} settings={shared.settings} selectedId={activeCartItem?.employeeId} onSelect={handleEmployeeSelect} label={labels.employee} dropdown={view.choices === 'dropdown'} disabled={isDisabled} />;
      case 'location_selection':
        return <LocationSelection locations={filteredLocations} selectedId={activeCartItem?.locationId} onSelect={handleLocationSelect} label={labels.location} dropdown={view.choices === 'dropdown'} disabled={isDisabled} />;
      case 'date_time':
        return <DateTime calendar={view.calendar} settings={shared.settings} title={labels.date} endOf={endOf} people={peopleChoice} onPeople={handlePeople} today={todayIn(shared.settings.timezone)} key={activeIndex} getDatesWithSlots={() => availStore.getDatesWithSlots(suits)} getSlotsForDate={(date) => availStore.getSlotsForDate(date, suits)} selectedDate={activeCartItem?.date} selectedTime={activeCartItem?.time} onDateSelect={handleDateSelect} onTimeSelect={handleTimeSelect} onMonthChange={handleMonthChange} openedMonth={openedMonth && monthRange(...openedMonth).dateFrom.slice(0, 7)} loading={availStore.loading.value} disabled={isDisabled} />;
      case 'customer_info':
        return <CustomerInfo customer={store.customer.value} errors={customerErrors.value} onChange={handleDetails} disabled={isDisabled} offerAccount={shared.settings.account_opt_in === true} phoneCodes={phoneCodes} contactFields={contactFields.value}>
          <AddonFields fields={askedFields} client={apiClient} answers={answers} errors={fieldErrors} onAnswer={handleAnswer} />
        </CustomerInfo>;
      case 'coupon':
        return <Coupon coupon={coupon.coupon} checking={coupon.checking} onApply={coupon.apply} onRemove={coupon.remove} disabled={isDisabled} settings={shared.settings} pending={pendingCoupon} />;
      case 'payment':
        return <Payment gateways={paysOnline(shared.settings) && parseFloat(store.totalPrice.value) > 0 ? payableGateways(shared.settings) : []} />;
      case 'confirmation':
        return <Confirmation showsCart={!aside} employees={servicesStore.employees.value} locations={servicesStore.locations.value} cart={store.cart.value} services={servicesStore.services.value} coupon={coupon.checking ? null : coupon.coupon} customer={{ ...store.customer.value, name: fullName(store.customer.value), phone: phoneOf(store.customer.value, phoneCodes) }} settings={shared.settings} onRemoveItem={handleRemove} onEditItem={handleEdit} onAdd={canAdd ? handleAdd : undefined} disabled={isDisabled} />;
      default:
        return null;
    }
  }

  // Back from the bank's page: only the outcome of that payment matters.
  if (returned?.uid && !returned.failed && store.status.value !== 'success') {
    return (
      <Frame>
        <OnlinePayment apiClient={apiClient} uid={returned.uid} settings={shared.settings} returned onDone={handlePaid} onPhase={(phase) => { if (phase === 'closed') events.paymentFailed(returned.uid); }} />
      </Frame>
    );
  }

  // Back from the page of an add-on's payment service, or from a bank in a browser that has not kept the booking.
  if (showsOutcome && store.status.value !== 'success') {
    return (
      <Frame>
        <PaymentReturn apiClient={apiClient} payment={paidElsewhere} settings={shared.settings} onDone={handlePaid} events={events} />
      </Frame>
    );
  }

  // Loading state
  if (servicesStore.loading.value) {
    return <Frame><Spinner center /></Frame>;
  }

  // Success state
  if (store.status.value === 'success') {
    const booking = store.bookingResult.value;
    if (booking?.payment?.required && payableGateways(shared.settings).length > 0) {
      const { email } = store.customer.value;
      const name = fullName(store.customer.value);
      return (
        <Frame>
          <PaymentStep apiClient={apiClient} uid={booking.uid} due={{ ...booking.payment, total: booking.totals?.total }} settings={shared.settings} customer={{ name, email, phone: phoneOf(store.customer.value, phoneCodes) }} onDone={handlePaid} events={events} />
        </Frame>
      );
    }
    return (
      <Frame>
        <BookingDone booking={booking} visits={bookedVisits()} email={store.customer.value.email} asksAccount={store.customer.value.createAccount === true} settings={shared.settings} onAgain={handleAgain} />
      </Frame>
    );
  }

  // One more service was asked for and is not ready yet: the customer may change their mind.
  const addsMore = canAdd && cartVal.length > 1 && addedFrom.current !== null && !isComplete(activeCartItem);
  const showsCart = canAdd && !currentGroups.includes('confirmation') && cartVal.length > 1;
  const offersMore = canAdd && !aside && !showsCart && !currentGroups.includes('confirmation') && isComplete(activeCartItem);
  const catalogError = servicesStore.error.value;
  const loadError = catalogError || (onTimeStep ? availStore.error.value : null);
  const isSubmitting = store.status.value === 'submitting';
  const shownCoupon = coupon.checking ? null : coupon.coupon;

  // What cannot be chosen yet is not shown, unless the step would be empty.
  const openGroups = currentGroups.filter((gid) => !effectiveLayout.value.disabledGroups.includes(gid));

  const nameIn = (list, id) => list.find((x) => x.id === id)?.name;
  const chosen = chosenItems(cartVal);
  const servicesChosen = chosen.map((item) => nameIn(servicesStore.services.value, item.serviceId));

  /** The booking in two short lines next to the button. */
  const note = chosen.length > 0 && !showsCart && !currentGroups.includes('confirmation') ? {
    title: `${servicesChosen.join(', ')}, ${priceLabel(calculateCart(chosen, shownCoupon, servicesStore.services.value).total, shared.settings)}`,
    when: chosen.length === 1 && isComplete(chosen[0]) ? whenOf(chosen[0], shared.settings) : null,
  } : undefined;

  /** What was chosen on a step that is behind. */
  function valueOf({ fieldGroups }) {
    const only = chosen.length === 1 ? chosen[0] : null;
    const said = {
      service_selection: () => servicesChosen.join(', '),
      employee_selection: () => only && nameIn(servicesStore.employees.value, only.employeeId),
      location_selection: () => only && nameIn(servicesStore.locations.value, only.locationId),
      date_time: () => chosen.filter(isComplete).map((item) => whenOf(item, shared.settings)).join('; '),
      customer_info: () => [fullName(store.customer.value), store.customer.value.email].filter(Boolean).join(', '),
      coupon: () => shownCoupon?.code,
    };
    return fieldGroups.map((gid) => said[gid]?.()).filter(Boolean).join(', ');
  }

  const summary = (title) => (
    <CartSummary
      title={title} cart={cartVal} services={servicesStore.services.value} employees={servicesStore.employees.value}
      locations={servicesStore.locations.value} coupon={shownCoupon} settings={shared.settings}
      onRemoveItem={handleRemove} onEditItem={handleEdit} onAdd={canAdd ? handleAdd : undefined}
    />
  );
  function handleStep(step) {
    clearSubmitError();
    jumpTo(step);
  }

  return (
    <Frame sheet={false}>
      <WizardShell
        steps={effectiveLayout.value.steps}
        currentStep={store.currentStep.value}
        layout={view.layout}
        onPrev={handlePrev}
        onNext={handleNext}
        onStep={handleStep}
        canProceed={!isCouponWaiting}
        missing={missing.value}
        hint={hurried === store.currentStep.value ? missing.value : ''}
        isSubmitting={isSubmitting}
        contentRef={contentRef}
        note={note}
        valueOf={valueOf}
        aside={aside && (chosen.length > 0 ? summary(__('Your booking', 'minpin')) : (
          <>
            <div class={cartStyles.summaryTitle}>{__('Your booking', 'minpin')}</div>
            <p class={cartStyles.note}>{__('What you choose will be listed here.', 'minpin')}</p>
          </>
        ))}
        top={(
          <>
            {labels.title && <h2 class={appStyles.title}>{labels.title}</h2>}
            {addsMore && (
              <div class={appStyles.adding}>
                <span>{__('One more service', 'minpin')}</span>
                <button type="button" class={ui.link} onClick={() => handleRemove(activeIndex)}>{__('Continue without it', 'minpin')}</button>
              </div>
            )}
            {returned?.failed && <div class={appStyles.error} role="alert">{__('The payment did not go through, so the booking is not confirmed. Please book again or contact us.', 'minpin')}</div>}
            {store.error.value && <div class={appStyles.error} role="alert">{store.error.value}</div>}
            {coupon.notice && <div class={appStyles.error} role="alert">{coupon.notice}</div>}
            {loadError && (
              <div class={appStyles.error} role="alert">
                <p class={appStyles.errorText}>{loadError}</p>
                <Button variant="secondary" type="button" onClick={catalogError ? loadCatalog : availStore.retry}>{__('Try again', 'minpin')}</Button>
              </div>
            )}
          </>
        )}
      >
        {(openGroups.length > 0 ? openGroups : currentGroups).map((gid) => (
          <div key={gid}>{renderFieldGroup(gid)}</div>
        ))}
        {showsCart && !aside && summary(__('Your services', 'minpin'))}
        {offersMore && <button type="button" class={ui.link} onClick={handleAdd}>{__('Add another service', 'minpin')}</button>}
        {terms && store.currentStep.value === steps.length - 1 && (
          <TermsConsent
            terms={terms} inputRef={termsRef} error={termsError}
            checked={customerVal.termsAccepted === true}
            disabled={isSubmitting}
            onChange={(termsAccepted) => { setTermsError(null); store.actions.setCustomer({ termsAccepted }); }}
          />
        )}
        {botCheck && store.currentStep.value === steps.length - 1 && <BotCheck key={botCheck.id} check={botCheck} control={botRef} />}
      </WizardShell>
    </Frame>
  );
}
