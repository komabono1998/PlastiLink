<?php /** @var array $requests */
use App\Models\DataRequest;
?>
<div class="alert alert-light border small">Before acting: call the person on the phone number <strong>already on their account</strong> (not only the one in the request) and confirm who they are. Never delete sales or payment records; close the account and remove optional details instead.</div>
<?php if (!$requests): ?>
  <?= component('empty-state', ['icon' => 'shield-check', 'title' => 'No data requests', 'text' => 'Requests sent from the public "Your data" page appear here.']) ?>
<?php endif; ?>
<?php foreach ($requests as $r): $open = in_array($r['status'], ['new', 'in_progress'], true); ?>
  <div class="card mb-3"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <h2 class="h6 mb-0"><?= e($r['reference']) ?> · <?= e(DataRequest::TYPES[$r['request_type']] ?? $r['request_type']) ?></h2>
      <span class="badge text-bg-<?= $open ? 'warning' : ($r['status'] === 'completed' ? 'success' : 'secondary') ?>"><?= e(DataRequest::STATUSES[$r['status']] ?? $r['status']) ?></span>
    </div>
    <dl class="row small mt-2 mb-2">
      <dt class="col-sm-2">From</dt><dd class="col-sm-10"><?= e($r['full_name']) ?> · <?= e($r['phone_e164']) ?><?= $r['email'] ? ' · ' . e($r['email']) : '' ?></dd>
      <dt class="col-sm-2">Received</dt><dd class="col-sm-10"><?= e($r['created_at']) ?> UTC</dd>
      <?php if ($r['details']): ?><dt class="col-sm-2">Details</dt><dd class="col-sm-10"><?= e($r['details']) ?></dd><?php endif; ?>
      <?php if ($r['handled_by_name']): ?><dt class="col-sm-2">Handled by</dt><dd class="col-sm-10"><?= e($r['handled_by_name']) ?> · <?= e($r['handled_at']) ?> UTC</dd><?php endif; ?>
      <?php if (!$open && $r['admin_note']): ?><dt class="col-sm-2">Note</dt><dd class="col-sm-10"><?= e($r['admin_note']) ?></dd><?php endif; ?>
    </dl>
    <?php if ($open): ?>
      <form method="post" action="<?= e(url('/admin/data-requests/' . $r['id'])) ?>" class="row g-2" data-loading>
        <?= csrf_field() ?>
        <div class="col-md-3"><select class="form-select" name="status" aria-label="New status for <?= e($r['reference']) ?>">
          <?php foreach (['in_progress', 'completed', 'refused'] as $s): ?><option value="<?= e($s) ?>"><?= e(DataRequest::STATUSES[$s]) ?></option><?php endforeach; ?>
        </select></div>
        <div class="col-md-7"><input class="form-control" name="admin_note" maxlength="1000" value="<?= e($r['admin_note'] ?? '') ?>" placeholder="What was done, or why refused" aria-label="Note for <?= e($r['reference']) ?>"></div>
        <div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit">Save</button></div>
      </form>
    <?php endif; ?>
  </div></div>
<?php endforeach; ?>
