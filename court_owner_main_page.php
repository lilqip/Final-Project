<?php
declare(strict_types=1);

require_once __DIR__ . '/access_control.php';

$conn = getDbConnection();
if (!$conn) {
    http_response_code(503);
    exit('Database unavailable.');
}
$user = requireRolePage(['venue_owner'], $conn);
sqlsrv_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manager Dashboard | PickleballVenue</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="css/owner-dashboard.css" rel="stylesheet">
</head>
<body class="owner-dashboard">
<nav class="navbar navbar-expand-lg owner-navbar">
  <div class="container">
    <a class="navbar-brand" href="court_owner_main_page.php">
      <span class="owner-brand-mark"><i class="bi bi-trophy-fill"></i></span>
      Pickleball<span class="owner-brand-light">Venue</span>
      <span class="owner-brand-role">MANAGER</span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#ownerNavigation" aria-controls="ownerNavigation" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="ownerNavigation">
      <div class="navbar-nav ms-lg-4 me-auto">
        <a class="nav-link active" aria-current="page" href="court_owner_main_page.php">Overview</a>
        <a class="nav-link" href="manage_court_session.php">Manage Sessions &amp; Courts</a>
        <a class="nav-link" href="user_main_page.php">Book Courts</a>
        <a class="nav-link" href="open_play.php">Open Play</a>
        <a class="nav-link" href="booking_history.php">My Bookings</a>
      </div>
      <div class="d-flex align-items-center gap-2 py-3 py-lg-0">
        <span class="owner-greeting d-none d-xl-inline">Hi, <?= htmlspecialchars((string) ($user['full_name'] ?: $user['username']), ENT_QUOTES, 'UTF-8') ?></span>
        <a href="php/profile.php" class="btn owner-profile"><i class="bi bi-person-circle me-1"></i>Profile</a>
        <a href="logout.php" class="btn owner-logout">Log out</a>
      </div>
    </div>
  </div>
</nav>

<main class="container owner-content">
  <section class="owner-hero">
    <div class="owner-hero-copy">
      <span class="owner-eyebrow"><span></span>Venue control center</span>
      <h1>Your venues,<br><span>at a glance.</span></h1>
      <p>Track court activity, upcoming games, rentals, and blocked hours from one place.</p>
      <a href="manage_court_session.php" class="btn owner-hero-button"><i class="bi bi-sliders me-2"></i>Open management console</a>
    </div>
    <div class="owner-court-art" aria-hidden="true">
      <span class="owner-court-net"></span>
      <span class="owner-court-center"></span>
      <i class="bi bi-circle-fill"></i>
      <span class="owner-art-caption"><i class="bi bi-activity me-1"></i>Everything in play</span>
    </div>
    <div class="owner-hero-orb" aria-hidden="true"></div>
  </section>

  <section class="owner-kpis row g-3 mb-4" id="kpi-row" aria-label="Venue activity summary">
    <div class="col-6 col-lg-3"><article class="owner-kpi"><span class="owner-kpi-icon"><i class="bi bi-grid-3x3-gap-fill"></i></span><div><span class="owner-kpi-label">Courts</span><strong id="kpi-courts">-</strong></div></article></div>
    <div class="col-6 col-lg-3"><article class="owner-kpi"><span class="owner-kpi-icon open-play-kpi-icon"><i class="bi bi-people-fill"></i></span><div><span class="owner-kpi-label">Open play</span><strong id="kpi-op">-</strong></div></article></div>
    <div class="col-6 col-lg-3"><article class="owner-kpi"><span class="owner-kpi-icon rental-kpi-icon"><i class="bi bi-calendar2-check-fill"></i></span><div><span class="owner-kpi-label">Active rentals</span><strong id="kpi-rentals">-</strong></div></article></div>
    <div class="col-6 col-lg-3"><article class="owner-kpi"><span class="owner-kpi-icon blocked-kpi-icon"><i class="bi bi-calendar2-x-fill"></i></span><div><span class="owner-kpi-label">Blocked hours</span><strong id="kpi-blocked">-</strong></div></article></div>
  </section>

  <div class="row g-4 owner-overview-panels">
    <div class="col-lg-6">
      <section class="owner-panel h-100">
        <div class="owner-panel-heading">
          <span class="owner-panel-icon open-play-panel-icon"><i class="bi bi-people-fill"></i></span>
          <div><h2>Upcoming open play</h2><p>Sessions hosted at your venues</p></div>
          <span class="owner-live-dot" aria-label="Live overview"></span>
        </div>
        <div class="owner-panel-list" id="overview-op" aria-live="polite">
          <div class="owner-loading"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Loading sessions…</div>
        </div>
      </section>
    </div>
    <div class="col-lg-6">
      <section class="owner-panel h-100">
        <div class="owner-panel-heading">
          <span class="owner-panel-icon rental-panel-icon"><i class="bi bi-calendar2-check-fill"></i></span>
          <div><h2>Recent court rentals</h2><p>Latest activity across your courts</p></div>
          <span class="owner-live-dot" aria-label="Live overview"></span>
        </div>
        <div class="owner-panel-list" id="overview-rentals" aria-live="polite">
          <div class="owner-loading"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Loading rentals…</div>
        </div>
      </section>
    </div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

async function loadOverview() {
  const [vRes, opRes, rRes, bRes] = await Promise.all([
    fetch('api/manager_venues.php'),
    fetch('api/manager_open_play.php'),
    fetch('api/manager_rentals.php'),
    fetch('api/manager_blocked_slots.php')
  ]);
  const [vData, opData, rData, bData] = await Promise.all([vRes.json(), opRes.json(), rRes.json(), bRes.json()]);

  const courts = vData.ok ? vData.courts : [];
  const sessions = opData.ok ? opData.sessions : [];
  const rentals = rData.ok ? rData.rentals : [];
  const blocked = bData.ok ? bData.blocked_slots : [];

  document.getElementById('kpi-courts').textContent = courts.length;
  document.getElementById('kpi-op').textContent = sessions.length;
  document.getElementById('kpi-rentals').textContent = rentals.filter(r => r.status === 'Confirmed').length;
  document.getElementById('kpi-blocked').textContent = blocked.length;

  document.getElementById('overview-op').innerHTML = sessions.length
    ? sessions.slice(0, 5).map(s => `<article class="owner-activity-item">
        <span class="owner-activity-icon"><i class="bi bi-people"></i></span>
        <div class="owner-activity-details">
          <div class="owner-activity-title">${esc(s.title)} <span class="owner-capacity">${esc(s.slots_taken)}/${esc(s.max_slots)}</span></div>
          <div class="owner-activity-meta"><i class="bi bi-geo-alt me-1"></i>${esc(s.venue_name)} · ${esc(s.court_name)}</div>
          <div class="owner-activity-meta"><i class="bi bi-clock me-1"></i>${esc(s.date)} · ${esc(s.start_time)}–${esc(s.end_time)}</div>
        </div>
      </article>`).join('')
    : '<div class="owner-empty"><i class="bi bi-people"></i><span>No open play sessions yet.</span></div>';

  document.getElementById('overview-rentals').innerHTML = rentals.length
    ? rentals.slice(0, 5).map(r => `<article class="owner-activity-item">
        <span class="owner-activity-icon rental-activity-icon"><i class="bi bi-calendar-check"></i></span>
        <div class="owner-activity-details">
          <div class="owner-activity-title">${esc(r.court_name)} <span class="owner-status">${esc(r.status)}</span></div>
          <div class="owner-activity-meta"><i class="bi bi-person me-1"></i>${esc(r.player_name || 'Walk-in')}</div>
          <div class="owner-activity-meta"><i class="bi bi-clock me-1"></i>${esc(r.date)} · ${esc(r.start_time)}–${esc(r.end_time)} <span class="owner-rental-price">₱${Number(r.total_price).toFixed(2)}</span></div>
        </div>
      </article>`).join('')
    : '<div class="owner-empty"><i class="bi bi-calendar2-check"></i><span>No court rentals yet.</span></div>';
}
loadOverview();
</script>
</body>
</html>
