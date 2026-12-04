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
  <title>Open Play Sessions | PickleballVenue</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="css/open-play.css" rel="stylesheet">
</head>
<body class="open-play-page">
<nav class="navbar navbar-expand-lg open-play-navbar">
  <div class="container">
    <a class="navbar-brand" href="<?= $isOwner ? 'court_owner_main_page.php' : 'user_main_page.php' ?>">
      <span class="open-play-brand-mark"><i class="bi bi-trophy-fill"></i></span>
      Pick &<span class="open-play-brand-light">Ball</span>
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
        <a class="nav-link active" aria-current="page" href="open_play.php">Open Play</a>
        <a class="nav-link" href="booking_history.php"><?= $isOwner ? 'My Bookings' : 'My Dashboard' ?></a>
      </div>
      <div class="d-flex align-items-center gap-2 py-3 py-lg-0">
        <a href="php/profile.php" class="btn open-play-profile"><i class="bi bi-person-circle me-1"></i>Profile</a>
        <a href="logout.php" class="btn open-play-logout">Log out</a>
      </div>
    </div>
  </div>
</nav>

<main class="container open-play-content">
  <section class="open-play-hero">
    <div class="open-play-hero-copy">
      <span class="open-play-eyebrow"><span></span>Find your next game</span>
      <h1>Good games start<br><span>with good people.</span></h1>
      <p>Meet local players, find a session that fits your schedule, and save your spot on court.</p>
      <a href="#session-list" class="btn open-play-hero-button"><i class="bi bi-arrow-down-circle me-2"></i>Explore sessions</a>
    </div>
    <div class="open-play-court-art" aria-hidden="true">
      <div class="open-play-court-lines">
        <span class="open-play-net"></span>
        <span class="open-play-center-line"></span>
        <i class="bi bi-circle-fill"></i>
      </div>
      <span class="open-play-art-caption"><i class="bi bi-people-fill me-1"></i>Show up. Rally. Repeat.</span>
    </div>
    <div class="open-play-hero-orb" aria-hidden="true"></div>
  </section>

  <div id="op-alert" class="alert d-none" role="status" aria-live="polite"></div>

  <section class="open-play-sessions" id="session-list" aria-labelledby="sessions-title">
    <div class="open-play-section-heading">
      <div>
        <span class="open-play-section-kicker">Your next match</span>
        <h2 id="sessions-title">Upcoming sessions</h2>
        <p>Pick a date or browse by venue to find your people.</p>
      </div>
      <div class="open-play-view-switch" role="group" aria-label="Group sessions">
        <button type="button" class="active" id="group-date-btn" aria-pressed="true"><i class="bi bi-calendar3 me-2"></i>By date</button>
        <button type="button" id="group-venue-btn" aria-pressed="false"><i class="bi bi-geo-alt me-2"></i>By venue</button>
      </div>
    </div>
    <div id="open-play-groups" aria-live="polite"></div>
  </section>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
let sessions = [];
let groupBy = 'date';
const container = document.getElementById('open-play-groups');
const alertBox = document.getElementById('op-alert');

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function showMsg(ok, text) {
  alertBox.className = 'alert ' + (ok ? 'alert-success' : 'alert-danger');
  alertBox.textContent = text;
  alertBox.classList.remove('d-none');
}

async function loadSessions() {
  const res = await fetch('api/open_play.php');
  const data = await res.json();
  sessions = data.ok ? data.sessions : [];
  render();
}

function render() {
  if (!sessions.length) {
    container.innerHTML = `
      <div class="open-play-empty">
        <span class="open-play-empty-icon"><i class="bi bi-calendar2-heart"></i></span>
        <h3>No upcoming sessions yet</h3>
        <p>Check back soon for new games in your area.</p>
      </div>`;
    return;
  }

  const groups = {};
  sessions.forEach(s => {
    const key = groupBy === 'venue' ? `${s.venue_name} (${s.venue_location})` : s.date;
    (groups[key] = groups[key] || []).push(s);
  });

  container.innerHTML = Object.entries(groups).map(([heading, items]) => `
    <section class="open-play-group">
      <div class="open-play-group-heading">
        <h3><span class="group-heading-icon"><i class="bi ${groupBy === 'date' ? 'bi-calendar-event' : 'bi-geo-alt'}"></i></span>${esc(heading)}</h3>
        <span class="open-play-group-count">${items.length} ${items.length === 1 ? 'session' : 'sessions'}</span>
      </div>
      <div class="row g-3">
        ${items.map(s => {
          const remaining = Math.max(0, Number(s.slots_remaining) || 0);
          const maxSlots = Math.max(1, Number(s.max_slots) || 1);
          const filledPercent = Math.min(100, Math.max(0, ((maxSlots - remaining) / maxSlots) * 100));
          const mySlots = Math.max(0, Number(s.my_slots) || 0);
          const roster = Array.isArray(s.roster) ? s.roster : [];
          const full = remaining <= 0;
          const own = Number(s.is_own_venue) === 1;
          const rosterHtml = roster.length
            ? roster.map(p => `<span class="open-play-player-chip"><i class="bi bi-person-fill me-1"></i>${esc(p.full_name)} <b>${esc(p.slots_reserved)}</b></span>`).join('')
            : '<span class="open-play-no-players">Be the first to join this game.</span>';
          return `
            <div class="col-md-6 col-xl-4">
              <article class="open-play-card h-100">
                <div class="open-play-card-banner">
                  <span class="open-play-type"><i class="bi bi-stars me-1"></i>Community game</span>
                  <span class="open-play-capacity ${full ? 'is-full' : ''}">${full ? 'Session full' : `${remaining} ${remaining === 1 ? 'spot' : 'spots'} left`}</span>
                </div>
                <div class="open-play-card-body">
                  <div class="open-play-card-title">
                    <span class="open-play-card-kicker">Open play</span>
                    <h4>${esc(s.title)}</h4>
                  </div>
                  <div class="open-play-meta">
                    <div><i class="bi bi-geo-alt-fill"></i><span>${esc(s.venue_name)}<small>${esc(s.court_name)}</small></span></div>
                    <div><i class="bi bi-clock-fill"></i><span>${esc(s.date)}<small>${esc(s.start_time)} – ${esc(s.end_time)}</small></span></div>
                  </div>
                  ${s.description ? `<p class="open-play-description">${esc(s.description)}</p>` : ''}
                  <div class="open-play-spots">
                    <div class="open-play-spots-label"><span>Players</span><span>${Math.max(0, maxSlots - remaining)} / ${maxSlots}</span></div>
                    <div class="open-play-progress" role="progressbar" aria-label="Session capacity" aria-valuenow="${filledPercent}" aria-valuemin="0" aria-valuemax="100">
                      <span style="width:${filledPercent}%"></span>
                    </div>
                  </div>
                  <div class="open-play-roster">
                    <div class="open-play-roster-title"><i class="bi bi-people me-1"></i>Who's playing</div>
                    <div class="open-play-roster-list">${rosterHtml}</div>
                  </div>
                  <div class="open-play-card-footer mt-auto">
                    ${mySlots > 0 ? `<div class="open-play-reserved"><i class="bi bi-check-circle-fill me-1"></i>You reserved ${mySlots} ${mySlots === 1 ? 'spot' : 'spots'}${s.my_receipt_code ? ` · ${esc(s.my_receipt_code)}` : ''}</div>` : ''}
                    <div class="open-play-actions">
                      <label class="visually-hidden" for="slots-${s.open_play_id}">Number of spots to reserve</label>
                      <input type="number" min="1" max="${Math.max(1, remaining)}" value="1" class="form-control open-play-slot-input" id="slots-${s.open_play_id}" ${full || own ? 'disabled' : ''}>
                      <button class="btn open-play-reserve-button" ${full || own ? 'disabled' : ''} onclick="joinSession(${s.open_play_id})">
                        ${own ? 'Your venue' : full ? 'Session full' : 'Reserve a spot'} <i class="bi bi-arrow-up-right ms-auto"></i>
                      </button>
                      ${mySlots > 0 ? `<button class="btn open-play-leave-button" aria-label="Leave session" onclick="leaveSession(${s.open_play_id})"><i class="bi bi-box-arrow-right"></i></button>` : ''}
                    </div>
                  </div>
                </div>
              </article>
            </div>
          `;
        }).join('')}
      </div>
    </section>
  `).join('');
}

async function joinSession(openPlayId) {
  const slots = parseInt(document.getElementById('slots-' + openPlayId)?.value || '1', 10);
  const res = await fetch('api/open_play.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'join', open_play_id: openPlayId, slots }),
  });
  const data = await res.json();
  showMsg(data.ok, data.ok ? `${data.message} Receipt: ${data.receipt_code}` : data.error);
  await loadSessions();
}

async function leaveSession(openPlayId) {
  const res = await fetch('api/open_play.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'leave', open_play_id: openPlayId }),
  });
  const data = await res.json();
  showMsg(data.ok, data.ok ? data.message : data.error);
  await loadSessions();
}

const groupDateButton = document.getElementById('group-date-btn');
const groupVenueButton = document.getElementById('group-venue-btn');

groupDateButton.addEventListener('click', () => {
  groupBy = 'date';
  groupDateButton.classList.add('active');
  groupVenueButton.classList.remove('active');
  groupDateButton.setAttribute('aria-pressed', 'true');
  groupVenueButton.setAttribute('aria-pressed', 'false');
  render();
});
groupVenueButton.addEventListener('click', () => {
  groupBy = 'venue';
  groupVenueButton.classList.add('active');
  groupDateButton.classList.remove('active');
  groupVenueButton.setAttribute('aria-pressed', 'true');
  groupDateButton.setAttribute('aria-pressed', 'false');
  render();
});

loadSessions();
</script>
</body>
</html>
