import { ROLE } from './roles';

export const NAV_GROUPS = {
  [ROLE.STUDENT]: [
    {
      label: 'Laundry',
      links: [
        { to: '/dashboard', label: 'Home' },
        { to: '/machines', label: 'Machines' },
        { to: '/bookings', label: 'My bookings' },
        { to: '/check-in', label: 'Scan to check in' },
      ],
    },
    {
      label: 'My account',
      links: [
        { to: '/standing', label: 'Missed bookings' },
        { to: '/account', label: 'Account' },
      ],
    },
  ],
  [ROLE.STAFF]: [
    {
      label: 'Daily work',
      links: [
        { to: '/staff', label: 'Today' },
        { to: '/staff/bookings', label: 'Bookings' },
        { to: '/staff/attendance', label: 'Attendance' },
      ],
    },
    {
      label: 'Facility',
      links: [
        { to: '/machines', label: 'Machines' },
        { to: '/staff/issues', label: 'Machine issues' },
        { to: '/staff/hours', label: 'Hours and holidays', also: ['/staff/hours/weekly'] },
        { to: '/staff/strikes', label: 'Strikes' },
      ],
    },
    {
      label: 'My account',
      links: [
        { to: '/account', label: 'Account' },
      ],
    },
  ],
  [ROLE.ADMIN]: [
    {
      label: 'Daily work',
      links: [
        { to: '/admin', label: 'Overview' },
        { to: '/admin/bookings', label: 'Bookings' },
        { to: '/staff/attendance', label: 'Staff attendance' },
      ],
    },
    {
      label: 'Facility',
      links: [
        { to: '/admin/machines', label: 'Machines' },
        { to: '/staff/issues', label: 'Machine issues' },
        { to: '/staff/hours', label: 'Hours and holidays', also: ['/staff/hours/weekly'] },
      ],
    },
    {
      label: 'People',
      links: [
        { to: '/admin/staff', label: 'Staff' },
        { to: '/admin/students', label: 'Students' },
        { to: '/staff/strikes', label: 'Strikes' },
        { to: '/admin/appeals', label: 'Appeals' },
      ],
    },
    {
      label: 'System',
      links: [
        { to: '/admin/settings', label: 'Settings' },
        { to: '/account', label: 'Account' },
      ],
    },
  ],
};

export const navGroupsFor = (role) => NAV_GROUPS[role] || [];
