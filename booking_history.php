<?php
declare(strict_types=1);

require_once __DIR__ . '/access_control.php';

$conn = getDbConnection();
if (!$conn) {
    http_response_code(503);
    exit('Database unavailable.');
}
$user = requireRolePage(['player', 'venue_owner'], $conn);
sqlsrv_close($conn);
$isOwner = $user['role'] === 'venue_owner';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Dashboard | PickleballVenue</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="css/booking-history.css" rel="stylesheet">
</head>
<body class="booking-history-page">
<nav class="navbar navbar-expand-lg dashboard-navbar">
  <div class="container">
    <a class="navbar-brand" href="<?= $isOwner ? 'court_owner_main_page.php' : 'user_main_page.php' ?>">
      <span class="dashboard-brand-mark"><i class="bi bi-trophy-fill"></i></span>
      Pick &<span class="dashboard-brand-light">Ball</span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#playerNavigation" aria-controls="playerNavigation" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="playerNavigation">
      <div class="navbar-nav ms-lg-4 me-auto">
        <?php if ($isOwner): ?>
        <a class="nav-link" href="court_owner_main_page.php">Owner Dashboard</a>
        <?php endif; ?>
        <a class="nav-link" href="user_main_page.php">Book Courts</a>
        <a class="nav-link" href="open_play.php">Open Play</a>
        <a class="nav-link active" aria-current="page" href="booking_history.php"><?= $isOwner ? 'My Bookings' : 'My Dashboard' ?></a>
      </div>
      <div class="d-flex align-items-center gap-2 py-3 py-lg-0">
        <a href="php/profile.php" class="btn dashboard-profile"><i class="bi bi-person-circle me-1"></i>Profile</a>
        <a href="logout.php" class="btn dashboard-logout">Log out</a>
      </div>
    </div>
  </div>
</nav>

<main class="container dashboard-content">
  <section class="dashboard-hero">
    <div>
      <span class="dashboard-eyebrow"><span></span>Your player hub</span>
      <h1>Your game,<br><span>all in one place.</span></h1>
      <p>Keep track of upcoming court bookings, open play sessions, and past receipts.</p>
    </div>
    <div class="dashboard-hero-art" aria-hidden="true">
      <span class="dashboard-hero-ball"><i class="bi bi-circle-fill"></i></span>
      <span class="dashboard-hero-caption"><i class="bi bi-calendar-check me-1"></i>Every match, organized</span>
    </div>
    <div class="dashboard-hero-orb" aria-hidden="true"></div>
  </section>

  <section class="dashboard-stats" aria-label="Activity summary">
    <article class="dashboard-stat-card">
      <span class="dashboard-stat-icon"><i class="bi bi-grid-3x3-gap-fill"></i></span>
      <div><span class="dashboard-stat-label">Upcoming bookings</span><strong id="upcoming-courts-count">—</strong></div>
    </article>
    <article class="dashboard-stat-card">
      <span class="dashboard-stat-icon open-play-stat-icon"><i class="bi bi-people-fill"></i></span>
      <div><span class="dashboard-stat-label">Open play sessions</span><strong id="open-play-count">—</strong></div>
    </article>
    <article class="dashboard-stat-card">
      <span class="dashboard-stat-icon history-stat-icon"><i class="bi bi-receipt-cutoff"></i></span>
      <div><span class="dashboard-stat-label">Past activities</span><strong id="past-activity-count">—</strong></div>
    </article>
  </section>

  <ul class="nav nav-tabs dashboard-tabs mb-4" role="tablist" aria-label="Dashboard activity">
    <li class="nav-item" role="presentation"><button class="nav-link active" id="courts-tab" data-bs-toggle="tab" data-bs-target="#tab-courts" type="button" role="tab" aria-controls="tab-courts" aria-selected="true"><i class="bi bi-grid me-2"></i>Reserved Courts</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="openplay-tab" data-bs-toggle="tab" data-bs-target="#tab-openplay" type="button" role="tab" aria-controls="tab-openplay" aria-selected="false"><i class="bi bi-people me-2"></i>Joined Open Plays</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="past-tab" data-bs-toggle="tab" data-bs-target="#tab-past" type="button" role="tab" aria-controls="tab-past" aria-selected="false"><i class="bi bi-clock-history me-2"></i>Past Activity</button></li>
  </ul>

  <div class="tab-content dashboard-tab-content">
    <div class="tab-pane fade show active" id="tab-courts" role="tabpanel" aria-labelledby="courts-tab" tabindex="0"></div>
    <div class="tab-pane fade" id="tab-openplay" role="tabpanel" aria-labelledby="openplay-tab" tabindex="0"></div>
    <div class="tab-pane fade" id="tab-past" role="tabpanel" aria-labelledby="past-tab" tabindex="0"></div>
  </div>
</main>

<div class="modal fade" id="receiptModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <span class="dashboard-eyebrow">Your activity</span>
          <h5 class="modal-title mt-1"><i class="bi bi-receipt me-2"></i>Receipt details</h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="receipt-body"></div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const receiptModal = new bootstrap.Modal(document.getElementById('receiptModal'));
const today = new Date().toISOString().slice(0, 10);

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function showReceipt(item) {
  document.getElementById('receipt-body').innerHTML = `
    <dl class="row mb-0">
      <dt class="col-sm-4">Receipt Code</dt><dd class="col-sm-8 fw-bold">${esc(item.receipt_code || 'N/A')}</dd>
      <dt class="col-sm-4">Type</dt><dd class="col-sm-8">${esc(item.type)}</dd>
      <dt class="col-sm-4">Venue / Court</dt><dd class="col-sm-8">${esc(item.venue)} &mdash; ${esc(item.court)}</dd>
      <dt class="col-sm-4">Date &amp; Time</dt><dd class="col-sm-8">${esc(item.date)} (${esc(item.time)})</dd>
      <dt class="col-sm-4">Status</dt><dd class="col-sm-8">${esc(item.status)}</dd>
      <dt class="col-sm-4">Total Paid</dt><dd class="col-sm-8 fw-bold text-primary">&#8369;${Number(item.total).toFixed(2)}</dd>
    </dl>
  `;
  receiptModal.show();
}

async function loadDashboard() {
  const [bRes, opRes] = await Promise.all([
    fetch('api/bookings.php'),
    fetch('api/open_play.php?include_past=true&mine=true')
  ]);
  const bData = await bRes.json();
  const opData = await opRes.json();
  const bookings = bData.ok ? bData.bookings : [];
  const openPlays = opData.ok ? opData.sessions : [];

  const upcomingCourts = bookings.filter(b => b.date >= today && b.status !== 'Cancelled' && b.status !== 'Completed');
  const upcomingOp = openPlays.filter(s => s.date >= today);
  const pastItems = [
    ...bookings.filter(b => b.date < today || b.status === 'Cancelled' || b.status === 'Completed').map(b => ({
      type: 'Court Rental',
      venue: b.venue_name,
      court: b.court_name,
      date: b.date,
      time: `${b.start_time} - ${b.end_time}`,
      status: b.status,
      total: b.total_price,
      receipt_code: b.receipt_code,
    })),
    ...openPlays.filter(s => s.date < today).map(s => ({
      type: `Open Play (${s.my_slots} slot${s.my_slots > 1 ? 's' : ''})`,
      venue: s.venue_name,
      court: s.court_name,
      date: s.date,
      time: `${s.start_time} - ${s.end_time}`,
      status: 'Completed',
      total: Number(s.price) * Number(s.my_slots),
      receipt_code: s.my_receipt_code,
    })),
  ].sort((a, b) => b.date.localeCompare(a.date));

  document.getElementById('upcoming-courts-count').textContent = upcomingCourts.length;
  document.getElementById('open-play-count').textContent = upcomingOp.length;
  document.getElementById('past-activity-count').textContent = pastItems.length;

  document.getElementById('tab-courts').innerHTML = upcomingCourts.length ? `
    <div class="table-responsive dashboard-table-card">
      <table class="table dashboard-table align-middle mb-0">
        <thead><tr><th>Court</th><th>Venue</th><th>Date &amp; Time</th><th>Total</th><th>Status</th><th></th></tr></thead>
        <tbody>
          ${upcomingCourts.map(b => `
            <tr>
              <td class="fw-semibold">${esc(b.court_name)}</td>
              <td>${esc(b.venue_name)}</td>
              <td>${esc(b.date)} &middot; ${esc(b.start_time)} - ${esc(b.end_time)}</td>
              <td>&#8369;${Number(b.total_price).toFixed(2)}</td>
              <td><span class="badge bg-success">${esc(b.status)}</span></td>
              <td class="text-end">
                <button class="btn btn-outline-secondary btn-sm me-1" onclick='showReceipt(${esc(JSON.stringify({
                  type: "Court Rental", venue: b.venue_name, court: b.court_name, date: b.date,
                  time: `${b.start_time} - ${b.end_time}`, status: b.status, total: b.total_price, receipt_code: b.receipt_code
                }))})'>Receipt</button>
                <button class="btn btn-outline-danger btn-sm" onclick="cancelBooking(${b.booking_id})">Cancel</button>
              </td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    </div>` : `
      <div class="dashboard-empty">
        <span class="dashboard-empty-icon"><i class="bi bi-calendar-plus"></i></span>
        <h3>No upcoming court reservations</h3>
        <p>Your next court booking will show up here.</p>
        <a href="user_main_page.php" class="btn dashboard-empty-button"><i class="bi bi-search me-2"></i>Find a court</a>
      </div>`;

  document.getElementById('tab-openplay').innerHTML = upcomingOp.length ? `
    <div class="table-responsive dashboard-table-card">
      <table class="table dashboard-table align-middle mb-0">
        <thead><tr><th>Session</th><th>Venue</th><th>Date &amp; Time</th><th>Slots Reserved</th><th>Total</th><th></th></tr></thead>
        <tbody>
          ${upcomingOp.map(s => `
            <tr>
              <td class="fw-semibold">${esc(s.title)}</td>
              <td>${esc(s.venue_name)} (${esc(s.court_name)})</td>
              <td>${esc(s.date)} &middot; ${esc(s.start_time)} - ${esc(s.end_time)}</td>
              <td>${s.my_slots}</td>
              <td>&#8369;${(Number(s.price) * Number(s.my_slots)).toFixed(2)}</td>
              <td class="text-end">
                <button class="btn btn-outline-secondary btn-sm me-1" onclick='showReceipt(${esc(JSON.stringify({
                  type: `Open Play (${s.my_slots} slot(s))`, venue: s.venue_name, court: s.court_name, date: s.date,
                  time: `${s.start_time} - ${s.end_time}`, status: "Joined", total: Number(s.price) * Number(s.my_slots), receipt_code: s.my_receipt_code
                }))})'>Receipt</button>
                <button class="btn btn-outline-danger btn-sm" onclick="leaveOpenPlay(${s.open_play_id})">Leave</button>
              </td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    </div>` : `
      <div class="dashboard-empty">
        <span class="dashboard-empty-icon"><i class="bi bi-people"></i></span>
        <h3>No upcoming Open Play sessions</h3>
        <p>Join a community game and your reservation will appear here.</p>
        <a href="open_play.php" class="btn dashboard-empty-button"><i class="bi bi-arrow-up-right me-2"></i>Explore Open Play</a>
      </div>`;

  document.getElementById('tab-past').innerHTML = pastItems.length ? `
    <div class="table-responsive dashboard-table-card">
      <table class="table dashboard-table align-middle mb-0">
        <thead><tr><th>Activity</th><th>Venue / Court</th><th>Date &amp; Time</th><th>Total</th><th>Status</th><th></th></tr></thead>
        <tbody>
          ${pastItems.map(p => `
            <tr>
              <td class="fw-semibold">${esc(p.type)}</td>
              <td>${esc(p.venue)} &mdash; ${esc(p.court)}</td>
              <td>${esc(p.date)} &middot; ${esc(p.time)}</td>
              <td>&#8369;${Number(p.total).toFixed(2)}</td>
              <td><span class="badge bg-secondary">${esc(p.status)}</span></td>
              <td class="text-end">
                <button class="btn btn-outline-primary btn-sm" onclick='showReceipt(${esc(JSON.stringify(p))})'>View Receipt</button>
              </td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    </div>` : `
      <div class="dashboard-empty">
        <span class="dashboard-empty-icon"><i class="bi bi-clock-history"></i></span>
        <h3>No past activity yet</h3>
        <p>Completed bookings and receipts will be saved here.</p>
      </div>`;
}

async function cancelBooking(bookingId) {
  await fetch('api/bookings.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'cancel', booking_id: bookingId }),
  });
  await loadDashboard();
}

async function leaveOpenPlay(openPlayId) {
  await fetch('api/open_play.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'leave', open_play_id: openPlayId }),
  });
  await loadDashboard();
}

loadDashboard();
</script>
</body>
</html>
