// src/Frontend/AdminApp/web/shell/breakpoints.ts
//
// Widths at which the shell changes shape. admin-spa.css repeats the same
// numbers (a media query cannot read a variable).

/** Tab bar at the bottom instead of the sidebar, page name with a back arrow in the bar. */
export const SHELL_PHONE = '(max-width: 700px)';
/** Sidebar as a rail of icons. */
export const SHELL_RAIL = '(max-width: 1290px)';
/** wp-admin shows its own menu beside the page; below it hides behind a button in the admin bar. */
export const WP_MENU = '(min-width: 783px)';
