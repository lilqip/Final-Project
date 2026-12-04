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
  <title>Manage Sessions &amp; Courts | PickleballVenue</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="css/management-console.css" rel="stylesheet">
</head>
<body class="management-console">
<nav class="navbar navbar-expand-lg management-navbar">
  <div class="container">
    <a class="navbar-brand" href="court_owner_main_page.php">
      <span class="management-brand-mark"><i class="bi bi-trophy-fill"></i></span>
      Pickleball<span class="management-brand-light">Venue</span>
      <span class="management-brand-role">MANAGER</span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#managerNavigation" aria-controls="managerNavigation" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="managerNavigation">
      <div class="navbar-nav ms-lg-4 me-auto">
        <a class="nav-link" href="court_owner_main_page.php">Overview</a>
        <a class="nav-link active" aria-current="page" href="manage_court_session.php">Manage Sessions &amp; Courts</a>
        <a class="nav-link" href="user_main_page.php">Book Courts</a>
        <a class="nav-link" href="open_play.php">Open Play</a>
        <a class="nav-link" href="booking_history.php">My Bookings</a>
      </div>
      <div class="d-flex align-items-center gap-2 py-3 py-lg-0">
        <a href="php/profile.php" class="btn management-profile"><i class="bi bi-person-circle me-1"></i>Profile</a>
        <a href="logout.php" class="btn management-logout">Log out</a>
      </div>
    </div>
  </div>
</nav>

<main class="container management-content">
  <section class="management-hero">
    <div class="management-hero-copy">
      <span class="management-eyebrow"><span></span>Venue operations</span>
      <h1>Run your courts.<br><span>Keep the game moving.</span></h1>
      <p>Create sessions, organize rentals, manage availability, and update your venue in one place.</p>
    </div>
    <div class="management-court-art" aria-hidden="true">
      <span class="management-court-net"></span>
      <span class="management-court-center"></span>
      <i class="bi bi-circle-fill"></i>
      <span class="management-art-caption"><i class="bi bi-sliders me-1"></i>Your operations, simplified</span>
    </div>
    <span class="management-hero-orb" aria-hidden="true"></span>
  </section>
  <div id="mgr-alert" class="alert d-none" role="status" aria-live="polite"></div>

  <ul class="nav nav-tabs management-tabs mb-4" role="tablist" aria-label="Manager operations">
    <li class="nav-item" role="presentation"><button class="nav-link active" id="op-tab" data-bs-toggle="tab" data-bs-target="#tab-op" type="button" role="tab" aria-controls="tab-op" aria-selected="true"><i class="bi bi-people me-2"></i>Open Play</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="rentals-tab" data-bs-toggle="tab" data-bs-target="#tab-rentals" type="button" role="tab" aria-controls="tab-rentals" aria-selected="false"><i class="bi bi-calendar2-check me-2"></i>Rentals</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="blocked-tab" data-bs-toggle="tab" data-bs-target="#tab-blocked" type="button" role="tab" aria-controls="tab-blocked" aria-selected="false"><i class="bi bi-calendar2-x me-2"></i>Block hours</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="courts-tab" data-bs-toggle="tab" data-bs-target="#tab-courts" type="button" role="tab" aria-controls="tab-courts" aria-selected="false"><i class="bi bi-buildings me-2"></i>Venues &amp; courts</button></li>
  </ul>

  <div class="tab-content management-tab-content">
    <!-- 1. Open Play -->
    <div class="tab-pane fade show active" id="tab-op" role="tabpanel" aria-labelledby="op-tab" tabindex="0">
      <div class="row g-4">
        <div class="col-lg-4">
          <form id="op-form" class="manager-form-card">
            <div class="manager-form-heading">
              <span class="manager-form-icon"><i class="bi bi-people-fill"></i></span>
              <div><h2 id="op-form-title">Create Open Play</h2><p>Set up a game at one of your courts.</p></div>
            </div>
            <input type="hidden" id="op-id">
            <div class="manager-field"><label for="op-court" class="form-label">Court</label><select id="op-court" class="form-select" required></select></div>
            <div class="manager-field"><label for="op-title" class="form-label">Title</label><input type="text" id="op-title" class="form-control" required></div>
            <div class="manager-field"><label for="op-desc" class="form-label">Description</label><textarea id="op-desc" class="form-control" rows="2"></textarea></div>
            <div class="manager-field"><label for="op-date" class="form-label">Date</label><input type="date" id="op-date" class="form-control" required></div>
            <div class="row g-2 mb-2">
              <div class="col-6"><label for="op-start" class="form-label">Start</label><input type="time" id="op-start" class="form-control" required></div>
              <div class="col-6"><label for="op-end" class="form-label">End</label><input type="time" id="op-end" class="form-control" required></div>
            </div>
            <div class="row g-2 mb-3">
              <div class="col-6"><label for="op-slots" class="form-label">Max slots</label><input type="number" id="op-slots" class="form-control" min="1" value="8" required></div>
              <div class="col-6"><label for="op-price" class="form-label">Price (&#8369;)</label><input type="number" id="op-price" class="form-control" min="0" step="0.01" value="150" required></div>
            </div>
            <div class="d-flex gap-2">
              <button type="submit" class="btn manager-submit-button flex-grow-1">Save session</button>
              <button type="button" id="op-reset-btn" class="btn manager-cancel-button d-none">Cancel edit</button>
            </div>
          </form>
        </div>
        <div class="col-lg-8">
          <section class="manager-list-card">
            <div class="manager-list-heading"><span class="manager-list-icon"><i class="bi bi-calendar-event"></i></span><div><h2>Scheduled open play</h2><p>Upcoming games at your venues</p></div></div>
            <div class="manager-list-body" id="op-list" aria-live="polite"></div>
          </section>
        </div>
      </div>
    </div>

    <!-- 2. Court Rentals -->
    <div class="tab-pane fade" id="tab-rentals" role="tabpanel" aria-labelledby="rentals-tab" tabindex="0">
      <div class="row g-4">
        <div class="col-lg-4">
          <form id="rental-form" class="manager-form-card">
            <div class="manager-form-heading"><span class="manager-form-icon rental-form-icon"><i class="bi bi-calendar2-plus"></i></span><div><h2>Create court rental</h2><p>Record a reservation for a player.</p></div></div>
            <div class="manager-field"><label for="rental-court" class="form-label">Court</label><select id="rental-court" class="form-select" required></select></div>
            <div class="manager-field"><label for="rental-date" class="form-label">Date</label><input type="date" id="rental-date" class="form-control" required></div>
            <div class="row g-2 mb-2">
              <div class="col-6"><label for="rental-start" class="form-label">Start</label><input type="time" id="rental-start" class="form-control" required></div>
              <div class="col-6"><label for="rental-end" class="form-label">End</label><input type="time" id="rental-end" class="form-control" required></div>
            </div>
            <div class="manager-field manager-last-field"><label for="rental-notes" class="form-label">Notes / guest name</label><input type="text" id="rental-notes" class="form-control" placeholder="Walk-in player"></div>
            <button type="submit" class="btn manager-submit-button">Create rental</button>
          </form>
        </div>
        <div class="col-lg-8">
          <section class="manager-list-card">
            <div class="manager-list-heading"><span class="manager-list-icon rental-list-icon"><i class="bi bi-calendar2-check"></i></span><div><h2>Court rentals</h2><p>Manage bookings and their status</p></div></div>
            <div class="manager-list-body" id="rental-list" aria-live="polite"></div>
          </section>
        </div>
      </div>
    </div>

    <!-- 3. Block Hours -->
    <div class="tab-pane fade" id="tab-blocked" role="tabpanel" aria-labelledby="blocked-tab" tabindex="0">
      <div class="row g-4">
        <div class="col-lg-4">
          <form id="block-form" class="manager-form-card">
            <div class="manager-form-heading"><span class="manager-form-icon block-form-icon"><i class="bi bi-calendar2-x"></i></span><div><h2>Block unavailable hours</h2><p>Mark time reserved for maintenance or events.</p></div></div>
            <div class="manager-field"><label for="block-court" class="form-label">Court</label><select id="block-court" class="form-select" required></select></div>
            <div class="manager-field"><label for="block-date" class="form-label">Date</label><input type="date" id="block-date" class="form-control" required></div>
            <div class="row g-2 mb-2">
              <div class="col-6"><label for="block-start" class="form-label">Start</label><input type="time" id="block-start" class="form-control" required></div>
              <div class="col-6"><label for="block-end" class="form-label">End</label><input type="time" id="block-end" class="form-control" required></div>
            </div>
            <div class="manager-field manager-last-field"><label for="block-reason" class="form-label">Reason</label><input type="text" id="block-reason" class="form-control" required placeholder="e.g. Court resurfacing"></div>
            <button type="submit" class="btn manager-block-button"><i class="bi bi-calendar2-x me-2"></i>Block hours</button>
          </form>
        </div>
        <div class="col-lg-8">
          <section class="manager-list-card">
            <div class="manager-list-heading"><span class="manager-list-icon block-list-icon"><i class="bi bi-calendar2-minus"></i></span><div><h2>Unavailable windows</h2><p>Review and remove blocked court times</p></div></div>
            <div class="manager-list-body" id="block-list" aria-live="polite"></div>
          </section>
        </div>
      </div>
    </div>

    <!-- 4. Venues & Courts -->
    <div class="tab-pane fade" id="tab-courts" role="tabpanel" aria-labelledby="courts-tab" tabindex="0">
      <div class="row g-4">
        <div class="col-lg-5">
          <form id="venue-form" class="manager-form-card mb-3">
            <div class="manager-form-heading"><span class="manager-form-icon venue-form-icon"><i class="bi bi-buildings"></i></span><div><h2>Add a venue</h2><p>Create a location for your courts.</p></div></div>
            <div class="manager-field"><label for="venue-name" class="form-label">Venue name</label><input type="text" id="venue-name" class="form-control" required></div>
            <div class="manager-field manager-last-field"><label for="venue-location" class="form-label">Location</label><input type="text" id="venue-location" class="form-control" required></div>
            <button type="submit" class="btn manager-submit-button"><i class="bi bi-plus-lg me-2"></i>Add venue</button>
          </form>
          <form id="court-form" class="manager-form-card">
            <div class="manager-form-heading"><span class="manager-form-icon court-form-icon"><i class="bi bi-grid-3x3-gap-fill"></i></span><div><h2>Add a court</h2><p>Set up a playable court and hourly rate.</p></div></div>
            <div class="manager-field"><label for="court-venue" class="form-label">Venue</label><select id="court-venue" class="form-select" required></select></div>
            <div class="manager-field"><label for="court-name" class="form-label">Court name</label><input type="text" id="court-name" class="form-control" required></div>
            <div class="row g-2 mb-3">
              <div class="col-6"><label for="court-rate" class="form-label">Hourly rate (&#8369;)</label><input type="number" id="court-rate" class="form-control" min="0" step="0.01" value="350" required></div>
              <div class="col-6"><label for="court-surface" class="form-label">Surface</label><input type="text" id="court-surface" class="form-control" value="Indoor Hardcourt"></div>
            </div>
            <button type="submit" class="btn manager-submit-button"><i class="bi bi-plus-lg me-2"></i>Add court</button>
          </form>
        </div>
        <div class="col-lg-7">
          <section class="manager-list-card">
            <div class="manager-list-heading"><span class="manager-list-icon venue-list-icon"><i class="bi bi-buildings"></i></span><div><h2>Your venues &amp; courts</h2><p>View your listed playing locations</p></div></div>
            <div class="manager-list-body" id="venues-courts-list" aria-live="polite"></div>
          </section>
        </div>
      </div>
    </div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const alertBox = document.getElementById('mgr-alert');
let courtsCache = [];

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function notify(ok, msg) {
  alertBox.className = 'alert ' + (ok ? 'alert-success' : 'alert-danger');
  alertBox.textContent = msg;
  alertBox.classList.remove('d-none');
}

async function refreshAll() {
  const [vRes, opRes, rRes, bRes] = await Promise.all([
    fetch('api/manager_venues.php'),
    fetch('api/manager_open_play.php'),
    fetch('api/manager_rentals.php'),
    fetch('api/manager_blocked_slots.php'),
  ]);
  const [vData, opData, rData, bData] = await Promise.all([vRes.json(), opRes.json(), rRes.json(), bRes.json()]);

  courtsCache = vData.ok ? vData.courts : [];
  const venues = vData.ok ? vData.venues : [];

  const courtOptions = courtsCache.map(c => `<option value="${c.court_id}">${esc(c.venue_name)} &mdash; ${esc(c.court_name)}</option>`).join('');
  ['op-court', 'rental-court', 'block-court'].forEach(id => { document.getElementById(id).innerHTML = courtOptions; });
  document.getElementById('court-venue').innerHTML = venues.map(v => `<option value="${v.venue_id}">${esc(v.name)} (${esc(v.location)})</option>`).join('');

  document.getElementById('venues-courts-list').innerHTML = courtsCache.length
    ? courtsCache.map(c => `<article class="manager-list-entry">
        <span class="manager-entry-icon venue-entry-icon"><i class="bi bi-grid-3x3-gap"></i></span>
        <div class="manager-entry-details">
          <div class="manager-entry-title">${esc(c.court_name)} <span class="manager-entry-tag">${esc(c.surface_type)}</span></div>
          <div class="manager-entry-meta"><i class="bi bi-geo-alt me-1"></i>${esc(c.venue_name)} · ${esc(c.location)}</div>
          <div class="manager-entry-price">₱${Number(c.hourly_rate).toFixed(2)} <small>/ hour</small></div>
        </div>
      </article>`).join('')
    : '<div class="manager-empty"><i class="bi bi-buildings"></i><span>Add a venue and court to get started.</span></div>';

  const sessions = opData.ok ? opData.sessions : [];
  document.getElementById('op-list').innerHTML = sessions.length ? sessions.map(s => `
    <article class="manager-list-entry">
      <span class="manager-entry-icon open-play-entry-icon"><i class="bi bi-people"></i></span>
      <div class="manager-entry-details">
        <div class="manager-entry-title">${esc(s.title)} <span class="manager-entry-tag">${esc(s.slots_taken)}/${esc(s.max_slots)} spots</span></div>
        <div class="manager-entry-meta"><i class="bi bi-geo-alt me-1"></i>${esc(s.venue_name)} · ${esc(s.court_name)}</div>
        <div class="manager-entry-meta"><i class="bi bi-clock me-1"></i>${esc(s.date)} · ${esc(s.start_time)}–${esc(s.end_time)} <span class="manager-entry-price-inline">₱${Number(s.price).toFixed(2)}</span></div>
      </div>
      <div class="manager-entry-actions">
        <button class="btn manager-action-edit" onclick='editOp(${JSON.stringify(s)})'><i class="bi bi-pencil me-1"></i>Edit</button>
        <button class="btn manager-action-delete" onclick="deleteOp(${s.open_play_id})" aria-label="Delete ${esc(s.title)}"><i class="bi bi-trash3"></i></button>
      </div>
    </article>`).join('') : '<div class="manager-empty"><i class="bi bi-calendar-event"></i><span>No open play sessions yet.</span></div>';

  const rentals = rData.ok ? rData.rentals : [];
  document.getElementById('rental-list').innerHTML = rentals.length ? rentals.map(r => `
    <article class="manager-list-entry">
      <span class="manager-entry-icon rental-entry-icon"><i class="bi bi-calendar-check"></i></span>
      <div class="manager-entry-details">
        <div class="manager-entry-title">${esc(r.court_name)} · ${esc(r.player_name || 'Walk-in')} <span class="manager-entry-tag rental-status-tag">${esc(r.status)}</span></div>
        <div class="manager-entry-meta"><i class="bi bi-clock me-1"></i>${esc(r.date)} · ${esc(r.start_time)}–${esc(r.end_time)}</div>
        <div class="manager-entry-meta">₱${Number(r.total_price).toFixed(2)}${r.receipt_code ? ` · Receipt ${esc(r.receipt_code)}` : ''}</div>
      </div>
      <div class="manager-entry-actions">
        ${r.status === 'Confirmed' ? `<button class="btn manager-action-complete" onclick="setRentalStatus(${r.booking_id}, 'Completed')">Complete</button>
        <button class="btn manager-action-delete" onclick="setRentalStatus(${r.booking_id}, 'Cancelled')" aria-label="Cancel rental"><i class="bi bi-x-lg"></i></button>` : ''}
      </div>
    </article>`).join('') : '<div class="manager-empty"><i class="bi bi-calendar2-check"></i><span>No rentals found.</span></div>';

  const blocked = bData.ok ? bData.blocked_slots : [];
  document.getElementById('block-list').innerHTML = blocked.length ? blocked.map(b => `
    <article class="manager-list-entry">
      <span class="manager-entry-icon blocked-entry-icon"><i class="bi bi-calendar2-x"></i></span>
      <div class="manager-entry-details">
        <div class="manager-entry-title">${esc(b.court_name)} · ${esc(b.reason)}</div>
        <div class="manager-entry-meta"><i class="bi bi-geo-alt me-1"></i>${esc(b.venue_name)}</div>
        <div class="manager-entry-meta"><i class="bi bi-clock me-1"></i>${esc(b.date)} · ${esc(b.start_time)}–${esc(b.end_time)}</div>
      </div>
      <button class="btn manager-action-delete" onclick="deleteBlock(${b.block_id})" aria-label="Remove blocked time"><i class="bi bi-trash3"></i></button>
    </article>`).join('') : '<div class="manager-empty"><i class="bi bi-calendar2-check"></i><span>No blocked hours.</span></div>';
}

function editOp(s) {
  document.getElementById('op-form-title').textContent = 'Edit Open Play';
  document.getElementById('op-id').value = s.open_play_id;
  document.getElementById('op-court').value = s.court_id;
  document.getElementById('op-title').value = s.title;
  document.getElementById('op-desc').value = s.description || '';
  document.getElementById('op-date').value = s.date;
  document.getElementById('op-start').value = s.start_time;
  document.getElementById('op-end').value = s.end_time;
  document.getElementById('op-slots').value = s.max_slots;
  document.getElementById('op-price').value = s.price;
  document.getElementById('op-reset-btn').classList.remove('d-none');
}

document.getElementById('op-reset-btn').addEventListener('click', () => {
  document.getElementById('op-form').reset();
  document.getElementById('op-id').value = '';
  document.getElementById('op-form-title').textContent = 'Create Open Play';
  document.getElementById('op-reset-btn').classList.add('d-none');
});

document.getElementById('op-form').addEventListener('submit', async e => {
  e.preventDefault();
  const id = document.getElementById('op-id').value;
  const payload = {
    open_play_id: id ? parseInt(id, 10) : undefined,
    court_id: parseInt(document.getElementById('op-court').value, 10),
    title: document.getElementById('op-title').value.trim(),
    description: document.getElementById('op-desc').value.trim(),
    date: document.getElementById('op-date').value,
    start_time: document.getElementById('op-start').value,
    end_time: document.getElementById('op-end').value,
    max_slots: parseInt(document.getElementById('op-slots').value, 10),
    price: parseFloat(document.getElementById('op-price').value),
  };
  const res = await fetch('api/manager_open_play.php', {
    method: id ? 'PUT' : 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  const data = await res.json();
  notify(data.ok, data.ok ? data.message : data.error);
  if (data.ok) {
    document.getElementById('op-reset-btn').click();
    await refreshAll();
  }
});

async function deleteOp(id) {
  const res = await fetch('api/manager_open_play.php', {
    method: 'DELETE',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ open_play_id: id }),
  });
  const data = await res.json();
  notify(data.ok, data.ok ? data.message : data.error);
  await refreshAll();
}

document.getElementById('rental-form').addEventListener('submit', async e => {
  e.preventDefault();
  const res = await fetch('api/manager_rentals.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      court_id: parseInt(document.getElementById('rental-court').value, 10),
      date: document.getElementById('rental-date').value,
      start_time: document.getElementById('rental-start').value,
      end_time: document.getElementById('rental-end').value,
      notes: document.getElementById('rental-notes').value.trim(),
    }),
  });
  const data = await res.json();
  notify(data.ok, data.ok ? `${data.message} (${data.receipt_code})` : data.error);
  if (data.ok) { e.target.reset(); await refreshAll(); }
});

async function setRentalStatus(bookingId, status) {
  const res = await fetch('api/manager_rentals.php', {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ booking_id: bookingId, status }),
  });
  const data = await res.json();
  notify(data.ok, data.ok ? data.message : data.error);
  await refreshAll();
}

document.getElementById('block-form').addEventListener('submit', async e => {
  e.preventDefault();
  const res = await fetch('api/manager_blocked_slots.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      court_id: parseInt(document.getElementById('block-court').value, 10),
      date: document.getElementById('block-date').value,
      start_time: document.getElementById('block-start').value,
      end_time: document.getElementById('block-end').value,
      reason: document.getElementById('block-reason').value.trim(),
    }),
  });
  const data = await res.json();
  notify(data.ok, data.ok ? data.message : data.error);
  if (data.ok) { e.target.reset(); await refreshAll(); }
});

async function deleteBlock(blockId) {
  const res = await fetch('api/manager_blocked_slots.php', {
    method: 'DELETE',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ block_id: blockId }),
  });
  const data = await res.json();
  notify(data.ok, data.ok ? data.message : data.error);
  await refreshAll();
}

document.getElementById('venue-form').addEventListener('submit', async e => {
  e.preventDefault();
  const res = await fetch('api/manager_venues.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      kind: 'venue',
      name: document.getElementById('venue-name').value.trim(),
      location: document.getElementById('venue-location').value.trim(),
    }),
  });
  const data = await res.json();
  notify(data.ok, data.ok ? data.message : data.error);
  if (data.ok) { e.target.reset(); await refreshAll(); }
});

document.getElementById('court-form').addEventListener('submit', async e => {
  e.preventDefault();
  const res = await fetch('api/manager_venues.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      kind: 'court',
      venue_id: parseInt(document.getElementById('court-venue').value, 10),
      name: document.getElementById('court-name').value.trim(),
      hourly_rate: parseFloat(document.getElementById('court-rate').value),
      surface_type: document.getElementById('court-surface').value.trim(),
    }),
  });
  const data = await res.json();
  notify(data.ok, data.ok ? data.message : data.error);
  if (data.ok) { e.target.reset(); await refreshAll(); }
});

refreshAll();
</script>
</body>
</html>
