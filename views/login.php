<?php
/** @var string $lang @var string $dir @var array<string,string> $t @var string $title @var callable $e @var callable $asset @var array<string,mixed>|null $credit @var ?string $error */
?><!doctype html>
<html lang="<?= $e($lang) ?>" dir="<?= $e($dir) ?>" data-theme="auto">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="dark light">
  <meta name="robots" content="noindex">
  <title><?= $e($title) ?> · <?= $e($t['login.title']) ?></title>
  <link rel="icon" href="/assets/icons/icon.svg" type="image/svg+xml">
  <script src="<?= $e($asset('/assets/js/theme-init.js')) ?>"></script>
  <link rel="stylesheet" href="<?= $e($asset('/assets/css/app.css')) ?>">
</head>
<body class="login-page">
<?php require __DIR__ . '/icons.php'; ?>
<main class="login">
  <div class="login-card">
    <span class="logo-mark"><svg class="i" aria-hidden="true"><use href="#i-sparkle"/></svg></span>
    <h1><?= $e($title) ?></h1>
    <p class="muted"><?= $e($t['login.hint']) ?></p>
    <form method="post" action="/login" autocomplete="off">
      <label class="field">
        <span><?= $e($t['login.token']) ?></span>
        <input type="password" name="token" required autofocus autocapitalize="off" autocorrect="off" spellcheck="false">
      </label>
      <?php if ($error): ?><p class="form-error" role="alert"><?= $e($t['login.invalid']) ?></p><?php endif; ?>
      <button class="btn btn-primary" type="submit"><?= $e($t['login.submit']) ?></button>
    </form>
    <?php require __DIR__ . '/credit.php'; ?>
  </div>
</main>
</body>
</html>
