import { t, has } from './i18n.js';

export class ApiError extends Error {
  constructor(code, message, status = 0) {
    super(message);
    this.code = code;
    this.status = status;
  }
}

const ALIASES = { no_files: 'too_large', too_many: 'upload_failed' };

/** A message for the user: translated when we know the error code. */
export function errorText(err) {
  const code = ALIASES[err?.code] ?? err?.code;
  const key = 'error.' + code;
  if (has(key)) return t(key);
  return err?.message || t('error.generic');
}

async function request(method, url, body) {
  const headers = { 'X-Codex-Web': '1' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  let response;
  try {
    response = await fetch(url, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
      credentials: 'same-origin',
      cache: 'no-store',
    });
  } catch {
    throw new ApiError('network', t('error.network'), 0);
  }
  let data = null;
  try {
    data = await response.json();
  } catch { /* not JSON */ }
  if (!response.ok) {
    if (response.status === 401) setTimeout(() => location.reload(), 300);
    throw new ApiError(data?.error?.code ?? 'http', data?.error?.message ?? response.statusText, response.status);
  }
  return data;
}

export const api = {
  get: (url) => request('GET', url),
  post: (url, body = {}) => request('POST', url, body),
};

/** Upload one file with progress. Returns { promise, abort }. */
export function uploadFile(file, onProgress) {
  const xhr = new XMLHttpRequest();
  const promise = new Promise((resolve, reject) => {
    xhr.open('POST', '/api/upload');
    xhr.setRequestHeader('X-Codex-Web', '1');
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable) onProgress?.(event.loaded / event.total);
    };
    xhr.onload = () => {
      let data = null;
      try {
        data = JSON.parse(xhr.responseText);
      } catch { /* ignore */ }
      if (xhr.status >= 200 && xhr.status < 300 && data?.files?.[0]) {
        resolve(data.files[0]);
      } else {
        reject(new ApiError(data?.error?.code ?? 'upload_failed', data?.error?.message ?? 'Upload failed', xhr.status));
      }
    };
    xhr.onerror = () => reject(new ApiError('network', t('error.network'), 0));
    xhr.onabort = () => reject(new ApiError('aborted', 'aborted', 0));
    const form = new FormData();
    form.append('files[]', file, file.name || 'pasted-image.png');
    xhr.send(form);
  });
  return { promise, abort: () => xhr.abort() };
}

const isActive = (status) => status === 'queued' || status === 'running';

/**
 * Follows the events of one run. Uses server-sent events when the server
 * supports them and falls back to polling. Reconnects resume from the last
 * event seen, so a dropped connection never loses output.
 */
export class RunStream {
  constructor(runId, { after = 0, transport = 'sse', onEvent, onEnd, onState }) {
    this.runId = runId;
    this.last = after;
    this.transport = transport;
    this.onEvent = onEvent;
    this.onEnd = onEnd;
    this.onState = onState;
    this.closed = false;
    this.source = null;
    this.timer = null;
    this.polling = false;
    this.onVisible = () => {
      if (document.hidden || this.closed) return;
      if (this.polling) {
        clearTimeout(this.timer);
        this.#poll();
      } else if (this.source && this.source.readyState !== EventSource.OPEN) {
        this.source.close();
        this.#open();
      }
    };
  }

  start() {
    document.addEventListener('visibilitychange', this.onVisible);
    if (this.transport === 'sse' && 'EventSource' in window) this.#open();
    else this.#poll();
  }

  stop() {
    this.closed = true;
    this.source?.close();
    clearTimeout(this.timer);
    document.removeEventListener('visibilitychange', this.onVisible);
  }

  #emit(event) {
    if (event.seq <= this.last) return;
    this.last = event.seq;
    this.onEvent?.(event);
  }

  #finish(status) {
    if (this.closed) return;
    this.stop();
    this.onEnd?.(status);
  }

  #open() {
    const source = new EventSource(`/api/stream?run=${encodeURIComponent(this.runId)}&after=${this.last}`);
    this.source = source;
    source.onopen = () => this.onState?.('live');
    source.onmessage = (message) => {
      try {
        this.#emit(JSON.parse(message.data));
        this.onState?.('live');
      } catch { /* ignore malformed frame */ }
    };
    source.addEventListener('end', (message) => {
      let status = 'unknown';
      try {
        status = JSON.parse(message.data).status;
      } catch { /* ignore */ }
      this.#finish(status);
    });
    source.onerror = () => {
      if (this.closed) return;
      this.onState?.('reconnecting');
      if (source.readyState === EventSource.CLOSED) {
        source.close();
        this.#poll();
      }
    };
  }

  #poll() {
    if (this.closed) return;
    this.polling = true;
    this.source?.close();
    let delay = 450;
    const tick = async () => {
      if (this.closed) return;
      try {
        const data = await api.get(`/api/events?run=${encodeURIComponent(this.runId)}&after=${this.last}`);
        this.onState?.('live');
        for (const event of data.events) this.#emit(event);
        if (!isActive(data.status) && data.events.length === 0) {
          this.#finish(data.status);
          return;
        }
        delay = data.events.length ? 120 : (document.hidden ? 2000 : 450);
      } catch (error) {
        if (error.status === 404 || error.status === 401) {
          this.#finish('unknown');
          return;
        }
        this.onState?.('reconnecting');
        delay = Math.min(5000, delay * 2);
      }
      this.timer = setTimeout(tick, delay);
    };
    tick();
  }
}
