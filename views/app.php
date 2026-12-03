<?php
/** @var string $lang @var string $dir @var array<string,string> $t @var string $title @var string $boot @var callable $e @var callable $asset @var array<string,mixed>|null $credit */
?><!doctype html>
<html lang="<?= $e($lang) ?>" dir="<?= $e($dir) ?>" data-theme="auto">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
  <meta name="color-scheme" content="dark light">
  <meta name="theme-color" content="#121218">
  <meta name="robots" content="noindex">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <title><?= $e($title) ?></title>
  <link rel="manifest" href="/manifest.webmanifest">
  <link rel="icon" href="/assets/icons/icon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="/assets/icons/icon-180.png">
  <script src="<?= $e($asset('/assets/js/theme-init.js')) ?>"></script>
  <link rel="stylesheet" href="<?= $e($asset('/assets/css/app.css')) ?>">
</head>
<body>
<?php require __DIR__ . '/icons.php'; ?>

<div class="app" id="app">
  <aside class="sidebar" id="sidebar" aria-label="<?= $e($t['sidebar.title']) ?>">
    <div class="sidebar-head">
      <div class="brand">
        <span class="logo-mark"><svg class="i" aria-hidden="true"><use href="#i-sparkle"/></svg></span>
        <span class="brand-name"><?= $e($title) ?></span>
        <button class="icon-btn sidebar-close" id="btn-close-side" type="button" aria-label="<?= $e($t['nav.close']) ?>"><svg class="i"><use href="#i-x"/></svg></button>
      </div>
      <?php require __DIR__ . '/credit.php'; ?>
      <button class="btn btn-new" id="btn-new-side" type="button"><svg class="i"><use href="#i-plus"/></svg><span><?= $e($t['nav.new_chat']) ?></span></button>
      <label class="search">
        <svg class="i"><use href="#i-search"/></svg>
        <input id="chat-search" type="search" placeholder="<?= $e($t['sidebar.search']) ?>" aria-label="<?= $e($t['sidebar.search']) ?>" autocomplete="off">
      </label>
    </div>
    <nav class="chat-list" id="chat-list" aria-label="<?= $e($t['sidebar.title']) ?>"></nav>
    <div class="sidebar-foot">
      <button class="btn btn-ghost" id="btn-settings-side" type="button"><svg class="i"><use href="#i-sliders"/></svg><span><?= $e($t['nav.settings']) ?></span></button>
      <span class="version muted">v<?= $e(\CodexWeb\Config::str('version')) ?></span>
    </div>
  </aside>
  <div class="scrim" id="scrim"></div>

  <div class="main">
    <header class="topbar">
      <button class="icon-btn" id="btn-menu" type="button" aria-label="<?= $e($t['nav.menu']) ?>"><svg class="i"><use href="#i-menu"/></svg></button>
      <div class="top-title">
        <span class="dot" id="status-dot" data-state="unknown"></span>
        <h1 id="top-title"><?= $e($title) ?></h1>
      </div>
      <div class="top-actions">
        <button class="icon-btn" id="btn-theme" type="button" aria-label="<?= $e($t['nav.theme']) ?>"><svg class="i icon-sun"><use href="#i-sun"/></svg><svg class="i icon-moon"><use href="#i-moon"/></svg></button>
        <button class="icon-btn" id="btn-new" type="button" aria-label="<?= $e($t['nav.new_chat']) ?>"><svg class="i"><use href="#i-plus"/></svg></button>
      </div>
    </header>

    <div class="thread" id="thread">
      <div class="thread-inner" id="thread-inner">
        <section class="empty" id="empty">
          <span class="empty-mark"><svg class="i" aria-hidden="true"><use href="#i-sparkle"/></svg></span>
          <h2><?= $e($t['empty.title']) ?></h2>
          <p class="muted"><?= $e($t['empty.subtitle']) ?></p>
          <div class="suggestions">
            <?php foreach (['empty.s1', 'empty.s2', 'empty.s3'] as $key): ?>
              <button class="chip" type="button" data-suggest="<?= $e($t[$key]) ?>"><?= $e($t[$key]) ?></button>
            <?php endforeach; ?>
          </div>
          <?php if ($credit): ?><div class="empty-credit"><?php require __DIR__ . '/credit.php'; ?></div><?php endif; ?>
        </section>
        <div id="turns"></div>
      </div>
    </div>
    <button class="jump" id="jump" type="button" hidden aria-label="<?= $e($t['nav.jump']) ?>"><svg class="i"><use href="#i-arrow-down"/></svg></button>

    <footer class="composer-area">
      <form class="composer" id="composer" autocomplete="off">
        <div class="attachments" id="attachments" hidden></div>
        <textarea id="prompt" rows="1" placeholder="<?= $e($t['composer.placeholder']) ?>" aria-label="<?= $e($t['composer.placeholder']) ?>" enterkeyhint="send" autocapitalize="sentences"></textarea>
        <div class="composer-row">
          <button class="icon-btn" id="btn-attach" type="button" aria-label="<?= $e($t['composer.attach']) ?>" title="<?= $e($t['composer.attach']) ?>"><svg class="i"><use href="#i-paperclip"/></svg></button>
          <input id="file-input" type="file" multiple hidden>
          <button class="pill" id="btn-context" type="button" title="<?= $e($t['composer.context']) ?>">
            <svg class="i"><use href="#i-folder"/></svg><span id="ctx-label"></span>
          </button>
          <span class="spacer"></span>
          <button class="send" id="btn-send" type="submit" aria-label="<?= $e($t['composer.send']) ?>" title="<?= $e($t['composer.send']) ?>"><svg class="i"><use href="#i-send"/></svg></button>
          <button class="send stop" id="btn-stop" type="button" hidden aria-label="<?= $e($t['composer.stop']) ?>" title="<?= $e($t['composer.stop']) ?>"><svg class="i"><use href="#i-stop"/></svg></button>
        </div>
      </form>
      <p class="footnote"><?= $e($t['composer.footer']) ?></p>
    </footer>
  </div>
</div>

<div class="dropzone" id="dropzone" hidden><div><svg class="i"><use href="#i-paperclip"/></svg><span><?= $e($t['composer.drop']) ?></span></div></div>

<dialog class="sheet" id="settings" aria-labelledby="settings-title">
  <div class="sheet-body">
    <header class="sheet-head">
      <h2 id="settings-title"><?= $e($t['settings.title']) ?></h2>
      <button class="icon-btn" id="settings-close" type="button" aria-label="<?= $e($t['settings.close']) ?>"><svg class="i"><use href="#i-x"/></svg></button>
    </header>
    <div class="sheet-scroll">
      <p class="muted small"><?= $e($t['settings.scope']) ?></p>

      <label class="field">
        <span><?= $e($t['settings.model']) ?></span>
        <input id="set-model" type="text" dir="ltr" autocapitalize="off" autocorrect="off" spellcheck="false" placeholder="<?= $e($t['effort.default']) ?>">
        <small class="muted"><?= $e($t['settings.model_hint']) ?></small>
      </label>

      <div class="field">
        <span><?= $e($t['settings.effort']) ?></span>
        <div class="segmented" id="set-effort" role="radiogroup">
          <?php foreach (['' => 'effort.default', 'low' => 'effort.low', 'medium' => 'effort.medium', 'high' => 'effort.high'] as $value => $key): ?>
            <button type="button" role="radio" data-value="<?= $e($value) ?>"><?= $e($t[$key]) ?></button>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="field">
        <span><?= $e($t['settings.sandbox']) ?></span>
        <div class="choices" id="set-sandbox" role="radiogroup">
          <?php foreach (['read-only', 'workspace-write', 'danger-full-access'] as $mode): ?>
            <button type="button" class="choice" role="radio" data-value="<?= $e($mode) ?>">
              <span class="choice-title"><?= $e($t['sandbox.' . $mode]) ?></span>
              <span class="choice-desc muted"><?= $e($t['sandbox.' . $mode . '.desc']) ?></span>
            </button>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="field">
        <span><?= $e($t['settings.cwd']) ?></span>
        <div class="input-row">
          <input id="set-cwd" type="text" dir="ltr" autocapitalize="off" autocorrect="off" spellcheck="false">
          <button class="btn" id="btn-browse" type="button"><svg class="i"><use href="#i-folder"/></svg><span><?= $e($t['settings.browse']) ?></span></button>
        </div>
        <small class="form-error" id="set-cwd-error" hidden></small>
      </div>

      <hr>
      <h3 class="group-title"><?= $e($t['settings.interface']) ?></h3>

      <div class="field">
        <span><?= $e($t['settings.language']) ?></span>
        <select id="set-lang"></select>
      </div>
      <div class="field">
        <span><?= $e($t['settings.theme']) ?></span>
        <div class="segmented" id="set-theme" role="radiogroup">
          <?php foreach (['auto' => 'theme.auto', 'dark' => 'theme.dark', 'light' => 'theme.light'] as $value => $key): ?>
            <button type="button" role="radio" data-value="<?= $e($value) ?>"><?= $e($t[$key]) ?></button>
          <?php endforeach; ?>
        </div>
      </div>
      <label class="switch">
        <input type="checkbox" id="set-enter">
        <span class="switch-track"></span>
        <span class="switch-text"><b><?= $e($t['settings.enter']) ?></b><small class="muted"><?= $e($t['settings.enter_hint']) ?></small></span>
      </label>

      <hr>
      <h3 class="group-title"><?= $e($t['settings.diagnostics']) ?></h3>
      <button class="btn" id="btn-doctor" type="button"><span><?= $e($t['settings.check']) ?></span></button>
      <pre class="doctor" id="doctor-out" hidden></pre>

      <?php if ($credit): ?>
        <hr>
        <div class="about"><?php require __DIR__ . '/credit.php'; ?></div>
      <?php endif; ?>
    </div>
  </div>
</dialog>

<dialog class="sheet sheet-narrow" id="folders" aria-labelledby="folders-title">
  <div class="sheet-body">
    <header class="sheet-head">
      <h2 id="folders-title"><?= $e($t['folders.title']) ?></h2>
      <button class="icon-btn" id="folders-close" type="button" aria-label="<?= $e($t['settings.close']) ?>"><svg class="i"><use href="#i-x"/></svg></button>
    </header>
    <div class="folder-bar">
      <button class="icon-btn" id="folder-up" type="button" aria-label="<?= $e($t['folders.up']) ?>" title="<?= $e($t['folders.up']) ?>"><svg class="i"><use href="#i-up"/></svg></button>
      <button class="icon-btn" id="folder-home" type="button" aria-label="<?= $e($t['folders.home']) ?>" title="<?= $e($t['folders.home']) ?>"><svg class="i"><use href="#i-home"/></svg></button>
      <code class="folder-path" id="folder-path" dir="ltr"></code>
    </div>
    <div class="sheet-scroll folder-list" id="folder-list"></div>
    <footer class="sheet-foot">
      <label class="check"><input type="checkbox" id="folder-hidden"><span><?= $e($t['folders.hidden']) ?></span></label>
      <button class="btn btn-primary" id="folder-select" type="button"><?= $e($t['folders.select']) ?></button>
    </footer>
  </div>
</dialog>

<div class="toasts" id="toasts" aria-live="polite"></div>

<script type="application/json" id="cw-boot"><?= $boot ?></script>
<script type="module" src="<?= $e($asset('/assets/js/main.js')) ?>"></script>
</body>
</html>
