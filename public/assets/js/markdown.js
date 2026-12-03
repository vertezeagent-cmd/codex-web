/**
 * Small, dependency-free Markdown renderer. Every piece of user or model text
 * is HTML-escaped first; only links with http(s) or mailto targets are kept.
 */

let labels = { copy: 'Copy' };

export function setMarkdownLabels(next) {
  labels = { ...labels, ...next };
}

const escapeHtml = (text) =>
  text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

export function renderMarkdown(source) {
  return blocks(String(source ?? '').replace(/\r\n?/g, '\n').split('\n'));
}

/* ------------------------------------------------------------------ blocks */

const LIST_RE = /^(\s*)([-*+]|\d{1,9}[.)])\s+(.*)$/;
const FENCE_RE = /^\s{0,3}(`{3,}|~{3,})\s*([^\s`]*)[^`]*$/;
const HEADING_RE = /^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/;
const HR_RE = /^\s{0,3}([-*_])(\s*\1){2,}\s*$/;
const QUOTE_RE = /^\s{0,3}>/;
const TABLE_SEP_RE = /^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/;
const BLANK_RE = /^\s*$/;

const indentOf = (line) => line.match(/^\s*/)[0].length;

function startsBlock(line, next) {
  return (
    FENCE_RE.test(line) || HEADING_RE.test(line) || HR_RE.test(line) || QUOTE_RE.test(line) ||
    LIST_RE.test(line) || (line.includes('|') && next !== undefined && TABLE_SEP_RE.test(next))
  );
}

function blocks(lines) {
  const out = [];
  let i = 0;
  while (i < lines.length) {
    const line = lines[i];
    if (BLANK_RE.test(line)) {
      i++;
      continue;
    }

    let m = line.match(FENCE_RE);
    if (m) {
      const fence = m[1];
      const lang = m[2];
      const closer = new RegExp('^\\s{0,3}' + (fence[0] === '`' ? '`' : '~') + '{' + fence.length + ',}\\s*$');
      const body = [];
      i++;
      while (i < lines.length && !closer.test(lines[i])) body.push(lines[i++]);
      i++;
      out.push(codeBlock(body.join('\n'), lang));
      continue;
    }

    m = line.match(HEADING_RE);
    if (m) {
      const level = m[1].length;
      out.push(`<h${level} dir="auto">${inline(m[2])}</h${level}>`);
      i++;
      continue;
    }

    if (HR_RE.test(line)) {
      out.push('<hr>');
      i++;
      continue;
    }

    if (QUOTE_RE.test(line)) {
      const quoted = [];
      while (i < lines.length && QUOTE_RE.test(lines[i])) quoted.push(lines[i++].replace(/^\s{0,3}>\s?/, ''));
      out.push(`<blockquote dir="auto">${blocks(quoted)}</blockquote>`);
      continue;
    }

    if (line.includes('|') && i + 1 < lines.length && TABLE_SEP_RE.test(lines[i + 1])) {
      const result = table(lines, i);
      out.push(result.html);
      i = result.next;
      continue;
    }

    if (LIST_RE.test(line)) {
      const result = list(lines, i);
      out.push(result.html);
      i = result.next;
      continue;
    }

    const paragraph = [line];
    i++;
    while (i < lines.length && !BLANK_RE.test(lines[i]) && !startsBlock(lines[i], lines[i + 1])) {
      paragraph.push(lines[i++]);
    }
    out.push(`<p dir="auto">${inline(paragraph.join('\n')).replace(/\n/g, '<br>')}</p>`);
  }
  return out.join('');
}

function splitRow(row) {
  const cells = [];
  let current = '';
  const text = row.trim().replace(/^\|/, '').replace(/\|$/, '');
  for (let k = 0; k < text.length; k++) {
    if (text[k] === '\\' && text[k + 1] === '|') {
      current += '|';
      k++;
    } else if (text[k] === '|') {
      cells.push(current.trim());
      current = '';
    } else {
      current += text[k];
    }
  }
  cells.push(current.trim());
  return cells;
}

function table(lines, start) {
  const head = splitRow(lines[start]);
  const align = splitRow(lines[start + 1]).map((cell) => {
    const left = cell.startsWith(':');
    const right = cell.endsWith(':');
    return left && right ? 'center' : right ? 'right' : left ? 'left' : '';
  });
  let i = start + 2;
  const rows = [];
  while (i < lines.length && !BLANK_RE.test(lines[i]) && lines[i].includes('|')) rows.push(splitRow(lines[i++]));
  const cell = (tag, text, index) => {
    const style = align[index] ? ` style="text-align:${align[index]}"` : '';
    return `<${tag}${style}>${inline(text)}</${tag}>`;
  };
  const thead = `<thead><tr>${head.map((c, k) => cell('th', c, k)).join('')}</tr></thead>`;
  const tbody = `<tbody>${rows.map((r) => `<tr>${head.map((_, k) => cell('td', r[k] ?? '', k)).join('')}</tr>`).join('')}</tbody>`;
  return { html: `<div class="table-wrap"><table dir="auto">${thead}${tbody}</table></div>`, next: i };
}

function list(lines, start) {
  const first = lines[start].match(LIST_RE);
  const baseIndent = first[1].length;
  const ordered = /\d/.test(first[2]);
  const startNumber = ordered ? parseInt(first[2], 10) : 1;
  const items = [];
  let current = null;
  let i = start;

  while (i < lines.length) {
    const line = lines[i];
    if (BLANK_RE.test(line)) {
      let j = i + 1;
      while (j < lines.length && BLANK_RE.test(lines[j])) j++;
      const next = lines[j];
      const continues = next !== undefined && (indentOf(next) > baseIndent ||
        (LIST_RE.test(next) && indentOf(next) === baseIndent && /\d/.test(next.match(LIST_RE)[2]) === ordered));
      if (!continues) break;
      current?.push('');
      i = j;
      continue;
    }
    const m = line.match(LIST_RE);
    if (m && m[1].length === baseIndent) {
      if (/\d/.test(m[2]) !== ordered) break;
      current = [m[3]];
      items.push(current);
      i++;
      continue;
    }
    if (m && m[1].length < baseIndent) break;
    const afterBlank = i > start && BLANK_RE.test(lines[i - 1]);
    if (current && (indentOf(line) > baseIndent || (!m && !afterBlank && !startsBlock(line, lines[i + 1])))) {
      current.push(line.slice(Math.min(indentOf(line), baseIndent + 2)));
      i++;
      continue;
    }
    break;
  }

  const html = items.map((itemLines) => {
    let task = '';
    let first0 = itemLines[0];
    const t = first0.match(/^\[([ xX])\]\s+(.*)$/);
    if (t) {
      task = `<input type="checkbox" disabled${t[1] === ' ' ? '' : ' checked'}>`;
      first0 = t[2];
    }
    const body = [first0, ...itemLines.slice(1)];
    let inner = blocks(body);
    if (!itemLines.includes('')) inner = inner.replace(/^<p dir="auto">([\s\S]*?)<\/p>/, '$1');
    return `<li${t ? ' class="task"' : ''}>${task}${inner}</li>`;
  }).join('');

  const tag = ordered ? 'ol' : 'ul';
  const startAttr = ordered && startNumber !== 1 ? ` start="${startNumber}"` : '';
  return { html: `<${tag} dir="auto"${startAttr}>${html}</${tag}>`, next: i };
}

/* ------------------------------------------------------------------ inline */

function safeUrl(url) {
  const decoded = url.replace(/&amp;/g, '&');
  return /^(https?:\/\/|mailto:)/i.test(decoded);
}

function emphasis(s) {
  return s
    .replace(/\*\*([^\s*](?:[^*]*[^\s*])?)\*\*/g, '<strong>$1</strong>')
    .replace(/(^|[^\w])__([^\s_](?:[^_]*[^\s_])?)__(?!\w)/g, '$1<strong>$2</strong>')
    .replace(/(^|[^*\w])\*([^\s*](?:[^*]*[^\s*])?)\*(?!\*)/g, '$1<em>$2</em>')
    .replace(/(^|[^\w])_([^\s_](?:[^_]*[^\s_])?)_(?!\w)/g, '$1<em>$2</em>')
    .replace(/~~([^\s~](?:[^~]*[^\s~])?)~~/g, '<del>$1</del>');
}

export function inline(text) {
  const stash = [];
  const keep = (html) => `\u0000${stash.push(html) - 1}\u0000`;

  let s = text.replace(/(`+)([^`]|[^`][\s\S]*?[^`])\1(?!`)/g, (_, __, code) => keep(`<code>${escapeHtml(code.trim())}</code>`));
  s = escapeHtml(s);

  s = s.replace(/\[([^\]]+)\]\(([^)\s]+)(?:\s+&quot;[^&]*&quot;)?\)/g, (whole, label, url) =>
    safeUrl(url)
      ? keep(`<a href="${url}" target="_blank" rel="noopener noreferrer">${emphasis(label)}</a>`)
      : whole);

  s = s.replace(/(^|[\s(])(https?:\/\/[^\s<>()]+[^\s<>().,;:!?'"])/g, (_, lead, url) =>
    lead + keep(`<a href="${url}" target="_blank" rel="noopener noreferrer">${url}</a>`));

  s = emphasis(s);

  for (let pass = 0; pass < 3 && s.includes('\u0000'); pass++) {
    s = s.replace(/\u0000(\d+)\u0000/g, (_, n) => stash[Number(n)] ?? '');
  }
  return s;
}

/* ---------------------------------------------------------------- code ---- */

const KEYWORDS = new Set((
  'if else elif for while do return function func fn def lambda class struct enum interface trait impl type const let var ' +
  'import from export default as async await try catch except finally throw throws raise new delete typeof instanceof in of ' +
  'is not and or with yield public private protected static final abstract extends implements namespace use package module ' +
  'switch case break continue echo print foreach endif endforeach endwhile global pass del assert match when where select ' +
  'insert update create table values join left right inner outer group order by limit having union null nil none true false ' +
  'self this super void int string bool boolean float double char long mut pub crate loop unsafe goto defer go chan map range'
).split(' '));

const KNOWN = new Set((
  'js javascript jsx ts typescript tsx mjs cjs json jsonc py python php sh bash zsh shell console sql css scss less html xml svg vue ' +
  'java c cpp cc h hpp cs csharp go golang rust rs kotlin kt swift ruby rb yaml yml toml ini powershell ps1 lua dart perl r'
).split(' '));

const HASH_COMMENT = new Set('sh bash zsh shell console python py yaml yml toml ini ruby rb powershell ps1 perl r php'.split(' '));

const STRING_SRC = /"(?:\\.|[^"\\\n])*"|'(?:\\.|[^'\\\n])*'|`(?:\\.|[^`\\])*`/.source;
const NUMBER_SRC = /\b\d[\d_]*(?:\.\d+)?\b/.source;
const IDENT_SRC = /[A-Za-z_$][\w$]*/.source;

function commentSource(lang) {
  if (lang === 'html' || lang === 'xml' || lang === 'svg' || lang === 'vue') return '<!--[\\s\\S]*?-->';
  if (lang === 'css' || lang === 'scss' || lang === 'less') return '/\\*[\\s\\S]*?\\*/';
  if (lang === 'sql') return '--[^\\n]*|/\\*[\\s\\S]*?\\*/';
  if (lang === 'json' || lang === 'jsonc') return '//[^\\n]*|/\\*[\\s\\S]*?\\*/';
  const base = '//[^\\n]*|/\\*[\\s\\S]*?\\*/';
  return HASH_COMMENT.has(lang) ? (lang === 'php' ? base + '|#[^\\n]*' : '#[^\\n]*') : base;
}

export function highlight(code, language = '') {
  const lang = language.toLowerCase();
  if (lang === 'diff' || lang === 'patch') {
    return code.split('\n').map((line) => {
      const safe = escapeHtml(line);
      if (line.startsWith('+') && !line.startsWith('+++')) return `<span class="tk-s">${safe}</span>`;
      if (line.startsWith('-') && !line.startsWith('---')) return `<span class="tk-d">${safe}</span>`;
      if (line.startsWith('@@')) return `<span class="tk-f">${safe}</span>`;
      return safe;
    }).join('\n');
  }
  if (!KNOWN.has(lang) || code.length > 30000) return escapeHtml(code);

  const re = new RegExp(`(${commentSource(lang)})|(${STRING_SRC})|(${NUMBER_SRC})|(${IDENT_SRC})(\\s*\\()?`, 'g');
  let out = '';
  let last = 0;
  let m;
  while ((m = re.exec(code))) {
    out += escapeHtml(code.slice(last, m.index));
    const [, comment, str, num, ident, paren] = m;
    if (comment) out += `<span class="tk-c">${escapeHtml(comment)}</span>`;
    else if (str) out += `<span class="tk-s">${escapeHtml(str)}</span>`;
    else if (num) out += `<span class="tk-n">${escapeHtml(num)}</span>`;
    else if (KEYWORDS.has(ident)) out += `<span class="tk-k">${ident}</span>${escapeHtml(paren ?? '')}`;
    else if (paren) out += `<span class="tk-f">${ident}</span>${escapeHtml(paren)}`;
    else out += ident;
    last = re.lastIndex;
    if (m[0].length === 0) re.lastIndex++;
  }
  return out + escapeHtml(code.slice(last));
}

function codeBlock(code, lang) {
  const label = lang || 'text';
  return (
    '<div class="code-block"><div class="code-head"><span>' + escapeHtml(label) + '</span>' +
    '<button type="button" class="mini-btn" data-copy-code><svg class="i" aria-hidden="true"><use href="#i-copy"/></svg>' +
    '<span>' + escapeHtml(labels.copy) + '</span></button></div>' +
    '<pre><code>' + highlight(code, lang) + '</code></pre></div>'
  );
}
