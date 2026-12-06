import { AxiosError } from 'axios';
import { commit, getDb, refreshFromStorage } from './db';
import { HttpError, unauthenticated } from './http';
import { findRoute } from './routes';
import { runDueJobs, userById } from './services';

/**
 * The "server": takes an axios request config, runs the matching handler against the
 * localStorage database and answers with the same status codes and JSON the Laravel API gave.
 */

const LATENCY_MS = 40;
const sleep = (ms) => new Promise((resolve) => { setTimeout(resolve, ms); });

const ALLOWED_WHEN_PASSWORD_MUST_CHANGE = ['/user', '/user/password', '/logout'];

function requestPath(config) {
  let path = String(config.url || '').split('?')[0].replace(/^https?:\/\/[^/]+/, '');
  if (config.baseURL) {
    const base = String(config.baseURL).replace(/^https?:\/\/[^/]+/, '').replace(/\/$/, '');
    if (base && path.startsWith(base)) path = path.slice(base.length);
  }
  path = path.replace(/^\/api(?=\/)/, '');
  return `/${path.replace(/^\/+/, '').replace(/\/+$/, '')}`;
}

function requestQuery(config) {
  const query = {};
  const raw = String(config.url || '').split('?')[1];
  if (raw) new URLSearchParams(raw).forEach((value, key) => { query[key] = value; });
  Object.entries(config.params || {}).forEach(([key, value]) => {
    if (value !== undefined && value !== null) query[key] = String(value);
  });
  return query;
}

function requestBody(config) {
  if (!config.data) return {};
  if (typeof config.data === 'string') {
    try {
      return JSON.parse(config.data);
    } catch {
      return {};
    }
  }
  return config.data;
}

function bearer(config) {
  const headers = config.headers || {};
  const value = (typeof headers.get === 'function' ? headers.get('Authorization') : headers.Authorization) || '';
  return String(value).replace(/^Bearer\s+/i, '');
}

function authenticate(token, path) {
  const row = token ? getDb().tokens.find((t) => t.token === token) : null;
  const user = row ? userById(row.user_id) : null;
  if (!user || user.deleted_at) throw unauthenticated();
  if (!user.is_active) {
    getDb().tokens = getDb().tokens.filter((t) => t.user_id !== user.id);
    throw new HttpError(403, { message: 'Your account has been deactivated. Contact the laundry office.' });
  }
  if (user.must_change_password && !ALLOWED_WHEN_PASSWORD_MUST_CHANGE.includes(path)) {
    throw new HttpError(403, { message: 'You must choose your own password before continuing.', must_change_password: true });
  }
  return user;
}

function execute(config) {
  const method = String(config.method || 'get').toUpperCase();
  const path = requestPath(config);
  refreshFromStorage();
  getDb();

  const found = findRoute(method, path);
  if (!found) throw new HttpError(404, { message: `The route ${path.replace(/^\//, '')} could not be found.` });

  const token = bearer(config);
  const user = found.route.auth ? authenticate(token, path) : null;
  runDueJobs();
  return found.route.handler({
    user,
    token,
    params: found.params,
    query: requestQuery(config),
    body: requestBody(config),
  });
}

export async function handleRequest(config) {
  await sleep(LATENCY_MS);

  let result;
  try {
    result = execute(config);
    commit();
  } catch (error) {
    commit();
    if (error instanceof HttpError) {
      result = { status: error.status, body: error.body };
    } else {
      console.error(error);
      result = { status: 500, body: { message: 'Something went wrong in the local data store.' } };
    }
  }

  const response = {
    data: result.body,
    status: result.status,
    statusText: result.status >= 400 ? 'Error' : 'OK',
    headers: {},
    config,
    request: {},
  };
  if (result.status >= 400) {
    throw new AxiosError(
      `Request failed with status code ${result.status}`,
      result.status >= 500 ? AxiosError.ERR_BAD_RESPONSE : AxiosError.ERR_BAD_REQUEST,
      config,
      response.request,
      response,
    );
  }
  return response;
}
