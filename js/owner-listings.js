const listingsContainer = document.getElementById('owner-listings-grid');
const listingsMessage = document.getElementById('owner-listings-message');

function createDetail(iconName, text) {
    const item = document.createElement('li');
    const icon = document.createElement('i');
    icon.className = `bi ${iconName}`;
    icon.setAttribute('aria-hidden', 'true');
    item.append(icon, document.createTextNode(text));
    return item;
}

function formatListingDate(value) {
    const date = new Date(`${value}T00:00:00`);
    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(date);
}

function formatListingTime(value) {
    const [hours, minutes] = value.split(':').map(Number);
    if (!Number.isInteger(hours) || !Number.isInteger(minutes)) return value;
    const time = new Date();
    time.setHours(hours, minutes, 0, 0);
    return new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit' }).format(time);
}

function renderOwnerListings(listings) {
    if (listings.length === 0) {
        listingsMessage.className = 'owner-listings-empty';
        listingsMessage.textContent = 'No court schedules or sessions have been posted yet.';
        return;
    }

    listingsMessage.remove();
    listings.forEach((listing) => {
        const column = document.createElement('div');
        column.className = 'col-12 col-md-6 col-xl-4';

        const card = document.createElement('article');
        card.className = 'owner-session-card h-100';

        const top = document.createElement('div');
        top.className = 'owner-session-top';

        const type = document.createElement('span');
        type.className = 'owner-session-type';
        const typeIcon = document.createElement('i');
        typeIcon.className = `bi ${listing.type === 'open_play' ? 'bi-people' : 'bi-dribbble'}`;
        typeIcon.setAttribute('aria-hidden', 'true');
        type.append(typeIcon, document.createTextNode(
            listing.type === 'open_play' ? 'Open play' : 'Court schedule'
        ));

        const price = document.createElement('span');
        price.className = 'owner-session-price';
        price.textContent = `$${Number(listing.price).toFixed(2)}/hr`;
        top.append(type, price);

        const title = document.createElement('h3');
        title.className = 'h5 fw-bold owner-session-title';
        title.textContent = listing.name;

        const location = document.createElement('p');
        location.className = 'owner-session-location';
        const locationIcon = document.createElement('i');
        locationIcon.className = 'bi bi-geo-alt';
        locationIcon.setAttribute('aria-hidden', 'true');
        location.append(locationIcon, document.createTextNode(listing.location));

        const details = document.createElement('ul');
        details.className = 'owner-session-details list-unstyled mb-0';
        details.append(
            createDetail('bi-calendar3', formatListingDate(listing.date)),
            createDetail('bi-clock', `${formatListingTime(listing.start)} - ${formatListingTime(listing.end)}`),
            createDetail('bi-people', `${listing.capacity} player capacity`)
        );

        const body = document.createElement('div');
        body.className = 'owner-session-body';
        body.append(top, title, location, details);
        card.append(body);
        column.append(card);
        listingsContainer.append(column);
    });
}

fetch('php/owner_listings.php', {
    headers: { Accept: 'application/json' },
    cache: 'no-store'
})
    .then(async (response) => {
        const result = await response.json();
        if (!response.ok) {
            throw new Error(result.error || 'Your listings could not be loaded.');
        }
        return result;
    })
    .then((result) => renderOwnerListings(result.listings))
    .catch((error) => {
        listingsMessage.className = 'alert alert-warning owner-listings-error';
        listingsMessage.textContent = error.message;
    });
