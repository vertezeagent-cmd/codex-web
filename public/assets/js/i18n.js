let strings = {};

export function setStrings(next) {
  strings = next || {};
}

export function has(key) {
  return Object.prototype.hasOwnProperty.call(strings, key);
}

/** Look up a UI string and fill {placeholders}. */
export function t(key, vars = null) {
  let text = has(key) ? strings[key] : key;
  if (vars) {
    text = text.replace(/\{(\w+)\}/g, (_, name) => (vars[name] ?? ''));
  }
  return text;
}
