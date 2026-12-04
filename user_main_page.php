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
  <title>Courts &amp; Booking | PickleballVenue</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="css/style.css" rel="stylesheet">
</head>
<body class="catalog-page">
<nav class="navbar navbar-expand-lg catalog-navbar">
  <div class="container">
    <a class="navbar-brand" href="<?= $isOwner ? 'court_owner_main_page.php' : 'user_main_page.php' ?>">
      <span class="brand-mark"><i class="bi bi-trophy-fill"></i></span>
      Pick &<span class="brand-light"> Ball</span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#playerNavigation" aria-controls="playerNavigation" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="playerNavigation">
      <div class="navbar-nav ms-lg-4 me-auto">
        <?php if ($isOwner): ?>
        <a class="nav-link" href="court_owner_main_page.php">Owner Dashboard</a>
        <?php endif; ?>
        <a class="nav-link active" aria-current="page" href="user_main_page.php">Book Courts</a>
        <a class="nav-link" href="open_play.php">Open Play</a>
        <a class="nav-link" href="booking_history.php"><?= $isOwner ? 'My Bookings' : 'My Dashboard' ?></a>
      </div>
      <div class="d-flex align-items-center gap-2 py-3 py-lg-0">
        <span class="catalog-greeting d-none d-xl-inline">Hi, <?= htmlspecialchars((string) ($user['full_name'] ?: $user['username']), ENT_QUOTES, 'UTF-8') ?></span>
        <a href="php/profile.php" class="btn btn-profile"><i class="bi bi-person-circle me-1"></i>Profile</a>
        <a href="logout.php" class="btn btn-logout">Log out</a>
      </div>
    </div>
  </div>
</nav>

<main class="container catalog-content">
  <section class="catalog-hero mb-4">
    <div class="catalog-hero-copy">
      <span class="catalog-eyebrow"><span></span>Your next game starts here</span>
      <h1>Find your court.<br><span>Make it a match.</span></h1>
      <p>Explore local venues, compare hourly rates, and reserve a court in just a few clicks.</p>
      <div class="d-flex flex-wrap gap-2">
        <a href="#court-search" class="btn catalog-hero-button"><i class="bi bi-search me-2"></i>Find a court</a>
        <a href="open_play.php" class="btn catalog-hero-link"><i class="bi bi-people me-2"></i>Explore Open Play</a>
      </div>
    </div>
    <div class="catalog-court-art" aria-hidden="true">
      <div class="court-art-lines">
        <span class="court-net"></span>
        <span class="court-center"></span>
        <i class="bi bi-circle-fill"></i>
      </div>
      <span class="court-art-caption"><i class="bi bi-geo-alt-fill me-1"></i>Find a place to play</span>
    </div>
    <div class="catalog-hero-orb" aria-hidden="true"></div>
  </section>

  <section class="catalog-search mb-5" id="court-search" aria-labelledby="court-search-title">
    <div class="catalog-search-heading">
      <div>
        <span class="catalog-section-kicker">Court finder</span>
        <h2 id="court-search-title">Find your perfect spot</h2>
        <p>Filter by venue, neighborhood, or court name.</p>
      </div>
      <span class="search-heading-icon"><i class="bi bi-sliders2"></i></span>
    </div>
    <form id="filter-form" class="row g-3 align-items-end">
      <div class="col-lg-4 col-md-6">
        <label class="form-label" for="filter-q">Search keyword</label>
        <div class="input-icon-wrap">
          <i class="bi bi-search"></i>
          <input type="text" id="filter-q" class="form-control" placeholder="Venue or court">
        </div>
      </div>
      <div class="col-lg-3 col-md-6">
        <label class="form-label" for="filter-location">Location</label>
        <div class="input-icon-wrap">
          <i class="bi bi-geo-alt"></i>
          <input type="text" id="filter-location" class="form-control" placeholder="City or neighborhood">
        </div>
      </div>
      <div class="col-lg-3 col-md-6">
        <label class="form-label" for="filter-court">Court name</label>
        <div class="input-icon-wrap">
          <i class="bi bi-grid"></i>
          <input type="text" id="filter-court" class="form-control" placeholder="e.g. Court A">
        </div>
      </div>
      <div class="col-lg-2 col-md-6 d-grid">
        <button type="submit" class="btn catalog-search-button"><i class="bi bi-search me-2"></i>Search</button>
      </div>
    </form>
  </section>

  <section aria-labelledby="court-results-title">
    <div class="catalog-results-heading">
      <div>
        <span class="catalog-section-kicker">Ready when you are</span>
        <h2 id="court-results-title">Courts near you</h2>
      </div>
      <span class="catalog-results-note"><i class="bi bi-lightning-charge-fill me-1"></i>Book your next game</span>
    </div>
    <div id="courts-grid" class="row g-4"></div>
  </section>
</main>

<!-- Booking Modal -->
<div class="modal fade" id="bookingModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <span class="catalog-section-kicker">Make your reservation</span>
          <h5 class="modal-title mt-1" id="modal-court-title">Book Court</h5>
          <div class="text-muted small" id="modal-court-subtitle"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-3 align-items-end">
          <div class="col-md-5">
            <label class="form-label fw-semibold">Select Date</label>
            <input type="date" id="booking-date" class="form-control">
          </div>
          <div class="col-md-7">
            <label class="form-label fw-semibold">Notes (optional)</label>
            <input type="text" id="booking-notes" class="form-control" placeholder="Equipment request or match note">
          </div>
        </div>

        <label class="form-label fw-semibold">Available 1-Hour Slots</label>
        <div id="slots-container" class="d-flex flex-wrap gap-2 mb-3"></div>

        <div id="booking-summary" class="alert alert-info d-none mb-2"></div>
        <div id="booking-feedback" class="alert d-none mb-0"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" id="confirm-booking-btn" class="btn btn-primary" disabled>Confirm Booking</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const courtsGrid = document.getElementById('courts-grid');
const bookingModal = new bootstrap.Modal(document.getElementById('bookingModal'));
const dateInput = document.getElementById('booking-date');
const slotsContainer = document.getElementById('slots-container');
const summaryBox = document.getElementById('booking-summary');
const feedbackBox = document.getElementById('booking-feedback');
const confirmBtn = document.getElementById('confirm-booking-btn');

let activeCourt = null;
let selectedSlot = null;

function esc(str) {
  return String(str ?? '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
}

async function loadCourts() {
  const params = new URLSearchParams({
    q: document.getElementById('filter-q').value.trim(),
    location: document.getElementById('filter-location').value.trim(),
    court_name: document.getElementById('filter-court').value.trim(),
  });
  const res = await fetch('api/courts.php?' + params.toString());
  const data = await res.json();
  if (!data.ok || !data.courts.length) {
    courtsGrid.innerHTML = `
      <div class="col-12">
        <div class="catalog-empty">
          <span class="catalog-empty-icon"><i class="bi bi-search"></i></span>
          <h3>No courts found</h3>
          <p>Try adjusting your search or location filters.</p>
        </div>
      </div>`;
    return;
  }
  courtsGrid.innerHTML = data.courts.map(c => `
    <div class="col-md-6 col-xl-4">
      <article class="card h-100 catalog-court-card">
        <div class="catalog-card-accent">
          <span class="catalog-surface"><i class="bi bi-circle-fill me-2"></i>${esc(c.surface_type)}</span>
          <span class="catalog-card-icon"><i class="bi bi-trophy"></i></span>
        </div>
        <div class="card-body d-flex flex-column">
          <span class="catalog-card-label">Pickleball court</span>
          <h3 class="catalog-court-name">${esc(c.court_name)}</h3>
          <p class="catalog-location"><i class="bi bi-geo-alt-fill"></i><span>${esc(c.venue_name)}<br><small>${esc(c.venue_location)}</small></span></p>
          <div class="catalog-card-divider"></div>
          <div class="catalog-rate-row">
            <div><span class="catalog-rate-label">Hourly rate</span><p class="catalog-rate mb-0">&#8369;${Number(c.hourly_rate).toFixed(2)}<small> / hr</small></p></div>
            <span class="catalog-rate-icon"><i class="bi bi-clock"></i></span>
          </div>
          ${Number(c.is_own_venue) ? `
          <button class="btn catalog-book-button mt-auto" disabled title="Manage this court from your owner dashboard">
            Your venue <i class="bi bi-lock ms-auto"></i>
          </button>` : `
          <button class="btn catalog-book-button mt-auto" onclick='openBookingModal(${esc(JSON.stringify(c))})'>
            Check availability <i class="bi bi-arrow-up-right ms-auto"></i>
          </button>`}
        </div>
      </article>
    </div>
  `).join('');
}

function openBookingModal(court) {
  activeCourt = court;
  selectedSlot = null;
  document.getElementById('modal-court-title').textContent = court.court_name;
  document.getElementById('modal-court-subtitle').textContent = `${court.venue_name} (${court.venue_location}) • ₱${Number(court.hourly_rate).toFixed(2)}/hr`;
  const today = new Date().toISOString().slice(0, 10);
  dateInput.min = today;
  dateInput.value = dateInput.value || today;
  summaryBox.classList.add('d-none');
  feedbackBox.classList.add('d-none');
  confirmBtn.disabled = true;
  bookingModal.show();
  loadAvailability();
}

async function loadAvailability() {
  if (!activeCourt || !dateInput.value) return;
  selectedSlot = null;
  confirmBtn.disabled = true;
  summaryBox.classList.add('d-none');
  slotsContainer.innerHTML = '<span class="text-muted small">Loading slots...</span>';

  const res = await fetch(`api/availability.php?court_id=${activeCourt.court_id}&date=${encodeURIComponent(dateInput.value)}`);
  const data = await res.json();
  if (!data.ok) {
    slotsContainer.innerHTML = `<div class="text-danger small">${esc(data.error)}</div>`;
    return;
  }

  slotsContainer.innerHTML = data.slots.map(s => {
    if (s.status === 'available') {
      return `<button type="button" class="btn btn-outline-success btn-sm slot-btn" data-start="${s.start_time}" data-end="${s.end_time}">
        ${s.start_time} - ${s.end_time}
      </button>`;
    }
    const label = s.status === 'blocked' ? 'Blocked' : 'Booked';
    return `<button type="button" class="btn btn-outline-secondary btn-sm" disabled title="${esc(s.reason)}">
      ${s.start_time} - ${s.end_time} (${label})
    </button>`;
  }).join('');

  document.querySelectorAll('.slot-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.slot-btn').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      selectedSlot = { start_time: btn.dataset.start, end_time: btn.dataset.end };
      summaryBox.textContent = `Confirming ${activeCourt.court_name} on ${dateInput.value} from ${selectedSlot.start_time} to ${selectedSlot.end_time} — Total: ₱${Number(activeCourt.hourly_rate).toFixed(2)}`;
      summaryBox.classList.remove('d-none');
      confirmBtn.disabled = false;
    });
  });
}

confirmBtn.addEventListener('click', async () => {
  if (!activeCourt || !selectedSlot) return;
  confirmBtn.disabled = true;
  const res = await fetch('api/bookings.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      court_id: activeCourt.court_id,
      date: dateInput.value,
      start_time: selectedSlot.start_time,
      end_time: selectedSlot.end_time,
      notes: document.getElementById('booking-notes').value.trim(),
    }),
  });
  const data = await res.json();
  feedbackBox.className = 'alert ' + (data.ok ? 'alert-success' : 'alert-danger');
  feedbackBox.textContent = data.ok
    ? `${data.message} Receipt: ${data.receipt_code}`
    : (data.error || 'Booking failed.');
  feedbackBox.classList.remove('d-none');
  await loadAvailability();
});

dateInput.addEventListener('change', loadAvailability);
document.getElementById('filter-form').addEventListener('submit', e => { e.preventDefault(); loadCourts(); });
loadCourts();
</script>
</body>
</html>
