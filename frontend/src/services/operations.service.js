import client from '@/api/client';

const page = ({ data }) => ({ items: data.data || [], meta: data.meta || null });

// Machine issues
export const listIssues = async (params) => page(await client.get('/machine-issues', { params }));
export const reportIssue = async (machineId, payload) => (await client.post(`/machines/${machineId}/issues`, payload)).data;
export const updateIssue = async (id, payload) => (await client.patch(`/machine-issues/${id}`, payload)).data.data;

// Waitlist
export const listWaitlist = async () => (await client.get('/waitlist')).data.data || [];
export const joinWaitlist = async (machineType, date) => (await client.post('/waitlist', { machine_type: machineType, booking_date: date })).data.data;
export const leaveWaitlist = async (id) => client.delete(`/waitlist/${id}`);

// Notifications
export const listNotifications = async (params) => page(await client.get('/notifications', { params }));
export const markNotificationRead = async (id) => client.patch(`/notifications/${id}/read`);
export const markAllNotificationsRead = async () => client.post('/notifications/read-all');

// Strikes and appeals
export const getStanding = async () => (await client.get('/me/standing')).data.data;
export const listStrikes = async (params) => page(await client.get('/strikes', { params }));
export const waiveStrike = async (id, reason) => client.patch(`/strikes/${id}/waive`, { reason });
export const appealStrike = async (id, message) => client.post(`/strikes/${id}/appeal`, { message });
export const listAppeals = async (params) => page(await client.get('/appeals', { params }));
export const reviewAppeal = async (id, status, reviewNote) => client.patch(`/appeals/${id}`, { status, review_note: reviewNote || null });
