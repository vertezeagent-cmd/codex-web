import { h, icon, formatDuration, formatCount, basename, copyText, reducedMotion } from './util.js';
import { t } from './i18n.js';
import { renderMarkdown } from './markdown.js';

const ACTIVE = new Set(['queued', 'running', 'stopping']);

/** Show the command without the shell wrapper Codex adds around it. */
function cleanCommand(command) {
  const text = String(command ?? '').trim();
  const m = text.match(/^(?:\/\S*\/)?(?:bash|sh|zsh)\s+-lc\s+(['"])([\s\S]*)\1$/);
  return (m ? m[2] : text).replace(/\\"/g, '"');
}

function firstLine(text) {
  return String(text ?? '').split('\n').find((line) => line.trim() !== '')?.trim() ?? '';
}

function stripMarkup(text) {
  return String(text ?? '').replace(/[*_`#]/g, '').trim();
}

/**
 * One conversation turn: the user's message plus everything Codex did in
 * response. It owns its DOM and updates it incrementally as events arrive.
 */
export class Turn {
  /**
   * @param {object} data   turn record from the API
   * @param {{onChange:()=>void, serverNow:()=>number}} hooks
   */
  constructor(data, hooks) {
    this.data = data;
    this.hooks = hooks;
    this.status = data.status || 'running';
    this.items = new Map();
    this.messages = new Map();
    this.usage = data.usage || null;
    this.startedAt = (data.started || data.ts || Math.floor(hooks.serverNow() / 1000)) * 1000;
    this.finishedAt = data.finished ? data.finished * 1000 : null;
    this.activity = '';
    this.notices = new Set();
    this.reconnecting = false;
    this.#build();
  }

  get runId() {
    return this.data.run_id;
  }

  get active() {
    return ACTIVE.has(this.status);
  }

  /* ---------------------------------------------------------------- build */

  #build() {
    const { prompt, attachments } = this.data;

    const user = h('div', { class: 'msg-user' });
    const images = (attachments || []).filter((a) => a.image);
    const files = (attachments || []).filter((a) => !a.image);
    if (images.length || files.length) {
      user.append(h('div', { class: 'bubble-files' },
        images.map((a) => h('a', { href: `/api/file?id=${a.id}`, target: '_blank', rel: 'noopener' },
          h('img', { class: 'thumb', src: `/api/file?id=${a.id}`, alt: a.name, loading: 'lazy' }))),
        files.map((a) => h('a', { class: 'file-chip', href: `/api/file?id=${a.id}`, target: '_blank', rel: 'noopener', title: a.name },
          icon('file'), h('span', null, a.name)))));
    }
    if (prompt) user.append(h('div', { class: 'bubble', dir: 'auto' }, prompt));

    this.status$ = h('span', { class: 'a-status' });
    this.head = h('div', { class: 'a-head' }, h('span', { class: 'avatar' }, icon('sparkle')), this.status$);
    this.body = h('div', { class: 'a-body' });
    this.foot = h('div', { class: 'a-foot' });
    this.assistant = h('div', { class: 'msg-assistant' }, this.head, this.body, this.foot);

    this.el = h('article', { class: 'turn', 'data-run': this.runId }, user, this.assistant);
    this.#renderHead();
    this.#renderFoot();
  }

  /* --------------------------------------------------------------- events */

  /** Apply one event. `live` enables the reveal animation for new messages. */
  apply(event, { live = false } = {}) {
    switch (event.type) {
      case 'cw.started':
        if (this.status === 'queued') this.setStatus('running');
        this.startedAt = Math.min(this.startedAt, event.ts * 1000) || event.ts * 1000;
        break;
      case 'cw.stopping':
        this.setStatus('stopping');
        break;
      case 'cw.failed':
        this.#notice('error', event.message);
        break;
      case 'cw.exit':
        this.usage = event.usage || this.usage;
        this.finishedAt = event.ts * 1000;
        this.setStatus(event.status);
        break;
      case 'turn.completed':
        this.usage = event.usage || this.usage;
        this.#clearWarning();
        break;
      case 'turn.failed':
        this.#notice('error', event.error?.message || t('turn.failed'));
        break;
      case 'error':
        this.#warning(event.message);
        break;
      case 'item.started':
      case 'item.updated':
      case 'item.completed':
        this.#clearWarning();
        this.#item(event.type, event.item, live);
        break;
      default:
        break;
    }
    this.hooks.onChange();
  }

  setStatus(status) {
    this.status = status;
    if (!this.active && !this.finishedAt) this.finishedAt = this.hooks.serverNow();
    if (!this.active) this.activity = '';
    this.el.classList.toggle('is-running', this.active);
    this.#renderHead();
    this.#renderFoot();
    this.hooks.onChange();
  }

  setReconnecting(flag) {
    this.reconnecting = flag;
    this.#renderHead();
  }

  tick() {
    if (this.active && this.timer$) this.timer$.textContent = formatDuration((this.hooks.serverNow() - this.startedAt) / 1000);
  }

  /* ------------------------------------------------------------- headers -- */

  #renderHead() {
    this.el.classList.toggle('is-running', this.active);
    this.status$.replaceChildren();
    this.timer$ = null;
    if (!this.active) return;
    const label = this.status === 'stopping'
      ? t('turn.stopping')
      : this.reconnecting ? t('turn.reconnecting') : (this.activity || t('turn.working'));
    this.timer$ = h('span', { class: 'timer' }, formatDuration((this.hooks.serverNow() - this.startedAt) / 1000));
    this.status$.append(
      h('span', { class: 'a-label' }, label),
      h('span', { class: 'dots', 'aria-hidden': 'true' }, h('span'), h('span'), h('span')),
      this.timer$,
    );
  }

  #renderFoot() {
    this.foot.replaceChildren();
    this.foot.hidden = this.active;
    if (this.active) return;

    const map = {
      done: ['ok', 'check', 'turn.done'],
      stopped: ['stop', 'stop', 'turn.stopped'],
      failed: ['fail', 'alert', 'turn.failed'],
    };
    const [cls, iconName, key] = map[this.status] || map.done;
    this.foot.append(h('span', { class: 'state ' + cls }, icon(iconName === 'stop' ? 'x' : iconName), t(key)));

    const seconds = ((this.finishedAt || this.hooks.serverNow()) - this.startedAt) / 1000;
    if (seconds >= 0 && seconds < 86400) this.foot.append(h('span', null, formatDuration(seconds)));
    if (this.usage && (this.usage.input_tokens || this.usage.output_tokens)) {
      this.foot.append(h('span', null, t('turn.tokens', {
        input: formatCount(this.usage.input_tokens || 0),
        output: formatCount(this.usage.output_tokens || 0),
      })));
    }

    const text = this.answer();
    if (text) {
      const button = h('button', { class: 'mini-btn', type: 'button' }, icon('copy'), h('span', null, t('turn.copy')));
      button.addEventListener('click', async () => {
        if (await copyText(text)) {
          button.classList.add('is-done');
          button.replaceChildren(icon('check'), h('span', null, t('turn.copied')));
          setTimeout(() => {
            button.classList.remove('is-done');
            button.replaceChildren(icon('copy'), h('span', null, t('turn.copy')));
          }, 1600);
        }
      });
      this.foot.append(button);
    } else if (this.status === 'done' && this.items.size === 0) {
      this.foot.append(h('span', null, t('turn.no_reply')));
    }
  }

  /** Text of every agent message in this turn. */
  answer() {
    return [...this.messages.values()].filter(Boolean).join('\n\n');
  }

  /* -------------------------------------------------------------- notices */

  #notice(kind, message) {
    const text = String(message || '').trim();
    if (!text || this.notices.has(kind + text)) return;
    this.notices.add(kind + text);
    this.body.append(h('div', { class: 'notice ' + kind, role: kind === 'error' ? 'alert' : 'status' }, icon('alert'), h('span', null, text)));
  }

  #warning(message) {
    this.#clearWarning();
    this.warning = h('div', { class: 'notice warn', role: 'status' }, icon('alert'), h('span', null, String(message || '')));
    this.body.append(this.warning);
  }

  #clearWarning() {
    this.warning?.remove();
    this.warning = null;
  }

  /* ---------------------------------------------------------------- items */

  #item(eventType, item, live) {
    if (!item || !item.id) return;
    let entry = this.items.get(item.id);
    const isNew = !entry;
    if (isNew) {
      entry = { id: item.id, type: item.type, open: item.type === 'todo_list', item, el: null, revealed: false };
      this.items.set(item.id, entry);
    }
    entry.item = item;
    if (eventType === 'item.completed') entry.done = true;

    if (item.type === 'agent_message') {
      this.#message(entry, item, isNew, live && eventType === 'item.completed');
      return;
    }
    if (isNew) {
      entry.el = h('div');
      this.body.append(entry.el);
    }
    this.#renderStep(entry);
    this.#updateActivity();
  }

  #updateActivity() {
    let label = '';
    for (const entry of this.items.values()) {
      const item = entry.item;
      if (item.type === 'command_execution' && item.status === 'in_progress') label = cleanCommand(item.command);
      else if (item.type === 'web_search' && !entry.done) label = t('step.searching');
      else if (item.type === 'file_change' && item.status === 'in_progress') label = t('step.editing');
    }
    if (label !== this.activity) {
      this.activity = label;
      if (this.active) this.#renderHead();
    }
  }

  #message(entry, item, isNew, animate) {
    const text = String(item.text ?? '');
    this.messages.set(item.id, text);
    if (isNew) {
      entry.el = h('div', { class: 'prose' });
      this.body.append(entry.el);
    }
    if (entry.text === text) return;
    entry.text = text;
    clearInterval(entry.timer);
    if (!animate || reducedMotion() || document.hidden || text.length < 40) {
      entry.el.innerHTML = renderMarkdown(text);
      return;
    }
    const total = text.length;
    const duration = Math.min(1500, 300 + total * 3);
    const began = performance.now();
    entry.timer = setInterval(() => {
      const progress = Math.min(1, (performance.now() - began) / duration);
      const eased = 1 - Math.pow(1 - progress, 3);
      const shown = progress >= 1 ? total : Math.max(1, Math.floor(total * eased));
      entry.el.innerHTML = renderMarkdown(text.slice(0, shown));
      this.hooks.onChange();
      if (progress >= 1) clearInterval(entry.timer);
    }, 45);
  }

  #renderStep(entry) {
    const view = this.#describe(entry.item, entry);
    const state = view.state ?? '';
    const open = entry.open && view.body !== null;

    const head = h('button', { class: 'step-head', type: 'button', 'aria-expanded': String(open) },
      h('span', { class: 'step-icon' }, icon(view.icon)),
      h('span', { class: 'step-title' }, view.title),
      h('span', { class: 'step-meta', dir: 'auto' }, view.meta || ''),
      this.#stateBadge(view),
      view.body !== null ? icon('chevron', 'chev') : null);

    const body = view.body !== null ? h('div', { class: 'step-body', hidden: !open }, view.body) : null;
    const root = h('div', { class: `step step-${view.kind} is-${state} ${open ? 'is-open' : ''}`.trim() }, head, body);

    if (view.body !== null) {
      head.addEventListener('click', () => {
        entry.open = !entry.open;
        root.classList.toggle('is-open', entry.open);
        head.setAttribute('aria-expanded', String(entry.open));
        body.hidden = !entry.open;
        this.hooks.onChange();
      });
    }
    entry.el.replaceWith(root);
    entry.el = root;
  }

  #stateBadge(view) {
    if (view.state === 'running') return h('span', { class: 'step-state' }, h('span', { class: 'spinner' }));
    if (view.badge) return h('span', { class: 'step-state' }, view.badge);
    if (view.state === 'ok') return h('span', { class: 'step-state' }, icon('check'));
    if (view.state === 'fail') return h('span', { class: 'step-state' }, icon('alert'));
    return h('span', { class: 'step-state' });
  }

  /** Map a Codex item to what the step row shows. */
  #describe(item, entry) {
    const done = entry.done === true;
    switch (item.type) {
      case 'command_execution': {
        const running = item.status === 'in_progress';
        const declined = item.status === 'declined';
        const failed = !running && (item.status === 'failed' || (item.exit_code !== null && item.exit_code !== undefined && item.exit_code !== 0));
        const output = String(item.aggregated_output ?? '');
        let body = null;
        if (!running) {
          body = output.trim() !== ''
            ? h('div', null,
              item.truncated ? h('div', { class: 'out-note' }, t('step.truncated')) : null,
              h('pre', { class: 'out' }, output.replace(/\s+$/, '')))
            : h('div', { class: 'out-empty' }, t('step.no_output'));
        }
        return {
          kind: 'command', icon: 'terminal',
          title: running ? t('step.running') : declined ? t('step.declined') : failed ? t('step.failed') : t('step.ran'),
          meta: cleanCommand(item.command),
          state: running ? 'running' : failed || declined ? 'fail' : 'ok',
          badge: failed && item.exit_code ? t('step.exit', { code: item.exit_code }) : null,
          body,
        };
      }
      case 'reasoning': {
        const text = String(item.text ?? '');
        const title = text.match(/^\s*\*\*(.+?)\*\*/)?.[1];
        const rest = title ? text.replace(/^\s*\*\*.+?\*\*\s*/, '') : text;
        const bodyEl = h('div', { class: 'reasoning-text', dir: 'auto' });
        bodyEl.innerHTML = renderMarkdown(rest);
        return {
          kind: 'reasoning', icon: 'spark', title: title || t('step.thinking'),
          meta: title ? stripMarkup(firstLine(rest)) : stripMarkup(firstLine(text)),
          state: '', body: rest.trim() ? bodyEl : null,
        };
      }
      case 'file_change': {
        const changes = Array.isArray(item.changes) ? item.changes : [];
        const running = item.status === 'in_progress';
        const first = changes[0] ? basename(changes[0].path) : '';
        return {
          kind: 'files', icon: 'pencil', title: running ? t('step.editing') : t('step.edited'),
          meta: changes.length > 1 ? `${first} +${changes.length - 1}` : first,
          state: running ? 'running' : item.status === 'failed' ? 'fail' : 'ok',
          body: h('ul', { class: 'files' }, changes.map((c) => h('li', null,
            h('span', { class: 'badge ' + (c.kind || 'update') }, t('kind.' + (c.kind || 'update'))),
            h('code', { title: c.path }, c.path)))),
        };
      }
      case 'web_search':
        return {
          kind: 'search', icon: 'globe', title: done ? t('step.searched') : t('step.searching'),
          meta: item.query || '', state: done ? 'ok' : 'running', body: null,
        };
      case 'mcp_tool_call': {
        const running = item.status === 'in_progress';
        const failed = item.status === 'failed' || !!item.error;
        const json = (value) => (typeof value === 'string' ? value : JSON.stringify(value, null, 2));
        return {
          kind: 'tool', icon: 'plug', title: t('step.tool'),
          meta: [item.server, item.tool].filter(Boolean).join(' / '),
          state: running ? 'running' : failed ? 'fail' : 'ok',
          body: h('div', null,
            item.arguments !== undefined ? h('div', { class: 'out-note' }, t('step.arguments')) : null,
            item.arguments !== undefined ? h('pre', { class: 'json' }, json(item.arguments)) : null,
            item.result || item.error ? h('div', { class: 'out-note', style: 'margin-top:8px' }, t('step.result')) : null,
            item.result || item.error ? h('pre', { class: 'json' }, json(item.error ?? item.result)) : null),
        };
      }
      case 'todo_list': {
        const list = Array.isArray(item.items) ? item.items : [];
        const finished = list.filter((x) => x.completed).length;
        return {
          kind: 'todo', icon: 'checklist', title: t('step.plan'), meta: `${finished}/${list.length}`,
          state: '', body: h('ul', { class: 'todo' }, list.map((x) => h('li', { class: x.completed ? 'done' : '' },
            h('span', { class: 'box' }, x.completed ? icon('check') : null), h('span', { dir: 'auto' }, x.text)))),
        };
      }
      case 'error':
        return {
          kind: 'error', icon: 'alert', title: t('turn.failed'), meta: item.message || '', state: 'fail',
          body: item.message ? h('div', { class: 'out-empty' }, item.message) : null,
        };
      default:
        return {
          kind: 'unknown', icon: 'spark', title: t('step.unknown'), meta: String(item.type || ''), state: '',
          body: h('pre', { class: 'json' }, JSON.stringify(item, null, 2)),
        };
    }
  }
}
