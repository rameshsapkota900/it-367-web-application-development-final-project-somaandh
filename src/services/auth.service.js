import client from '@/api/client';
import { setToken, clearToken } from '@/utils/storage';

export async function login({ email, password }) {
  const { data } = await client.post('/login', { email, password });
  setToken(data.token);
  return data.user;
}

export async function register({ name, email, password }) {
  const { data } = await client.post('/register', { name, email, password });
  setToken(data.token);
  return data.user;
}

// GET /user returns a JsonResource, so Laravel wraps it in { data: {...} }.
export async function fetchProfile() {
  const { data } = await client.get('/user');
  return data.data;
}

export async function logout() {
  try {
    await client.post('/logout');
  } finally {
    clearToken();
  }
}

export async function logoutAll() {
  await client.post('/logout-all');
  clearToken();
}

// A student gives their own student ID, room number and phone number.
export async function updateProfile({ student_id, dorm_room, phone }) {
  const { data } = await client.put('/user/profile', { student_id, dorm_room, phone });
  return data.data;
}

export async function changePassword({ currentPassword, password, passwordConfirmation }) {
  const { data } = await client.put('/user/password', {
    current_password: currentPassword,
    password,
    password_confirmation: passwordConfirmation,
  });
  return data.user;
}
