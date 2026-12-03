<?php /** @var list<array{0:string,1:string,2:string}> $tiles each [path, icon, label] */ ?>
<nav class="action-tiles mb-3" aria-label="Quick actions">
  <?php foreach ($tiles as [$path, $icon, $label]): ?>
    <a class="action-tile" href="<?= e(url($path)) ?>"><i class="bi bi-<?= e($icon) ?>" aria-hidden="true"></i><span><?= e($label) ?></span></a>
  <?php endforeach; ?>
</nav>
