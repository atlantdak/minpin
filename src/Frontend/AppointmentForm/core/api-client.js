import { sendForm } from '../../shared/sendForm.ts';

class ApiError extends Error {
  constructor(message, status, code, data) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.data = data;
  }
}

function buildUrl(base, path, params = {}) {
  const url = new URL(base + path, window.location.origin);
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null) url.searchParams.set(k, String(v));
  });
  return url.toString();
}

async function request(url, options, retryOpts = {}) {
  const { maxRetries = 2, retryDelay = 1000 } = retryOpts;
  let lastError;
  for (let attempt = 0; attempt <= maxRetries; attempt++) {
    try {
      const res = await fetch(url, options);
      if (!res.ok) {
        const body = await res.json().catch(() => ({}));
        throw new ApiError(body.message || `HTTP ${res.status}`, res.status, body.code, body.data);
      }
      return await res.json();
    } catch (err) {
      lastError = err;
      if (err instanceof ApiError) throw err;
      if (attempt < maxRetries) {
        await new Promise((r) => setTimeout(r, retryDelay * (attempt + 1)));
      }
    }
  }
  throw lastError;
}

export function createApiClient(restBase) {
  return {
    get(path, params = {}, retryOpts = {}) {
      const url = buildUrl(restBase, path, params);
      return request(url, { method: 'GET' }, retryOpts);
    },
    post(path, body = {}, opts = {}) {
      const { headers = {}, ...retryOpts } = opts;
      const url = buildUrl(restBase, path);
      return request(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', ...headers },
        body: JSON.stringify(body),
      }, retryOpts);
    },
    delete(path) {
      return request(buildUrl(restBase, path), { method: 'DELETE' }, { maxRetries: 0 });
    },
    upload(path, form, onProgress) {
      return sendForm(buildUrl(restBase, path), form, onProgress);
    },
  };
}
