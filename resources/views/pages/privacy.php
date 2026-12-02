<?php /** @var array<string,string> $contact */ ?>
<section class="container py-4">
  <div class="mx-auto" style="max-width:760px">
    <h1 class="h3 fw-bold">Privacy and data use</h1>
    <p class="text-muted small">Last updated 3 December 2026.</p>
    <p>This page is the data-use agreement you accept when you register. It explains what PlastiLink keeps about you, why, and what you can ask us to do. Uganda's Data Protection and Privacy Act, 2019 applies.</p>

    <h2 class="h5 mt-4">What we keep</h2>
    <ul>
      <li><strong>Waste pickers:</strong> name, phone number, neighbourhood, preferred hub, your plastic sales, earnings and payouts. A national ID number only if you choose to give it.</li>
      <li><strong>Recyclers:</strong> business name, registration number, contact person, email, phone, address, orders, invoices and payments.</li>
      <li><strong>Everyone with an account:</strong> sign-in history and a record of important actions, including the internet address they came from.</li>
      <li><strong>Data requests:</strong> what you write in the request form.</li>
    </ul>
    <p>You must be 18 or older to register as a waste picker.</p>

    <h2 class="h5 mt-4">Why we keep it</h2>
    <p>To run the programme: to identify you, record and check each sale, pay you, send receipts and notices, prevent fraud, and report totals to partners and funders. Reports do not include phone numbers or national ID numbers.</p>

    <h2 class="h5 mt-4">Who sees it</h2>
    <ul>
      <li>Programme staff, as far as their job needs. Hub staff see only their own hub.</li>
      <li>Recyclers you sell to may see sales totals, not your phone number or national ID.</li>
      <li>Companies that provide a service to us: our web host (servers outside Uganda) and, where switched on, SMS and mobile money providers.</li>
      <li>Authorities, when the law requires it.</li>
    </ul>
    <p>We do not sell your data.</p>

    <h2 class="h5 mt-4">Cookies, maps and location</h2>
    <p>We use only the cookie needed to keep you signed in and to protect forms. We use no advertising or tracking cookies. The street map loads from OpenStreetMap only when you open it. If you press "Show my location", your position stays in your browser; we do not receive or store it.</p>

    <h2 class="h5 mt-4">How long we keep it</h2>
    <p>We keep your account data while you take part. Records of sales and payments are financial records and may have to be kept after you leave. When a record cannot be deleted, we close the account and remove optional details.</p>

    <h2 class="h5 mt-4">Your choices</h2>
    <p>You can ask to see your data, correct it, or have it deleted: <a href="<?= e(url('/data-request')) ?>">send a data request</a>, or ask at a hub. We confirm who you are before sharing or changing anything. If you are not satisfied, you can complain to Uganda's Personal Data Protection Office.</p>

    <h2 class="h5 mt-4">Contact</h2>
    <div class="card"><div class="card-body"><?= component('contact-list', ['contact' => $contact]) ?></div></div>
  </div>
</section>
