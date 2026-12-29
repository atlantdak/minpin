// src/Frontend/AdminApp/web/features/descriptors.ts
import { homeDescriptor } from './overview/descriptor';
import { servicesDescriptor } from './services/descriptor';
import { employeesDescriptor } from './employees/descriptor';
import { locationsDescriptor } from './locations/descriptor';
import { schedulesDescriptor } from './schedules/descriptor';
import { bookingsDescriptor } from './bookings/descriptor';
import { customersDescriptor } from './customers/descriptor';
import { paymentsDescriptor } from './payments/descriptor';
import { analyticsDescriptor } from './analytics/descriptor';
import { couponsDescriptor } from './coupons/descriptor';
import { settingsDescriptor } from './settings/descriptor';
import { activityDescriptor } from './activity/descriptor';
import { auditLogDescriptor } from './audit-log/descriptor';
import { profileDescriptor } from './profile/descriptor';
import type { FeatureDescriptor } from './FeatureDescriptor';

export const MODULE_DESCRIPTORS: Record<string, FeatureDescriptor<any>> = {
  home: homeDescriptor,
  services: servicesDescriptor,
  employees: employeesDescriptor,
  locations: locationsDescriptor,
  schedules: schedulesDescriptor,
  bookings: bookingsDescriptor,
  customers: customersDescriptor,
  payments: paymentsDescriptor,
  analytics: analyticsDescriptor,
  coupons: couponsDescriptor,
  settings: settingsDescriptor,
  activity: activityDescriptor,
  'audit-log': auditLogDescriptor,
  profile: profileDescriptor,
};
