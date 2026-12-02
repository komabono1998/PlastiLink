<?php /** @var array<string,string> $contact */ ?>
<section class="container py-4">
  <div class="mx-auto" style="max-width:760px">
    <h1 class="h3 fw-bold">Contact us</h1>
    <p>Pickers, recyclers, partners and sponsors can reach the PlastiLink team here.</p>
    <div class="card"><div class="card-body"><?= component('contact-list', ['contact' => $contact]) ?></div></div>
    <h2 class="h5 mt-4">Collection hubs</h2>
    <p><a href="<?= e(url('/')) ?>#hubs-map">See the hubs on the map</a>, with their opening hours and phone numbers where listed.</p>
    <h2 class="h5 mt-4">Your personal data</h2>
    <p>To see, correct or delete the data we hold about you, <a href="<?= e(url('/data-request')) ?>">send a data request</a>.</p>
  </div>
</section>
