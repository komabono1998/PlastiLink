<?php /** @var array<string,string> $contact current values */
use App\Services\ContactService;

// After a failed save keep what was typed (including cleared fields); otherwise show the saved values.
$failed = (bool) array_filter(array_keys(ContactService::FIELDS), static fn(string $k): bool => field_error($k) !== '');
$v = static fn(string $k) => $failed ? null : $contact[$k];
?>
<div class="alert alert-light border small">Everyone can see these on the <a href="<?= e(url('/contact')) ?>">Contact</a>, <a href="<?= e(url('/about')) ?>">About</a> and privacy pages. Use programme details, not a private number or email. Leave a field empty to hide it.</div>
<div class="card" style="max-width:640px"><div class="card-body">
  <form method="post" action="<?= e(url('/admin/contact')) ?>" data-loading novalidate>
    <?= csrf_field() ?>
    <?= component('field', ['name' => 'name', 'label' => ContactService::FIELDS['name'], 'value' => $v('name')]) ?>
    <?= component('field', ['name' => 'phone', 'label' => ContactService::FIELDS['phone'], 'type' => 'tel', 'value' => $v('phone'), 'hint' => 'For example 0772 123456.']) ?>
    <?= component('field', ['name' => 'whatsapp', 'label' => ContactService::FIELDS['whatsapp'], 'type' => 'tel', 'value' => $v('whatsapp')]) ?>
    <?= component('field', ['name' => 'email', 'label' => ContactService::FIELDS['email'], 'type' => 'email', 'value' => $v('email')]) ?>
    <?= component('field', ['name' => 'address', 'label' => ContactService::FIELDS['address'], 'value' => $v('address'), 'hint' => 'Office or hub, with a landmark.']) ?>
    <?= component('field', ['name' => 'hours', 'label' => ContactService::FIELDS['hours'], 'value' => $v('hours'), 'hint' => 'For example "Mon to Fri, 9am to 5pm".']) ?>
    <button class="btn btn-primary" type="submit">Save changes</button>
  </form>
</div></div>
