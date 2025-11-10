# Gazetteer Portfolio Project

This project implements the *Gazetteer* specification from IT Career Switch. It is a mobile‑first, single-page application that showcases country profiles, highlights points of interest on an interactive Leaflet map, and aggregates live news and weather data through PHP API integrations.

## Features

- 📍 Automatic geolocation to focus the map on the visitor’s country
- 🗺️ Leaflet map with Streets and Satellite base layers plus country border highlight
- 📌 Categorised markers (airports, cities, universities, stadiums) fetched from GeoNames with toggle checkboxes
- 🌡️ Country profile modal including demographics, currency exchange rates, and live weather (OpenWeather)
- 📰 Local headlines modal powered by NewsData.io
- 🛠️ PHP endpoints that proxy third‑party APIs via cURL, keeping secrets server-side

## Prerequisites

- PHP 8.1+ with cURL enabled (included in XAMPP by default)
- Composer is *not* required; the project only uses CDN assets
- API credentials:
  - [OpenCage](https://opencagedata.com/api) — reverse geocoding (required for geolocation)
  - [OpenWeather](https://openweathermap.org/api) — current weather (optional but recommended)
  - [GeoNames](https://www.geonames.org/login) — points of interest & Wikipedia data (requires free username)
  - [NewsData.io](https://newsdata.io/) — national headlines (optional; headlines disabled if missing)
  - Exchange rates use [open.er-api.com](https://www.exchangerate-api.com/) which requires no key by default. Replace with your preferred provider if needed.

## Configuration

Populate your API secrets in `api/config.php`:

```php
return [
    'opencage' => ['key' => 'YOUR_OPENCAGE_API_KEY'],
    'openweather' => ['key' => 'YOUR_OPENWEATHER_API_KEY'],
    'newsdata' => ['key' => 'YOUR_NEWSDATA_API_KEY'],
    'geonames' => ['username' => 'YOUR_GEONAMES_USERNAME'],
    'exchange' => ['base_url' => 'https://open.er-api.com/v6/latest/'],
];
```

Leave unused providers blank; the frontend will gracefully show fallback messaging.

## Running the project

1. Ensure Apache in XAMPP is running.
2. Navigate to `http://localhost/project1/` in your browser.
3. Allow location access when prompted to see the automatic country focus.

If PHP is not on your `PATH`, use the XAMPP shell or provide the full path (e.g. `C:\xampp\php\php.exe`) when running commands.

## Testing checklist

- [ ] Page loads without PHP warnings or JavaScript errors (inspect browser console)
- [ ] Location detection finds your country and highlights it on the map
- [ ] Country select dropdown populates all nations from Rest Countries
- [ ] Points-of-interest checkboxes toggle marker visibility
- [ ] "Today's Headlines" modal lists articles when NewsData key is configured
- [ ] Weather card shows live temperatures when OpenWeather key is configured
- [ ] Map is responsive across mobile, tablet, and desktop breakpoints

## Customisation ideas

- Add marker clustering icons or additional feature toggles
- Integrate more APIs (e.g., earthquake data, currency charts)
- Implement caching of API responses to reduce rate-limit usage
- Add service worker to cache static assets for offline demo

