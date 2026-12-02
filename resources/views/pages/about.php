<?php /** @var array<string,string> $contact */ ?>
<section class="container py-4">
  <div class="mx-auto" style="max-width:760px">
    <h1 class="h3 fw-bold">About PlastiLink</h1>
    <p class="lead">PlastiLink connects waste pickers, collection hubs and recycling companies in Gulu City, Northern Uganda, so plastic bottles are sold, not dumped.</p>
    <h2 class="h5 mt-4">How it works</h2>
    <ol>
      <li>Waste pickers collect and sort PET bottles.</li>
      <li>Hub staff weigh them and record the sale with a unique reference.</li>
      <li>A second person checks and approves each collection.</li>
      <li>The picker gets a receipt and is paid to their registered phone, or in cash at the hub.</li>
      <li>Recycling companies buy the plastic from the hubs.</li>
    </ol>
    <h2 class="h5 mt-4">Where we are</h2>
    <p>The programme is getting started. The figures on the home page are goals, not results.</p>
    <h2 class="h5 mt-4">Who is behind it</h2>
    <div class="card"><div class="card-body"><?= component('contact-list', ['contact' => $contact]) ?></div></div>
    <p class="mt-3"><a href="<?= e(url('/contact')) ?>">Contact us</a> · <a href="<?= e(url('/privacy')) ?>">Privacy and data use</a></p>
  </div>
</section>
