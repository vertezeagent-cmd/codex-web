<?php
/** @var array<string,mixed>|null $credit */
/** @var callable $e */
/** @var array<string,string> $t */
if (!$credit) {
    return;
}
?>
<a class="credit" href="<?= $e($credit['url']) ?>" target="_blank" rel="noopener noreferrer" title="<?= $e($t['credit.follow'] ?? 'Instagram') ?>">
  <?php if (!empty($credit['logo'])): ?>
    <img class="credit-logo" src="/assets/icons/instagram.svg" alt="" width="18" height="18">
  <?php else: ?>
    <svg class="i" aria-hidden="true"><use href="#i-at"/></svg>
  <?php endif; ?>
  <span class="credit-text">
    <span class="credit-handle"><?= $e($credit['handle']) ?></span>
    <span class="credit-sub"><?= $e($t['credit.follow'] ?? 'Follow on Instagram') ?></span>
  </span>
</a>
