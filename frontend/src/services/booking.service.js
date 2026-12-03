import client from '@/api/client';

export async function listBookings(params = {}) {
  const { data } = await client.get('/bookings', { params });
  return { items: data.data || [], meta: data.meta || null };
}

export async function getBooking(id) {
  const { data } = await client.get(`/bookings/${id}`);
  return data.data;
}

export async function createBooking(payload) {
  const { data } = await client.post('/bookings', payload);
  return data.data;
}

export async function cancelBooking(id, cancellationReason) {
  const { data } = await client.patch(`/bookings/${id}/cancel`, { cancellation_reason: cancellationReason || null });
  return data.data;
}

export async function updateBooking(id, payload) {
  const { data } = await client.patch(`/bookings/${id}`, payload);
  return data.data;
}

export async function deleteBooking(id) {
  await client.delete(`/bookings/${id}`);
}

export async function getAvailableSlots(machineId, date) {
  const { data } = await client.get('/bookings/available-slots', { params: { machine_id: machineId, date } });
  return data.data;
}

export async function getToday() {
  const { data } = await client.get('/staff/today');
  return { groups: data.data || [], meta: data.meta };
}

export async function checkIn(machineNumber, token) {
  const { data } = await client.post('/check-in', { machine_number: machineNumber, token });
  return data.data;
}

const bookingAction = async (method, id, action) => {
  const { data } = await client[method](`/bookings/${id}/${action}`);
  return data.data;
};

export const markArrived = (id) => bookingAction('post', id, 'mark-arrived');
export const undoCheckIn = (id) => bookingAction('post', id, 'undo-check-in');
export const markNoShow = (id) => bookingAction('patch', id, 'no-show');
export const undoNoShow = (id) => bookingAction('patch', id, 'undo-no-show');

export async function createWalkIn(machineId, studentId) {
  const { data } = await client.post('/walk-ins', { machine_id: machineId, student_id: studentId });
  return data.data;
}

export async function lookupStudents(search) {
  const { data } = await client.get('/students/lookup', { params: { search } });
  return data.data || [];
}
