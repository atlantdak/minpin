function createInitialState() {
  return {
    currentStep: 0, cart: [], activeItemIndex: 0,
    customer: { name: '', email: '', phone: '', phoneCountry: '', notes: '', website: '' },
    coupon: null, paymentMethod: null,
    status: 'idle', error: null,
    bookingResult: null,
  };
}

export function createBookingMachine(totalSteps) {
  let state = createInitialState();
  const listeners = new Set();
  function notify() { listeners.forEach((fn) => fn(state)); }

  return {
    getState() { return state; },
    subscribe(fn) { listeners.add(fn); return () => listeners.delete(fn); },
    nextStep() {
      if (state.currentStep < totalSteps - 1) {
        state = { ...state, currentStep: state.currentStep + 1 }; notify();
      }
    },
    prevStep() {
      if (state.currentStep > 0) {
        state = { ...state, currentStep: state.currentStep - 1 }; notify();
      }
    },
    goToStep(step) {
      if (step >= 0 && step < totalSteps) {
        state = { ...state, currentStep: step }; notify();
      }
    },
    addCartItem(item) {
      const cart = [...state.cart, { ...item, capacity: item.capacity || 1 }];
      state = { ...state, cart, activeItemIndex: cart.length - 1 }; notify();
    },
    updateCartItem(index, updates) {
      const cart = state.cart.map((item, i) => (i === index ? { ...item, ...updates } : item));
      state = { ...state, cart }; notify();
    },
    removeCartItem(index) {
      const cart = state.cart.filter((_, i) => i !== index);
      const shifted = index < state.activeItemIndex ? state.activeItemIndex - 1 : state.activeItemIndex;
      const activeItemIndex = Math.min(shifted, Math.max(0, cart.length - 1));
      state = { ...state, cart, activeItemIndex }; notify();
    },
    setActiveItem(index) { state = { ...state, activeItemIndex: index }; notify(); },
    setCustomer(data) { state = { ...state, customer: { ...state.customer, ...data } }; notify(); },
    setCoupon(coupon) { state = { ...state, coupon }; notify(); },
    setPaymentMethod(method) { state = { ...state, paymentMethod: method }; notify(); },
    setStatus(status, error = null) { state = { ...state, status, error }; notify(); },
    setBookingResult(result) { state = { ...state, bookingResult: result }; notify(); },
    reset() { state = createInitialState(); notify(); },
  };
}
