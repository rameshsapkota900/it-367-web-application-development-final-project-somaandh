import client from '@/api/client';

/** The numbers on the staff and admin home pages. */
export async function getAnalytics() {
  const { data } = await client.get('/dashboard/summary');
  return data.data;
}
