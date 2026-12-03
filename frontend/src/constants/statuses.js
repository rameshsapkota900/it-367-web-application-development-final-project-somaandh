export const BOOKING_STATUSES = [
  { value: 'confirmed', label: 'Confirmed' },
  { value: 'in_progress', label: 'In progress' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
  { value: 'cancelled_by_system', label: 'Cancelled by system' },
  { value: 'no_show', label: 'Missed' },
];

export const MACHINE_STATUSES = [
  { value: 'available', label: 'Available' },
  { value: 'in_use', label: 'In use' },
  { value: 'maintenance', label: 'Maintenance' },
  { value: 'out_of_service', label: 'Out of service' },
];

export const MACHINE_TYPES = [
  { value: 'washer', label: 'Washer' },
  { value: 'dryer', label: 'Dryer' },
];

export const CLOSURE_TYPES = [
  { value: 'holiday', label: 'Holiday' },
  { value: 'maintenance', label: 'Maintenance' },
  { value: 'event', label: 'Event' },
  { value: 'emergency', label: 'Emergency' },
];

export const SEVERITIES = [
  { value: 'low', label: 'Low' },
  { value: 'medium', label: 'Medium' },
  { value: 'high', label: 'High' },
  { value: 'critical', label: 'Critical' },
];

export const AUDIT_ACTIONS = [
  { value: 'created', label: 'Created' },
  { value: 'updated', label: 'Updated' },
  { value: 'deleted', label: 'Deleted' },
];

export const AUDIT_MODELS = ['Machine', 'Booking', 'User', 'SpecialClosure', 'OperatingHour', 'Strike', 'StrikeAppeal', 'MachineIssue', 'Setting']
  .map((value) => ({ value, label: value.replace(/([a-z])([A-Z])/g, '$1 $2') }));

export const BOOKING_STATUS_TONES = {
  confirmed: 'blue',
  in_progress: 'yellow',
  completed: 'green',
  cancelled: 'gray',
  cancelled_by_system: 'gray',
  no_show: 'red',
};

export const bookingStatusLabel = (status) => BOOKING_STATUSES.find((s) => s.value === status)?.label ?? status;

export const MACHINE_STATUS_TONES = {
  available: 'green',
  in_use: 'blue',
  maintenance: 'yellow',
  out_of_service: 'gray',
};

/** Live board badges from GET /machines/availability */
export const BOARD_BADGES = {
  available: { label: 'Available', tone: 'green' },
  reserved_soon: { label: 'Reserved soon', tone: 'yellow' },
  in_use: { label: 'In use', tone: 'blue' },
  maintenance: { label: 'Maintenance', tone: 'red' },
  closed: { label: 'Closed', tone: 'gray' },
  closed_holiday: { label: 'Closed for holiday', tone: 'yellow' },
};

export const ISSUE_TONES = { open: 'red', in_progress: 'yellow', resolved: 'green' };

export const SEVERITY_TONES = { low: 'gray', medium: 'blue', high: 'yellow', critical: 'red' };

export const AUDIT_ACTION_TONES = {
  created: 'green',
  updated: 'yellow',
  deleted: 'red',
};
