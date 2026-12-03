(function () {
  try {
    var root = document.documentElement;
    var read = function (key) {
      var raw = localStorage.getItem(key);
      if (raw === null) return null;
      try { return JSON.parse(raw); } catch (e) { return raw; }
    };
    var theme = read('cw.theme');
    if (theme === 'dark' || theme === 'light') root.setAttribute('data-theme', theme);
    if (read('cw.nav') === 'collapsed') root.setAttribute('data-nav', 'collapsed');
  } catch (e) { /* storage unavailable */ }
})();
