(() => {
    const loader = document.getElementById('loader');
    const countrySelect = document.getElementById('countrySelect');
    const newsList = document.getElementById('newsList');
    const prevNewsBtn = document.getElementById('prevNewsBtn');
    const nextNewsBtn = document.getElementById('nextNewsBtn');
    const newsModalEl = document.getElementById('newsModal');
    const countryModalEl = document.getElementById('countryModal');
    const countryDetailsContainer = document.getElementById('countryDetails');

    let countriesIndex = [];
    let bordersIndex = new Map();
    let countryLayer = null;
    let currentCountry = null;
    let newsPagination = { next: null, history: [], currentIndex: 0 };
    let userMarker = null;
    let userCoords = null;

    const weatherCodeDescriptions = {
        0: 'Clear sky',
        1: 'Mainly clear',
        2: 'Partly cloudy',
        3: 'Overcast',
        45: 'Fog',
        48: 'Depositing rime fog',
        51: 'Light drizzle',
        53: 'Moderate drizzle',
        55: 'Dense drizzle',
        56: 'Light freezing drizzle',
        57: 'Dense freezing drizzle',
        61: 'Light rain',
        63: 'Moderate rain',
        65: 'Heavy rain',
        66: 'Light freezing rain',
        67: 'Heavy freezing rain',
        71: 'Light snowfall',
        73: 'Moderate snowfall',
        75: 'Heavy snowfall',
        77: 'Snow grains',
        80: 'Slight rain showers',
        81: 'Moderate rain showers',
        82: 'Violent rain showers',
        85: 'Slight snow showers',
        86: 'Heavy snow showers',
        95: 'Thunderstorm',
        96: 'Thunderstorm with light hail',
        99: 'Thunderstorm with heavy hail',
    };

    const describeWeatherCode = (code) => weatherCodeDescriptions?.[Number(code)] ?? 'Weather conditions';

    const formatValue = (value, unit = '') => {
        if (value === null || value === undefined || value === '') {
            return '–';
        }

        const numeric = typeof value === 'number' ? Number(value.toFixed(1)).toString() : value;
        return unit ? `${numeric} ${unit}` : numeric;
    };

    const map = L.map('map', {
        worldCopyJump: true,
        zoomControl: false,
        minZoom: 2,
    });

    const baseLayers = {
        Streets: L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
        }),
        Satellite: L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles &copy; Esri',
            maxZoom: 19,
        }),
    };

    baseLayers.Streets.addTo(map);

    const overlayGroups = {
        airports: L.markerClusterGroup(),
        cities: L.markerClusterGroup(),
        universities: L.markerClusterGroup(),
        stadiums: L.markerClusterGroup(),
    };

    const markerStyles = {
        airports: { icon: 'fa-plane-departure', markerColor: 'cyan', shape: 'square' },
        cities: { icon: 'fa-city', markerColor: 'blue', shape: 'circle' },
        universities: { icon: 'fa-graduation-cap', markerColor: 'purple', shape: 'penta' },
        stadiums: { icon: 'fa-futbol', markerColor: 'green', shape: 'circle' },
    };

    const layerControl = L.control.layers(baseLayers, {}, { collapsed: false }).addTo(map);
    L.control.zoom({ position: 'bottomright' }).addTo(map);

    const infoButton = L.easyButton({
        position: 'bottomright',
        states: [{
            stateName: 'show-info',
            icon: 'fa-circle-info',
            title: 'Show country details',
            onClick: () => bootstrap.Modal.getOrCreateInstance(countryModalEl).show(),
        }],
    }).addTo(map);

    const locateButton = L.easyButton({
        position: 'bottomright',
        states: [{
            stateName: 'locate-user',
            icon: 'fa-location-crosshairs',
            title: 'Locate me',
            onClick: async () => {
                await pinpointUser({ fetchCountryData: true, alertOnFail: true });
            },
        }],
    }).addTo(map);

    const weatherButton = L.easyButton({
        position: 'bottomright',
        states: [{
            stateName: 'show-weather',
            icon: 'fa-cloud-sun',
            title: 'Show weather',
            onClick: () => {
                if (!currentCountry || !currentCountry.weather || !(currentCountry.weather.daily?.length)) {
                    alert('Weather forecast is unavailable. Please select a country first.');
                    return;
                }

                const modal = bootstrap.Modal.getOrCreateInstance(countryModalEl);
                modal.show();

                setTimeout(() => {
                    const weatherCard = document.getElementById('weatherCard');
                    if (weatherCard) {
                        weatherCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        weatherCard.classList.add('highlight-card');
                        setTimeout(() => weatherCard.classList.remove('highlight-card'), 1200);
                    }
                }, 250);
            },
        }],
    }).addTo(map);

    L.easyButton({
        position: 'bottomright',
        states: [{
            stateName: 'show-news',
            icon: 'fa-newspaper',
            title: 'Show latest headlines',
            onClick: () => {
                if (!currentCountry && !countriesIndex.length) {
                    return;
                }

                bootstrap.Modal.getOrCreateInstance(newsModalEl).show();
            },
        }],
    }).addTo(map);

    const overlaySection = L.DomUtil.create('div', 'layers-checkbox-group');
    const overlayTitle = document.createElement('span');
    overlayTitle.className = 'd-block text-uppercase fw-semibold mb-2 small';
    overlayTitle.innerText = 'Points of Interest';
    overlaySection.appendChild(overlayTitle);

    const layerCheckboxes = {};

    Object.entries(overlayGroups).forEach(([key, group], index) => {
        const label = document.createElement('label');
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.checked = index < 2; // enable first two by default
        checkbox.dataset.layer = key;
        checkbox.className = 'form-check-input me-2';

        label.appendChild(checkbox);
        label.append(key.charAt(0).toUpperCase() + key.slice(1));
        overlaySection.appendChild(label);

        layerCheckboxes[key] = checkbox;

        checkbox.addEventListener('change', () => {
            if (checkbox.checked) {
                map.addLayer(group);
            } else {
                map.removeLayer(group);
            }
        });

        if (checkbox.checked) {
            map.addLayer(group);
        }
    });

    L.DomEvent.disableClickPropagation(overlaySection);
    layerControl._container.appendChild(overlaySection);

    const newsModal = bootstrap.Modal.getOrCreateInstance(newsModalEl);
    newsModalEl.addEventListener('hidden.bs.modal', () => {
        newsPagination = { next: null, history: [], currentIndex: 0 };
    });

    function showLoader(show) {
        if (show) {
            loader.classList.remove('hidden');
        } else {
            loader.classList.add('hidden');
            setTimeout(() => loader.remove(), 500);
        }
    }

    function createMarkerIcon(type) {
        const style = markerStyles[type] ?? markerStyles.cities;

        if (L.ExtraMarkers && typeof L.ExtraMarkers.icon === 'function') {
            return L.ExtraMarkers.icon({
                icon: style.icon,
                markerColor: style.markerColor,
                shape: style.shape,
                prefix: 'fa',
                svg: true,
            });
        }

        return L.divIcon({
            className: `poi-marker poi-marker-${type}`,
            html: `<span class="poi-marker-inner"><i class="fa ${style.icon}"></i></span>`
        });
    }

    function formatNumber(value) {
        if (typeof value !== 'number') {
            return 'N/A';
        }
        return value.toLocaleString();
    }

    function buildDefinitionList(items) {
        return `
            <dl class="row mb-0">
                ${items.map(([title, value]) => `
                    <dt class="col-sm-4">${title}</dt>
                    <dd class="col-sm-8">${value ?? 'N/A'}</dd>
                `).join('')}
            </dl>
        `;
    }

    async function loadCountries() {
        const { data } = await axios.get('api/countries.php');
        countriesIndex = data.countries ?? [];

        countrySelect.innerHTML = [
            '<option value="" disabled selected>Choose a country</option>',
            ...countriesIndex.map(
                (country) => `<option value="${country.cca2}">${country.name}</option>`
            ),
        ].join('');
    }

    async function loadBorders() {
        const { data } = await axios.get('assets/data/countryBorders.geo.json');

        if (Array.isArray(data.features)) {
            data.features.forEach((feature) => {
                const iso3 = feature.id ?? feature.properties?.iso_a3;
                if (iso3) {
                    bordersIndex.set(iso3.toUpperCase(), feature);
                }
            });
        }
    }

    function highlightCountry(cca3, { fit = true } = {}) {
        if (!cca3) {
            return;
        }

        const feature = bordersIndex.get(cca3.toUpperCase());

        if (!feature) {
            console.warn('No border geometry for', cca3);
            return;
        }

        if (countryLayer) {
            countryLayer.remove();
        }

        countryLayer = L.geoJSON(feature, {
            style: {
                color: '#22d3ee',
                weight: 3,
                opacity: 0.8,
                fillColor: '#0ea5e9',
                fillOpacity: 0.15,
            },
        }).addTo(map);

        if (fit) {
            const bounds = countryLayer.getBounds();
            if (bounds.isValid()) {
                map.fitBounds(bounds, { padding: [40, 40] });
            }
        }
    }

    function updateMarkers(points = {}) {
        Object.entries(overlayGroups).forEach(([key, group]) => {
            group.clearLayers();
            const items = points[key] ?? [];

            items.filter((poi) => poi.lat && poi.lng).forEach((poi) => {
                const marker = L.marker([Number(poi.lat), Number(poi.lng)], {
                    icon: createMarkerIcon(key),
                });

                const popup = `
                    <div>
                        <h6 class="mb-1">${poi.name ?? 'Unknown'}</h6>
                        ${poi.summary ? `<p class="mb-1 small">${poi.summary}</p>` : ''}
                        ${poi.wikipedia ? `<a href="${poi.wikipedia}" target="_blank" rel="noopener">Read more</a>` : ''}
                    </div>
                `;

                marker.bindPopup(popup);
                group.addLayer(marker);
            });

            if ((layerCheckboxes[key]?.checked ?? false) && map.hasLayer(group) === false) {
                map.addLayer(group);
            }
        });
    }

    function updateCountryDetails(data) {
        const languageList = Object.values(data.languages ?? {}).join(', ') || 'N/A';
        const currencyEntries = Object.entries(data.currencies ?? {}).map(
            ([code, info]) => `${code} (${info.name}${info.symbol ? ` ${info.symbol}` : ''})`
        ).join(', ') || 'N/A';

        const exchangeBase = data.exchangeRates?.base ?? '';
        const exchangeRates = data.exchangeRates?.against ?? {};

        const weatherSection = (() => {
            const weather = data.weather;
            if (!weather || !(weather.daily?.length)) {
                return '<p class="mb-0 text-muted">Weather data is not available for this location.</p>';
            }

            const units = weather.units ?? {};
            const hourly = weather.hourly ?? [];

            const dailyMarkup = weather.daily.map((day, index) => {
                const dayDate = new Date(`${day.date}T00:00:00`);
                const dayLabel = dayDate.toLocaleDateString(undefined, { weekday: 'long', month: 'short', day: 'numeric' });
                const description = describeWeatherCode(day.weathercode);

                const dayHours = hourly.filter((hour) => hour.time.startsWith(day.date));
                const rows = dayHours.map((hour) => {
                    const timeLabel = new Date(hour.time).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
                    return `
                        <tr>
                            <td>${timeLabel}</td>
                            <td>${formatValue(hour.temperature, units.temperature)}</td>
                            <td>${formatValue(hour.humidity, units.humidity)}</td>
                            <td>${formatValue(hour.precipitationProbability, units.precipitationProbability)}</td>
                            <td>${formatValue(hour.windSpeed, units.windSpeed)}</td>
                        </tr>
                    `;
                }).join('');

                return `
                    <details class="weather-day"${index === 0 ? ' open' : ''}>
                        <summary>
                            <div>
                                <span class="fw-semibold">${dayLabel}</span>
                                <span class="text-muted small">${description}</span>
                            </div>
                            <div class="weather-day-temps">
                                <span>${formatValue(day.tempMax, units.temperature)}</span>
                                <span class="text-muted">/ ${formatValue(day.tempMin, units.temperature)}</span>
                            </div>
                        </summary>
                        <div class="weather-hourly-table table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col">Time</th>
                                        <th scope="col">Temp (${units.temperature ?? '°C'})</th>
                                        <th scope="col">Humidity (${units.humidity ?? '%'})</th>
                                        <th scope="col">Precip. (${units.precipitationProbability ?? '%'})</th>
                                        <th scope="col">Wind (${units.windSpeed ?? 'km/h'})</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${rows}
                                </tbody>
                            </table>
                        </div>
                    </details>
                `;
            }).join('');

            return `<div class="weather-daily-grid">${dailyMarkup}</div>`;
        })();

        countryDetailsContainer.innerHTML = `
            <div class="col-12">
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                    <div>
                        <h2 class="fw-semibold mb-1 text-primary">${data.name ?? 'Unknown Country'}</h2>
                        <p class="mb-0 text-muted">${data.officialName ?? ''}</p>
                    </div>
                    <div class="d-flex gap-3 align-items-center">
                        ${data.flag ? `<img src="${data.flag}" alt="Flag of ${data.name}" class="rounded shadow-sm">` : ''}
                        ${data.coatOfArms ? `<img src="${data.coatOfArms}" alt="Coat of arms of ${data.name}" class="rounded shadow-sm">` : ''}
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="stat-card shadow-sm h-100">
                    <h5 class="mb-3">At a glance</h5>
                    ${buildDefinitionList([
                        ['Capital', data.capital ?? 'N/A'],
                        ['Population', formatNumber(data.population)],
                        ['Region', data.region ?? 'N/A'],
                        ['Subregion', data.subregion ?? 'N/A'],
                        ['Languages', languageList],
                        ['Dialing code', data.idd ? `${data.idd.root ?? ''}${(data.idd.suffixes ?? []).join(', ')}` : 'N/A'],
                    ])}
                </div>
            </div>
            <div class="col-md-6">
                <div class="stat-card shadow-sm h-100">
                    <h5 class="mb-3">Economy &amp; currency</h5>
                    ${buildDefinitionList([
                        ['Currencies', currencyEntries],
                        ['Exchange rate to USD', exchangeRates.USD ? `${exchangeRates.USD.toFixed(3)} ${exchangeBase}` : 'N/A'],
                        ['Exchange rate to EUR', exchangeRates.EUR ? `${exchangeRates.EUR.toFixed(3)} ${exchangeBase}` : 'N/A'],
                        ['Exchange rate to GBP', exchangeRates.GBP ? `${exchangeRates.GBP.toFixed(3)} ${exchangeBase}` : 'N/A'],
                        ['Last updated', data.exchangeRates?.lastUpdated ?? 'N/A'],
                    ])}
                </div>
            </div>
            <div class="col-12">
                <div class="stat-card shadow-sm h-100 weather-card" id="weatherCard">
                    <h5 class="mb-3">4-day forecast${data.weather?.timezone ? ` · ${data.weather.timezone}` : ''}</h5>
                    ${weatherSection}
                </div>
            </div>
            <div class="col-12">
                <div class="stat-card shadow-sm h-100">
                    <h5 class="mb-3">Wikipedia highlights</h5>
                    ${
                        Array.isArray(data.wikipedia) && data.wikipedia.length
                            ? `<ul class="list-unstyled mb-0">${data.wikipedia.map((item) => `
                                    <li class="mb-2">
                                        <a href="https://${item.wikipediaUrl ?? item.wikipediaURL ?? ''}" target="_blank" rel="noopener">
                                            ${item.title ?? item.name}
                                        </a>
                                        ${item.summary ? `<div class="small text-muted">${item.summary}</div>` : ''}
                                    </li>
                                `).join('')}</ul>`
                            : '<p class="mb-0 text-muted">Add your Geonames username to retrieve featured articles.</p>'
                    }
                </div>
            </div>
        `;
    }

    async function fetchCountry(code, options = {}) {
        if (!code) {
            return;
        }

        showLoader(true);

        try {
            const { data } = await axios.get('api/country.php', {
                params: { code },
            });

            currentCountry = data;
            highlightCountry(data.cca3, { fit: !options.preserveView });
            updateMarkers(data.pointsOfInterest);
            updateCountryDetails(data);
            await fetchNews(code);
        } catch (error) {
            console.error(error);
            alert('Unable to load country data. Please check your API configuration.');
        } finally {
            showLoader(false);
        }
    }

    async function fetchNews(code, page = null) {
        try {
            const { data } = await axios.get('api/news.php', {
                params: {
                    country: code.toLowerCase(),
                    page,
                    countryName: currentCountry?.name ?? null,
                },
            });

            renderNews(data.results ?? []);
            newsPagination.next = data.nextPage ?? null;
            if (page === null) {
                newsPagination.history = [null];
                newsPagination.currentIndex = 0;
            } else {
                const existingIndex = newsPagination.history.indexOf(page);
                if (existingIndex === -1) {
                    newsPagination.history.push(page);
                    newsPagination.currentIndex = newsPagination.history.length - 1;
                } else {
                    newsPagination.currentIndex = existingIndex;
                }
            }

            prevNewsBtn.disabled = newsPagination.currentIndex <= 0;
            nextNewsBtn.disabled = !newsPagination.next;
        } catch (error) {
            console.warn('News unavailable:', error);
            newsList.innerHTML = '<p class="text-muted mb-0">Configure your News API key to see top headlines.</p>';
            nextNewsBtn.disabled = true;
            prevNewsBtn.disabled = true;
        }
    }

    function renderNews(articles) {
        if (!Array.isArray(articles) || !articles.length) {
            newsList.innerHTML = '<p class="text-muted mb-0">No headlines available right now. Try again later.</p>';
            return;
        }

        newsList.innerHTML = articles.map((article) => `
            <article class="list-group-item list-group-item-action news-item">
                <div class="d-flex justify-content-between align-items-center">
                    <h6 class="mb-1">${article.title ?? 'Untitled headline'}</h6>
                    <small class="text-muted">${article.pubDate ? new Date(article.pubDate).toLocaleString() : ''}</small>
                </div>
                ${article.source_id ? `<div class="text-muted small mb-1">${article.source_id}</div>` : ''}
                ${article.description ? `<p class="mb-2 small">${article.description}</p>` : ''}
                ${article.link ? `<a href="${article.link}" target="_blank" rel="noopener">Read more</a>` : ''}
            </article>
        `).join('');
    }

    async function geolocateUser() {
        if (!('geolocation' in navigator)) {
            return null;
        }

        return new Promise((resolve) => {
            navigator.geolocation.getCurrentPosition(
                async (position) => {
                    const coords = {
                        lat: position.coords.latitude,
                        lng: position.coords.longitude,
                    };

                    let countryCode = null;
                    try {
                        const { data } = await axios.get('api/location.php', {
                            params: coords,
                        });

                        countryCode = data.country?.code ?? null;
                    } catch (error) {
                        console.warn('Failed to reverse geocode location', error);
                    }

                    resolve({ code: countryCode, coords });
                },
                (error) => {
                    console.warn('Geolocation denied', error);
                    resolve(null);
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        });
    }

    async function pinpointUser({ fetchCountryData = false, alertOnFail = false } = {}) {
        const locationInfo = await geolocateUser();

        if (!locationInfo) {
            if (alertOnFail) {
                alert('Unable to determine your location. Please pick a country from the list.');
            }
            return null;
        }

        if (locationInfo.coords) {
            userCoords = locationInfo.coords;
            if (userMarker) {
                map.removeLayer(userMarker);
            }
            userMarker = L.marker([userCoords.lat, userCoords.lng]).addTo(map);
            map.setView([userCoords.lat, userCoords.lng], fetchCountryData ? 8 : 12);
        }

        if (fetchCountryData && locationInfo.code) {
            countrySelect.value = locationInfo.code;
            await fetchCountry(locationInfo.code, { preserveView: Boolean(locationInfo.coords) });
        } else if (fetchCountryData && alertOnFail && !locationInfo.code) {
            alert('Unable to determine your country. Please select one from the list.');
        }

        return locationInfo;
    }

    function bindEvents() {
        countrySelect.addEventListener('change', (event) => {
            const code = event.target.value;
            if (!code) {
                return;
            }

            fetchCountry(code);
        });

        nextNewsBtn.addEventListener('click', async () => {
            if (newsPagination.next && currentCountry) {
                await fetchNews(currentCountry.cca2, newsPagination.next);
            }
        });

        prevNewsBtn.addEventListener('click', async () => {
            if (!currentCountry || newsPagination.currentIndex <= 0) {
                return;
            }

            const previousPage = newsPagination.history[newsPagination.currentIndex - 1] ?? null;
            await fetchNews(currentCountry.cca2, previousPage);
        });
    }

    async function bootstrapApp() {
        showLoader(true);

        try {
            await Promise.all([
                loadCountries(),
                loadBorders(),
            ]);

            bindEvents();

            const locationInfo = await pinpointUser();

            if (!locationInfo) {
                map.setView([20, 0], 2);
            }

            if (locationInfo?.code && countriesIndex.some((country) => country.cca2 === locationInfo.code)) {
                countrySelect.value = locationInfo.code;
            }

            showLoader(false);
        } catch (error) {
            console.error('Failed to initialise the Gazetteer app', error);
            alert('Failed to initialise the Gazetteer app. Check the console for details.');
            showLoader(false);
        }
    }

    window.addEventListener('DOMContentLoaded', bootstrapApp);
})();

