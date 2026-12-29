// src/Frontend/AdminApp/web/features/overview/mockData.ts
//
// Test/storybook fixtures for the Overview widgets. The live path uses the real
// GET minpin/v1/reports/overview endpoint (via useOverview); these fixtures are kept
// only so widget unit tests and design previews have data. Types are re-exported
// from the canonical schema so fixtures and live data share one shape.

import type {
  KpiCardData,
  RevenuePoint,
  CapacityData,
  OverviewBookingRow,
  OverviewScheduleEntry,
  OverviewActivityEntry,
  OverviewBoard,
  DeltaKind,
} from '@core/schemas/overview.schema';
import type { BookingStatus } from '@core/schemas/booking.schema';

export type {
  KpiCardData,
  RevenuePoint,
  CapacityData,
  DeltaKind,
  BookingStatus,
};
export type BookingRow = OverviewBookingRow;
export type ScheduleEntry = OverviewScheduleEntry;
export type ActivityEntry = OverviewActivityEntry;

// ── Fixtures ────────────────────────────────────────────────────────────────

export const mockKpis: KpiCardData[] = [
  { id: 'bookings-today', label: 'Scheduled today', value: '38', delta: { text: '+5 vs yesterday', kind: 'up' } },
  { id: 'revenue-7d', label: 'Revenue (7d)', value: '$4,820', delta: { text: '+12.4%', kind: 'up' } },
  { id: 'pending', label: 'Pending', value: '3' },
];

export const mockRevenue7d: RevenuePoint[] = [
  { date: '2026-04-08', revenue: 3820 },
  { date: '2026-04-09', revenue: 4210 },
  { date: '2026-04-10', revenue: 3980 },
  { date: '2026-04-11', revenue: 5120 },
  { date: '2026-04-12', revenue: 6430 },
  { date: '2026-04-13', revenue: 5880 },
  { date: '2026-04-14', revenue: 4820 },
];

export const mockCapacity: CapacityData = { booked: 38, open: 18, percentBooked: 68 };

export const mockRecentBookings: BookingRow[] = [
  { id: 'BK-10294', booking_id: 10294, customer: { name: 'Maria Klein', initials: 'MK' }, service: 'Haircut & color', at: '2026-04-14T14:30', price: '$120', status: 'confirmed' },
  { id: 'BK-10295', booking_id: 10295, customer: { name: 'Daniel Rossi', initials: 'DR' }, service: "Men's consultation", at: '2026-04-14T15:15', price: '$45', status: 'completed' },
  { id: 'BK-10296', booking_id: 10296, customer: { name: 'Olena Ivanenko', initials: 'OI' }, service: 'Classic manicure', at: '2026-04-14T16:00', price: '$35', status: 'pending' },
  { id: 'BK-10297', booking_id: 10297, customer: { name: 'James Parker', initials: 'JP' }, service: 'Beard trim', at: '2026-04-14T16:45', price: '$25', status: 'confirmed' },
  { id: 'BK-10298', booking_id: 10298, customer: { name: 'Sofia Bianchi', initials: 'SB' }, service: 'Hair treatment', at: '2026-04-14T17:30', price: '$85', status: 'completed' },
  { id: 'BK-10299', booking_id: 10299, customer: { name: 'Mark Chen', initials: 'MC' }, service: "Kid's haircut", at: '2026-04-14T10:15', price: '$20', status: 'cancelled' },
  { id: 'BK-10300', booking_id: 10300, customer: { name: 'Anastasia Petrova', initials: 'AP' }, service: 'Balayage', at: '2026-04-14T11:00', price: '$180', status: 'confirmed' },
];

export const mockSchedule: ScheduleEntry[] = [
  { id: 's1', booking_id: 10294, time: '09:00', customer: 'Maria Klein', service: 'Haircut & color', duration: 90, employeeInitials: 'AL', status: 'confirmed' },
  { id: 's2', booking_id: 10295, time: '11:00', customer: 'Anastasia Petrova', service: 'Balayage', duration: 120, employeeInitials: 'EM', status: 'confirmed' },
  { id: 's3', booking_id: 10296, time: '14:30', customer: 'Daniel Rossi', service: "Men's consultation", duration: 30, employeeInitials: 'AL', status: 'completed' },
  { id: 's4', booking_id: 10297, time: '16:00', customer: 'Olena Ivanenko', service: 'Classic manicure', duration: 60, employeeInitials: 'NA', status: 'pending' },
  { id: 's5', booking_id: 10298, time: '17:30', customer: 'Sofia Bianchi', service: 'Hair treatment', duration: 45, employeeInitials: 'EM', status: 'confirmed' },
];

export const mockActivities: ActivityEntry[] = [
  { id: 'a1', actor: { name: 'Francisco Gibbs', initials: 'FG' }, action: 'Booked Haircut & color with Alex', at: '2h ago' },
  { id: 'a2', actor: { name: 'Courtney Henry', initials: 'CH' }, action: 'Paid invoice INV-10295', at: '4h ago' },
  { id: 'a3', actor: { name: 'Bessie Cooper', initials: 'BC' }, action: 'Rescheduled Balayage to tomorrow', at: '1d ago' },
  { id: 'a4', actor: { name: 'Theresa Webb', initials: 'TW' }, action: 'Left a 5-star review', at: '2d ago' },
  { id: 'a5', actor: { name: 'Ronald Richards', initials: 'RR' }, action: 'Cancelled appointment BK-10296', at: '3d ago' },
];

export const mockBoard: OverviewBoard = {
  date: '2026-04-14',
  now: 612,
  visits_by_day: [4, 6, 3, 5, 7, 5, 4].map((visits, i) => ({ date: `2026-04-${String(8 + i).padStart(2, '0')}`, visits })),
  employees: [
    { id: 1, name: 'Anna Petrova', initials: 'AP', day_off: false, hours: [{ start: 540, end: 1020, location_id: 1 }] },
    { id: 3, name: 'Clara Schmidt', initials: 'CS', day_off: false, hours: [{ start: 600, end: 1080, location_id: 2 }] },
    { id: 4, name: 'Dmitri Volkov', initials: 'DV', day_off: true, hours: [] },
  ],
  locations: [{ id: 1, name: 'Downtown Studio' }, { id: 2, name: 'Uptown Branch' }],
  visits: [
    { id: 11, booking_id: 88, employee_id: 1, location_id: 1, start: 540, end: 585, customer: 'James Lopez', service: 'Haircut', status: 'completed' },
    { id: 12, booking_id: 91, employee_id: 1, location_id: 1, start: 630, end: 720, customer: 'Olivia Brown', service: 'Hair Coloring', status: 'confirmed' },
    { id: 13, booking_id: 93, employee_id: 3, location_id: 2, start: 780, end: 840, customer: 'Noah Reed', service: 'Therapy Session', status: 'pending' },
  ],
  booked_minutes: 195,
  working_minutes: 960,
  pending_since: '2026-04-14T09:32:00Z',
  waiting: [
    { kind: 'confirm', booking_id: 93, customer: 'Noah Reed', service: 'Therapy Session', at: '2026-04-14T13:00:00Z', amount: '$90.00' },
    { kind: 'unpaid', booking_id: 92, customer: 'Grace Hopper', service: 'Personal Training', at: '2026-04-14T15:00:00Z', amount: '$50.00' },
  ],
  to_collect: { bookings: 2, amount: '$140.00' },
  missed7d: { cancelled: 3, no_show: 1 },
  revenue_previous7d: 30000,
  new_customers: { count: 4, previous: 4 },
  totals: { upcoming: 9, services: 5, employees: 3, working_today: 2, customers: 15 },
  setup: null,
};

export const mockOverviewData = {
  kpis: mockKpis,
  revenue7d: mockRevenue7d,
  capacity: mockCapacity,
  recentBookings: mockRecentBookings,
  schedule: mockSchedule,
  activities: mockActivities,
};

export type MockOverviewData = typeof mockOverviewData;
