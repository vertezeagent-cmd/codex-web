import { $, $$, h, icon, storage, formatBytes, basename, copyText, debounce, toast } from './util.js';
import { t, setStrings } from './i18n.js';
import { api, uploadFile, errorText, RunStream } from './api.js';
import { Turn } from './turn.js';
import { setMarkdownLabels } from './markdown.js';

const boot = JSON.parse($('#cw-boot').textContent);
setStrings(boot.strings);
setMarkdownLabels({ copy: t('turn.copy') });

const clockOffset = boot.serverTime * 1000 - Date.now();
const serverNow = () => Date.now() + clockOffset;

const desktop = window.matchMedia('(min-width: 960px)');
const coarsePointer = window.matchMedia('(pointer: coarse)').matches;
const SETTING_KEYS = ['model', 'effort', 'sandbox', 'cwd'];

const state = {
  chats: [],
  chat: null,
  turns: [],
  stream: null,
  running: null,
  sending: false,
  pending: [],
  stick: true,
  health: 'unknown',
  filter: '',
  menu: null,
  settings: loadDefaults(),
  enterSends: storage.get('cw.enter', !coarsePointer),
};

const el = {};

function loadDefaults() {
  const saved = storage.get('cw.settings', {}) || {};
  const out = { ...boot.defaults };
  for (const key of SETTING_KEYS) {
    if (typeof saved[key] === 'string' && (key !== 'cwd' || saved[key] !== '')) out[key] = saved[key];
  }
  return out;
}

/* ================================================================ theme === */

function effectiveTheme() {
  const mode = document.documentElement.dataset.theme;
  if (mode === 'dark' || mode === 'light') return mode;
  return window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
}

function applyTheme(mode) {
  document.documentElement.dataset.theme = mode;
  if (mode === 'auto') storage.remove('cw.theme');
  else storage.set('cw.theme', mode);
  const meta = $('meta[name="theme-color"]');
  if (meta) meta.content = effectiveTheme() === 'light' ? '#f6f6fa' : '#111117';
  setGroup('#set-theme', mode);
}

/* =============================================================== helpers === */

function relTime(seconds) {
  const diff = Math.max(0, Math.floor(serverNow() / 1000 - seconds));
  if (diff < 45) return t('time.now');
  if (diff < 3600) return t('time.minutes', { n: Math.max(1, Math.round(diff / 60)) });
  if (diff < 86400) return t('time.hours', { n: Math.round(diff / 3600) });
  return t('time.days', { n: Math.round(diff / 86400) });
}

function setGroup(selector, value) {
  for (const button of $$(selector + ' [data-value]')) {
    button.setAttribute('aria-checked', String(button.dataset.value === value));
  }
}

function bindGroup(selector, onChange) {
  $(selector).addEventListener('click', (event) => {
    const button = event.target.closest('[data-value]');
    if (!button) return;
    setGroup(selector, button.dataset.value);
    onChange(button.dataset.value);
  });
}

/* ============================================================== sidebar === */

function closeNav() {
  el.app.classList.remove('nav-open');
}

function toggleNav() {
  if (desktop.matches) {
    const root = document.documentElement;
    if (root.dataset.nav === 'collapsed') {
      delete root.dataset.nav;
      storage.remove('cw.nav');
    } else {
      root.dataset.nav = 'collapsed';
      storage.set('cw.nav', 'collapsed');
    }
  } else {
    el.app.classList.toggle('nav-open');
  }
}

async function refreshChats() {
  try {
    const data = await api.get('/api/chats');
    state.chats = data.chats;
    renderChats();
    if (state.chat) {
      const current = state.chats.find((c) => c.id === state.chat.id);
      if (current && current.title !== state.chat.title) {
        state.chat.title = current.title;
        setTitle();
      }
    }
  } catch { /* the status dot reports connectivity */ }
}

function renderChats() {
  const list = el.chatList;
  list.replaceChildren();
  const query = state.filter.trim().toLowerCase();
  const chats = query ? state.chats.filter((c) => c.title.toLowerCase().includes(query)) : state.chats;
  if (!chats.length) {
    list.append(h('div', { class: 'list-empty' }, state.chats.length ? t('sidebar.no_match') : t('sidebar.empty')));
    return;
  }
  for (const chat of chats) list.append(chatItem(chat));
}

function chatItem(chat) {
  const active = state.chat?.id === chat.id;
  const link = h('a', { class: 'chat-link', href: '#/c/' + chat.id },
    h('span', { class: 'chat-title', dir: 'auto' }, chat.title),
    h('span', { class: 'chat-sub' }, chat.running ? h('span', { class: 'pulse' }) : null, h('span', null, relTime(chat.updated))));
  link.addEventListener('click', () => {
    if (!desktop.matches) closeNav();
  });
  const more = h('button', { class: 'icon-btn chat-more', type: 'button', 'aria-label': t('sidebar.more') }, icon('more'));
  more.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopPropagation();
    openMenu(more, chat);
  });
  return h('div', { class: 'chat-item' + (active ? ' is-active' : ''), 'data-id': chat.id }, link, more);
}

function closeMenu() {
  state.menu?.remove();
  state.menu = null;
}

function openMenu(anchor, chat) {
  closeMenu();
  const menu = h('div', { class: 'menu', role: 'menu' },
    h('button', { type: 'button', role: 'menuitem', onclick: () => { closeMenu(); startRename(chat.id); } }, icon('pencil'), t('sidebar.rename')),
    h('button', { type: 'button', role: 'menuitem', class: 'danger', onclick: () => { closeMenu(); removeChat(chat); } }, icon('trash'), t('sidebar.delete')));
  document.body.append(menu);
  const rect = anchor.getBoundingClientRect();
  const width = menu.offsetWidth;
  const left = boot.dir === 'rtl' ? rect.left : rect.right - width;
  menu.style.top = Math.min(rect.bottom + 4, window.innerHeight - menu.offsetHeight - 8) + 'px';
  menu.style.left = Math.max(8, Math.min(left, window.innerWidth - width - 8)) + 'px';
  state.menu = menu;
  const outside = (event) => {
    if (menu.contains(event.target)) return;
    closeMenu();
    document.removeEventListener('pointerdown', outside, true);
  };
  setTimeout(() => document.addEventListener('pointerdown', outside, true), 0);
}

function startRename(id) {
  const title = $(`.chat-item[data-id="${id}"] .chat-title`);
  const chat = state.chats.find((c) => c.id === id);
  if (!title || !chat) return;
  const input = h('input', { class: 'rename-input', type: 'text', maxlength: '80', value: chat.title, 'aria-label': t('sidebar.rename') });
  title.replaceWith(input);
  input.focus();
  input.select();
  let finished = false;
  const commit = async (save) => {
    if (finished) return;
    finished = true;
    const value = input.value.trim();
    if (save && value && value !== chat.title) {
      try {
        await api.post('/api/chat/rename', { id, title: value });
        chat.title = value;
        if (state.chat?.id === id) {
          state.chat.title = value;
          setTitle();
        }
      } catch (error) {
        toast(errorText(error), 'error');
      }
    }
    renderChats();
  };
  input.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      commit(true);
    } else if (event.key === 'Escape') {
      commit(false);
    }
  });
  input.addEventListener('blur', () => commit(true));
  input.addEventListener('click', (event) => event.preventDefault());
}

async function removeChat(chat) {
  if (!window.confirm(t('sidebar.delete_confirm'))) return;
  try {
    await api.post('/api/chat/delete', { id: chat.id });
    if (state.chat?.id === chat.id) location.hash = '';
    await refreshChats();
  } catch (error) {
    toast(errorText(error), 'error');
  }
}

/* ================================================================ chats === */

function setTitle() {
  const name = state.chat?.title || boot.title;
  el.topTitle.textContent = name;
  document.title = (state.running ? '● ' : '') + (state.chat?.title ? state.chat.title + ' · ' : '') + boot.title;
}

function clearTurns() {
  for (const turn of state.turns) turn.el.remove();
  state.turns = [];
  el.inner.classList.remove('has-turns');
}

function makeTurn(data) {
  const turn = new Turn(data, { onChange: scheduleScroll, serverNow });
  state.turns.push(turn);
  el.turns.append(turn.el);
  el.inner.classList.add('has-turns');
  return turn;
}

function detachStream() {
  state.stream?.stop();
  state.stream = null;
  state.running = null;
}

async function route() {
  closeMenu();
  const match = location.hash.match(/^#\/c\/([a-f0-9]{16})$/);
  if (match) await openChat(match[1]);
  else showNew();
}

async function openChat(id) {
  if (state.chat?.id === id && state.turns.length) {
    renderChats();
    return;
  }
  detachStream();
  let data;
  try {
    data = await api.get('/api/chat?id=' + id);
  } catch (error) {
    toast(errorText(error), 'error');
    history.replaceState(null, '', location.pathname);
    showNew();
    return;
  }
  const chat = data.chat;
  state.chat = chat;
  state.settings = { ...state.settings, ...chat.settings };
  clearTurns();
  let active = null;
  for (const record of chat.turns) {
    const turn = makeTurn(record);
    for (const event of record.events || []) turn.apply(event);
    turn.setStatus(turn.status);
    if (turn.active && record.run_id === chat.active_run) active = { turn, after: record.last_seq || 0 };
  }
  state.stick = true;
  setTitle();
  renderChats();
  updateContext();
  updateRunUi();
  requestAnimationFrame(() => {
    el.thread.scrollTop = el.thread.scrollHeight;
  });
  if (active) attach(active.turn, active.after);
}

function showNew() {
  detachStream();
  state.chat = null;
  state.settings = loadDefaults();
  clearTurns();
  setTitle();
  renderChats();
  updateContext();
  updateRunUi();
  el.jump.hidden = true;
  if (desktop.matches) el.prompt.focus();
}

function newChat() {
  closeNav();
  if (location.hash) location.hash = '';
  else showNew();
}

/* ================================================================= runs === */

let reconnectTimer = null;

function attach(turn, after) {
  detachStream();
  state.running = turn;
  const stream = new RunStream(turn.runId, {
    after,
    transport: boot.transport,
    onEvent: (event) => {
      turn.apply(event, { live: true });
      // The run is over as soon as its final event arrives; do not wait for the stream to close.
      if (!turn.active && state.running === turn) onRunEnd(turn, turn.status);
    },
    onEnd: (status) => onRunEnd(turn, status),
    onState: (value) => {
      clearTimeout(reconnectTimer);
      if (value === 'live') turn.setReconnecting(false);
      else reconnectTimer = setTimeout(() => turn.setReconnecting(true), 1500);
    },
  });
  state.stream = stream;
  stream.start();
  updateRunUi();
}

function onRunEnd(turn, status) {
  if (!turn.active && state.running !== turn) return;
  clearTimeout(reconnectTimer);
  turn.setReconnecting(false);
  if (state.running === turn) {
    state.running = null;
    state.stream = null;
  }
  if (turn.active) turn.setStatus(['done', 'failed', 'stopped'].includes(status) ? status : 'failed');
  updateRunUi();
  refreshChats();
}

async function send() {
  if (state.running || state.sending) return;
  const text = el.prompt.value.trim();
  const files = state.pending.filter((p) => p.status === 'ready');
  if (state.pending.some((p) => p.status === 'uploading')) return;
  if (!text && !files.length) return;

  state.sending = true;
  updateRunUi();
  try {
    const result = await api.post('/api/send', {
      chat_id: state.chat?.id,
      prompt: text,
      attachments: files.map((p) => p.meta.id),
      settings: pickSettings(state.settings),
    });
    const created = !state.chat;
    state.chat = result.chat;
    if (created) history.replaceState(null, '', '#/c/' + result.chat.id);
    const record = result.chat.turns[result.chat.turns.length - 1];

    el.prompt.value = '';
    autosize();
    clearPending(false);
    const turn = makeTurn({ ...record, status: 'running' });
    state.stick = true;
    setTitle();
    attach(turn, 0);
    scheduleScroll();
    updateContext();
    refreshChats();
  } catch (error) {
    toast(errorText(error), 'error');
    if (error.code === 'bad_cwd') openSettings();
  } finally {
    state.sending = false;
    updateRunUi();
  }
}

async function stop() {
  const turn = state.running;
  if (!turn) return;
  el.stop.classList.add('is-wait');
  try {
    await api.post('/api/stop', { run: turn.runId });
    turn.setStatus('stopping');
  } catch (error) {
    toast(errorText(error), 'error');
    el.stop.classList.remove('is-wait');
  }
}

function updateRunUi() {
  const running = !!state.running;
  const uploading = state.pending.some((p) => p.status === 'uploading');
  const hasInput = el.prompt.value.trim() !== '' || state.pending.some((p) => p.status === 'ready');
  el.send.hidden = running;
  el.stop.hidden = !running;
  if (!running) el.stop.classList.remove('is-wait');
  el.send.disabled = state.sending || uploading || !hasInput;
  updateDot();
  setTitle();
}

/* =============================================================== status === */

async function checkHealth() {
  try {
    const info = await api.get('/api/health');
    state.health = info.codex.found ? 'ok' : 'warn';
    state.codexPath = info.codex.path;
  } catch {
    state.health = 'down';
  }
  updateDot();
}

function updateDot() {
  const value = state.health === 'down' ? 'down' : state.running ? 'busy' : state.health;
  el.dot.dataset.state = value;
  const labels = { ok: 'status.online', warn: 'status.no_codex', down: 'status.offline', busy: 'status.running' };
  el.dot.title = labels[value] ? t(labels[value]) : '';
}

/* =============================================================== scrolling = */

function nearBottom() {
  return el.thread.scrollHeight - el.thread.scrollTop - el.thread.clientHeight < 90;
}

let scrollFrame = 0;
function scheduleScroll() {
  if (scrollFrame) return;
  scrollFrame = requestAnimationFrame(() => {
    scrollFrame = 0;
    if (state.stick) el.thread.scrollTop = el.thread.scrollHeight;
    else if (state.running) el.jump.hidden = false;
  });
}

/* ============================================================== composer === */

function autosize() {
  const area = el.prompt;
  area.style.height = 'auto';
  area.style.height = Math.min(area.scrollHeight, window.innerHeight * 0.38) + 'px';
}

function renderPending() {
  const box = el.attachments;
  box.replaceChildren();
  box.hidden = state.pending.length === 0;
  for (const item of state.pending) {
    const thumb = h('span', { class: 'att-thumb' }, item.preview ? h('img', { src: item.preview, alt: '' }) : icon(item.image ? 'image' : 'file'));
    const bar = h('i');
    bar.style.width = (item.status === 'uploading' ? Math.round(item.progress * 100) : item.status === 'ready' ? 100 : 0) + '%';
    item.bar = bar;
    const remove = h('button', { class: 'att-remove', type: 'button', 'aria-label': t('composer.remove') }, icon('x'));
    remove.addEventListener('click', () => removePending(item));
    box.append(h('div', { class: 'att' + (item.status === 'error' ? ' is-error' : ''), title: item.name },
      thumb,
      h('span', { class: 'att-info' },
        h('span', { class: 'att-name' }, item.name),
        h('span', { class: 'att-size' }, item.status === 'error' ? item.error : item.status === 'uploading' ? t('composer.uploading') : formatBytes(item.size))),
      remove,
      h('span', { class: 'att-bar' }, bar)));
  }
}

function removePending(item) {
  item.abort?.();
  if (item.preview) URL.revokeObjectURL(item.preview);
  state.pending = state.pending.filter((p) => p !== item);
  renderPending();
  updateRunUi();
}

function clearPending(abort = true) {
  for (const item of state.pending) {
    if (abort) item.abort?.();
    if (item.preview) URL.revokeObjectURL(item.preview);
  }
  state.pending = [];
  renderPending();
}

function addFiles(list) {
  for (const file of Array.from(list)) {
    if (state.pending.length >= 10) break;
    const image = /^image\/(png|jpeg|gif|webp)$/.test(file.type);
    const item = {
      file, name: file.name || 'image.png', size: file.size, image,
      preview: image ? URL.createObjectURL(file) : null,
      progress: 0, status: 'uploading', meta: null, error: '', bar: null, abort: null,
    };
    const upload = uploadFile(file, (value) => {
      item.progress = value;
      if (item.bar) item.bar.style.width = Math.round(value * 100) + '%';
    });
    item.abort = upload.abort;
    upload.promise
      .then((meta) => {
        item.status = 'ready';
        item.meta = meta;
      })
      .catch((error) => {
        if (error.code === 'aborted') return;
        item.status = 'error';
        item.error = errorText(error);
      })
      .finally(() => {
        renderPending();
        updateRunUi();
      });
    state.pending.push(item);
  }
  renderPending();
  updateRunUi();
}

function hasFiles(event) {
  return Array.from(event.dataTransfer?.types || []).includes('Files');
}

function bindComposer() {
  el.prompt.addEventListener('input', () => {
    autosize();
    updateRunUi();
  });
  el.prompt.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' || event.isComposing || event.shiftKey) return;
    if ((state.enterSends && !coarsePointer) || event.ctrlKey || event.metaKey) {
      event.preventDefault();
      send();
    }
  });
  el.prompt.addEventListener('paste', (event) => {
    const files = Array.from(event.clipboardData?.files || []);
    if (files.length) {
      event.preventDefault();
      addFiles(files);
    }
  });
  el.composer.addEventListener('submit', (event) => {
    event.preventDefault();
    send();
  });
  el.stop.addEventListener('click', stop);
  el.attach.addEventListener('click', () => el.fileInput.click());
  el.fileInput.addEventListener('change', () => {
    addFiles(el.fileInput.files);
    el.fileInput.value = '';
  });
  el.context.addEventListener('click', openSettings);

  let depth = 0;
  window.addEventListener('dragenter', (event) => {
    if (!hasFiles(event)) return;
    depth++;
    el.dropzone.hidden = false;
  });
  window.addEventListener('dragover', (event) => {
    if (hasFiles(event)) event.preventDefault();
  });
  window.addEventListener('dragleave', (event) => {
    if (!hasFiles(event)) return;
    depth = Math.max(0, depth - 1);
    if (!depth) el.dropzone.hidden = true;
  });
  window.addEventListener('drop', (event) => {
    if (!hasFiles(event)) return;
    event.preventDefault();
    depth = 0;
    el.dropzone.hidden = true;
    addFiles(event.dataTransfer.files);
  });

  for (const chip of $$('[data-suggest]')) {
    chip.addEventListener('click', () => {
      el.prompt.value = chip.dataset.suggest;
      autosize();
      updateRunUi();
      el.prompt.focus();
    });
  }
}

/* ============================================================== settings === */

function pickSettings(source) {
  const out = {};
  for (const key of SETTING_KEYS) out[key] = source[key] ?? '';
  return out;
}

function updateContext() {
  const cwd = state.settings.cwd || '';
  el.ctxLabel.textContent = basename(cwd);
  const mode = state.settings.sandbox;
  el.context.dataset.danger = mode === 'danger-full-access' ? '1' : '';
  el.context.title = `${t('composer.context')}\n${cwd}\n${t('sandbox.' + mode)}`;
}

const saveChatSettings = debounce(async () => {
  if (!state.chat) return;
  try {
    const result = await api.post('/api/chat/settings', { id: state.chat.id, settings: pickSettings(state.settings) });
    state.settings = { ...state.settings, ...result.settings };
    el.cwdError.hidden = true;
  } catch (error) {
    el.cwdError.textContent = errorText(error);
    el.cwdError.hidden = false;
  }
}, 350);

function commitSettings(patch) {
  state.settings = { ...state.settings, ...patch };
  storage.set('cw.settings', pickSettings(state.settings));
  updateContext();
  saveChatSettings();
}

function openSettings() {
  $('#set-model').value = state.settings.model || '';
  $('#set-cwd').value = state.settings.cwd || '';
  el.cwdError.hidden = true;
  setGroup('#set-effort', state.settings.effort || '');
  setGroup('#set-sandbox', state.settings.sandbox);
  setGroup('#set-theme', document.documentElement.dataset.theme || 'auto');
  $('#set-enter').checked = state.enterSends;
  $('#set-lang').value = boot.lang;
  if (!el.settings.open) el.settings.showModal();
}

function bindSettings() {
  const select = $('#set-lang');
  for (const [code, name] of Object.entries(boot.languages)) select.append(h('option', { value: code }, name));
  select.addEventListener('change', () => {
    document.cookie = `cw_lang=${select.value}; path=/; max-age=31536000; SameSite=Strict`;
    location.reload();
  });

  $('#set-model').addEventListener('change', (event) => commitSettings({ model: event.target.value.trim() }));
  $('#set-cwd').addEventListener('change', (event) => commitSettings({ cwd: event.target.value.trim() }));
  bindGroup('#set-effort', (value) => commitSettings({ effort: value }));
  bindGroup('#set-sandbox', (value) => commitSettings({ sandbox: value }));
  bindGroup('#set-theme', applyTheme);
  $('#set-enter').addEventListener('change', (event) => {
    state.enterSends = event.target.checked;
    storage.set('cw.enter', state.enterSends);
  });

  $('#settings-close').addEventListener('click', () => el.settings.close());
  el.settings.addEventListener('click', (event) => {
    if (event.target === el.settings) el.settings.close();
  });
  $('#btn-settings-side').addEventListener('click', () => {
    closeNav();
    openSettings();
  });

  $('#btn-doctor').addEventListener('click', runDoctor);
  bindFolders();
}

async function runDoctor() {
  const button = $('#btn-doctor');
  const out = $('#doctor-out');
  button.disabled = true;
  button.firstElementChild.textContent = t('settings.checking');
  out.hidden = false;
  out.textContent = '...';
  try {
    const info = await api.get('/api/doctor');
    const lines = [`PHP ${info.php}`];
    if (info.codex.found) {
      lines.push(`${t('doctor.found')}`, `${t('doctor.path')}: ${info.codex.path}`);
      if (info.codex.version) lines.push(`${t('doctor.version')}: ${info.codex.version}`);
      if (info.codex.login) lines.push(`${t('doctor.login')}: ${info.codex.login}`);
    } else {
      lines.push(t('doctor.missing'));
    }
    lines.push(`${t('doctor.data')}: ${info.data}`);
    out.textContent = lines.join('\n');
  } catch (error) {
    out.textContent = errorText(error);
  } finally {
    button.disabled = false;
    button.firstElementChild.textContent = t('settings.check');
  }
}

/* ============================================================== folders === */

const folders = { path: '', parent: null, home: '' };

async function browse(path) {
  const hidden = $('#folder-hidden').checked ? '&hidden=1' : '';
  try {
    const data = await api.get('/api/fs?path=' + encodeURIComponent(path || '') + hidden);
    folders.path = data.path;
    folders.parent = data.parent;
    folders.home = data.home;
    const drives = data.path === '::drives';
    $('#folder-path').textContent = drives ? '' : data.path;
    $('#folder-up').disabled = data.parent === null;
    $('#folder-select').disabled = drives;
    const list = $('#folder-list');
    list.replaceChildren();
    if (!data.dirs.length) list.append(h('div', { class: 'list-empty' }, t('folders.empty')));
    for (const dir of data.dirs) {
      list.append(h('button', { class: 'folder-item', type: 'button', onclick: () => browse(dir.path) }, icon('folder'), h('span', null, dir.name)));
    }
    list.scrollTop = 0;
  } catch (error) {
    toast(errorText(error), 'error');
  }
}

function bindFolders() {
  const dialog = $('#folders');
  $('#btn-browse').addEventListener('click', () => {
    dialog.showModal();
    browse($('#set-cwd').value || state.settings.cwd);
  });
  $('#folders-close').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) dialog.close();
  });
  $('#folder-up').addEventListener('click', () => folders.parent !== null && browse(folders.parent));
  $('#folder-home').addEventListener('click', () => browse(folders.home));
  $('#folder-hidden').addEventListener('change', () => browse(folders.path));
  $('#folder-select').addEventListener('click', () => {
    $('#set-cwd').value = folders.path;
    commitSettings({ cwd: folders.path });
    dialog.close();
  });
}

/* ================================================================== init === */

function bindShell() {
  $('#btn-menu').addEventListener('click', toggleNav);
  $('#btn-close-side').addEventListener('click', closeNav);
  $('#scrim').addEventListener('click', closeNav);
  $('#btn-new').addEventListener('click', newChat);
  $('#btn-new-side').addEventListener('click', newChat);
  $('#btn-theme').addEventListener('click', () => applyTheme(effectiveTheme() === 'dark' ? 'light' : 'dark'));
  $('#chat-search').addEventListener('input', (event) => {
    state.filter = event.target.value;
    renderChats();
  });
  el.jump.addEventListener('click', () => {
    state.stick = true;
    el.jump.hidden = true;
    el.thread.scrollTo({ top: el.thread.scrollHeight, behavior: 'smooth' });
  });
  el.thread.addEventListener('scroll', () => {
    state.stick = nearBottom();
    if (state.stick) el.jump.hidden = true;
  }, { passive: true });
  el.thread.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy-code]');
    if (!button) return;
    const code = button.closest('.code-block')?.querySelector('pre')?.textContent ?? '';
    if (await copyText(code)) {
      const label = button.querySelector('span');
      label.textContent = t('turn.copied');
      button.classList.add('is-done');
      setTimeout(() => {
        label.textContent = t('turn.copy');
        button.classList.remove('is-done');
      }, 1600);
    }
  });
  window.addEventListener('hashchange', route);
  window.addEventListener('resize', autosize);
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closeMenu();
      if (!desktop.matches) closeNav();
    }
  });
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
      checkHealth();
      refreshChats();
    }
  });
  new ResizeObserver(scheduleScroll).observe(el.inner);
}

export async function init() {
  Object.assign(el, {
    app: $('#app'), thread: $('#thread'), inner: $('#thread-inner'), turns: $('#turns'), jump: $('#jump'),
    chatList: $('#chat-list'), topTitle: $('#top-title'), dot: $('#status-dot'),
    composer: $('#composer'), prompt: $('#prompt'), send: $('#btn-send'), stop: $('#btn-stop'),
    attach: $('#btn-attach'), fileInput: $('#file-input'), attachments: $('#attachments'),
    context: $('#btn-context'), ctxLabel: $('#ctx-label'), dropzone: $('#dropzone'),
    settings: $('#settings'), cwdError: $('#set-cwd-error'),
  });

  applyTheme(document.documentElement.dataset.theme || 'auto');
  bindShell();
  bindComposer();
  bindSettings();
  updateContext();
  updateRunUi();

  await refreshChats();
  await route();
  checkHealth();

  setInterval(() => state.running?.tick(), 1000);
  setInterval(() => {
    if (!document.hidden && state.chats.some((c) => c.running)) refreshChats();
  }, 6000);
  setInterval(() => {
    if (!document.hidden) checkHealth();
  }, 30000);
}
