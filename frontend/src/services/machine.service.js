import client from '@/api/client';

export async function listMachines(params = {}) {
  const { data } = await client.get('/machines', { params });
  return { items: data.data || [], meta: data.meta || null };
}

export async function getMachine(id) {
  const { data } = await client.get(`/machines/${id}`);
  return data.data;
}

export async function getBoard(params = {}) {
  const { data } = await client.get('/machines/availability', { params });
  return { machines: data.data || [], facility: data.meta?.facility ?? null };
}

export async function createMachine(payload) {
  const { data } = await client.post('/machines', payload);
  return data.data;
}

export async function updateMachine(id, payload) {
  const { data } = await client.put(`/machines/${id}`, payload);
  return { machine: data.data, cancelled: data.meta?.cancelled_bookings ?? 0 };
}

export async function deleteMachine(id) {
  await client.delete(`/machines/${id}`);
}

export async function regenerateQrToken(id) {
  const { data } = await client.post(`/machines/${id}/qr-token`);
  return data.data;
}
