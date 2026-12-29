import { signal, computed } from '@preact/signals';
import { createBookingMachine } from '../core/state-machine.js';
import { chosenItems } from '../core/cart.js';
import { calculateCartTotal } from '../core/price-calculator.js';

// Per-instance signal store — each form mount creates its own store

export function createStore(totalSteps) {
  const machine = createBookingMachine(totalSteps);

  const state = signal(machine.getState());
  machine.subscribe((s) => { state.value = s; });

  const currentStep = computed(() => state.value.currentStep);
  const cart = computed(() => state.value.cart);
  const activeIndex = computed(() => state.value.activeItemIndex);
  const customer = computed(() => state.value.customer);
  const coupon = computed(() => state.value.coupon);
  const status = computed(() => state.value.status);
  const error = computed(() => state.value.error);
  const bookingResult = computed(() => state.value.bookingResult);

  const totalPrice = computed(() =>
    calculateCartTotal(chosenItems(cart.value), coupon.value),
  );

  return {
    state, currentStep, cart, activeIndex, customer, coupon, status, error, totalPrice, bookingResult,
    actions: {
      nextStep: () => machine.nextStep(),
      prevStep: () => machine.prevStep(),
      goToStep: (s) => machine.goToStep(s),
      addCartItem: (item) => machine.addCartItem(item),
      updateCartItem: (i, u) => machine.updateCartItem(i, u),
      removeCartItem: (i) => machine.removeCartItem(i),
      setActiveItem: (i) => machine.setActiveItem(i),
      setCustomer: (d) => machine.setCustomer(d),
      setCoupon: (c) => machine.setCoupon(c),
      setPaymentMethod: (m) => machine.setPaymentMethod(m),
      setStatus: (s, e) => machine.setStatus(s, e),
      setBookingResult: (r) => machine.setBookingResult(r),
      reset: () => machine.reset(),
    },
  };
}
