// Set while a page must not be left without a question. The router needs it for the browser's Back
// button, which it only hears about afterwards; DirtyNavigationContext sets it.
type LeaveGuard = (proceed: () => void) => void;

export const leaveGuard: { current: LeaveGuard | null } = { current: null };
