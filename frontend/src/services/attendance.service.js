import client from '@/api/client';

export async function listShifts(params = {}) {
  const { data } = await client.get('/attendance', { params });
  return { items: data.data || [], meta: data.meta || null };
}

// currentShift returns { has_active_shift, shift, data }; use the explicit `shift` key.
export async function getCurrentShift() {
  const { data } = await client.get('/attendance/current');
  return data.shift ?? data.data ?? null;
}

export async function clockIn() {
  const { data } = await client.post('/attendance/clock-in');
  return data.data;
}

export async function clockOut() {
  const { data } = await client.post('/attendance/clock-out');
  return data.data;
}
