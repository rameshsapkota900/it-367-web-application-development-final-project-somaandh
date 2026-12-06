import client from '@/api/client';

// The status, hours and closure lists are public (the landing page uses them).

export async function getFacilityStatus() {
  const { data } = await client.get('/facility/status');
  return data.data;
}

export async function getOperatingHours() {
  const { data } = await client.get('/operating-hours');
  return data.data || [];
}

export async function getUpcomingClosures() {
  const { data } = await client.get('/special-closures', { params: { upcoming: 1 } });
  return data.data || [];
}

export async function listClosures() {
  const { data } = await client.get('/special-closures');
  return data.data || [];
}

export async function updateOperatingHour(id, payload) {
  const { data } = await client.put(`/operating-hours/${id}`, payload);
  return data.meta?.cancelled_bookings ?? 0;
}

export async function previewClosure(payload) {
  const { data } = await client.post('/special-closures/preview', payload);
  return data.data;
}

export async function saveClosure(id, payload) {
  const { data } = id ? await client.put(`/special-closures/${id}`, payload) : await client.post('/special-closures', payload);
  return data.meta?.cancelled_bookings ?? 0;
}

export async function deleteClosure(id) {
  await client.delete(`/special-closures/${id}`);
}
