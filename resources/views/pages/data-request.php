<?php /** @var array<string,string> $contact */ ?>
<section class="container py-4">
  <div class="mx-auto" style="max-width:560px">
    <div class="card"><div class="card-body p-4">
      <h1 class="h4 mb-1">Your personal data</h1>
      <p class="text-muted">Ask to see, correct or delete what PlastiLink holds about you. We call you to confirm who you are before we share or change anything. You can also ask at a collection hub.</p>
      <form method="post" action="<?= e(url('/data-request')) ?>" data-loading novalidate>
        <?= csrf_field() ?>
        <?= component('field', ['name' => 'request_type', 'label' => 'What do you want?', 'type' => 'select', 'required' => true, 'options' => ['' => 'Choose…'] + \App\Models\DataRequest::TYPES]) ?>
        <?= component('field', ['name' => 'full_name', 'label' => 'Full name', 'required' => true, 'attrs' => ['autocomplete' => 'name']]) ?>
        <?= component('field', ['name' => 'phone', 'label' => 'Phone number', 'type' => 'tel', 'required' => true, 'attrs' => ['inputmode' => 'tel', 'autocomplete' => 'tel'], 'hint' => 'Use the number on your account if you have one.']) ?>
        <?= component('field', ['name' => 'email', 'label' => 'Email (optional)', 'type' => 'email', 'attrs' => ['autocomplete' => 'email']]) ?>
        <?= component('field', ['name' => 'details', 'label' => 'Details (optional)', 'type' => 'textarea', 'hint' => 'For a correction, say what is wrong. Do not write passwords or ID numbers here.']) ?>
        <button class="btn btn-primary btn-lg w-100" type="submit">Send request</button>
      </form>
      <p class="small text-muted mt-3 mb-0"><a href="<?= e(url('/privacy')) ?>">Privacy and data use</a></p>
    </div></div>
  </div>
</section>
