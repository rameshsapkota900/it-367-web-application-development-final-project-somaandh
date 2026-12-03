import client from '@/api/client';

// kind is "staff" or "students"
export async function listAccounts(kind, params) {
  const { data } = await client.get(`/admin/${kind}`, { params });
  return { items: data.data || [], meta: data.meta || null };
}

export const getAccount = async (kind, id) => (await client.get(`/admin/${kind}/${id}`)).data.data;

export async function createStaff(payload) {
  const { data } = await client.post('/admin/staff', payload);
  return { user: data.data, temporaryPassword: data.meta?.temporary_password ?? null };
}

export const updateAccount = async (kind, id, payload) => client.patch(`/admin/${kind}/${id}`, payload);
export const setAccountState = async (kind, id, action) => client.patch(`/admin/${kind}/${id}/${action}`);
export const deleteAccount = async (kind, id) => client.delete(`/admin/${kind}/${id}`);
export const banStudent = async (id, days, reason) => client.post(`/admin/students/${id}/ban`, { days, reason });
export const unbanStudent = async (id) => client.post(`/admin/students/${id}/unban`);

export const getSettings = async () => (await client.get('/admin/settings')).data.data;
export const saveSettings = async (values) => (await client.put('/admin/settings', values)).data.data;
