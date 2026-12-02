<?php
/** @var array<string,string> $contact only filled-in details */
$digits = static fn(string $v): string => preg_replace('/[^0-9+]/', '', $v);
?>
<?php if ($contact): ?>
  <dl class="row mb-0">
    <?php if (isset($contact['name'])): ?><dt class="col-sm-3">Contact person</dt><dd class="col-sm-9"><?= e($contact['name']) ?></dd><?php endif; ?>
    <?php if (isset($contact['phone'])): ?><dt class="col-sm-3">Phone</dt><dd class="col-sm-9"><a href="tel:<?= e($digits($contact['phone'])) ?>"><?= e($contact['phone']) ?></a></dd><?php endif; ?>
    <?php if (isset($contact['whatsapp'])): ?><dt class="col-sm-3">WhatsApp</dt><dd class="col-sm-9"><a href="https://wa.me/<?= e(ltrim($digits($contact['whatsapp']), '+')) ?>" target="_blank" rel="noopener noreferrer"><?= e($contact['whatsapp']) ?></a></dd><?php endif; ?>
    <?php if (isset($contact['email'])): ?><dt class="col-sm-3">Email</dt><dd class="col-sm-9"><a href="mailto:<?= e($contact['email']) ?>"><?= e($contact['email']) ?></a></dd><?php endif; ?>
    <?php if (isset($contact['address'])): ?><dt class="col-sm-3">Where to find us</dt><dd class="col-sm-9"><?= e($contact['address']) ?></dd><?php endif; ?>
    <?php if (isset($contact['hours'])): ?><dt class="col-sm-3">Hours</dt><dd class="col-sm-9"><?= e($contact['hours']) ?></dd><?php endif; ?>
  </dl>
<?php else: ?>
  <p class="mb-0">Contact details will be published here soon. Until then, ask the staff at your collection hub.</p>
<?php endif; ?>
