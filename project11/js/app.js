// ============================================================
// GLOBAL DECLARATIONS AND CONFIGURATION
// ============================================================

let map;
let currentLocation = null;
let currentCountry = null;
let markerCluster = null;
let customMarkers = [];
let countryBorderLayer = null;



// Load configuration from server
async function loadConfiguration() {
    try {
        const response = await fetch('app/Controllers/Api/config.php');
        const config = await response.json();
        
        if (config.apiKeys) {
            API_KEYS = config.apiKeys;
        }
        
        // Update UI based on available features
        updateFeatureAvailability(config.features);
        
        return config;
    } catch (error) {
        console.warn('Failed to load configuration from server:', error);
        return null;
    }
}

// Update UI based on available features
function updateFeatureAvailability(features) {
    // Update weather feature availability
    if (!features.weather) {
        const weatherElements = document.querySelectorAll('.weather-section, .weather-widget');
        weatherElements.forEach(el => {
            el.style.display = 'none';
        });
    }
    
    // Update news feature availability
    if (!features.news) {
        const newsElements = document.querySelectorAll('.news-section, .news-widget');
        newsElements.forEach(el => {
            el.style.display = 'none';
        });
    }
    
    // Update geocoding feature availability
    if (!features.geocoding) {
        const geocodingElements = document.querySelectorAll('.geocoding-section, .geocoding-widget');
        geocodingElements.forEach(el => {
            el.style.display = 'none';
        });
    }
    
    // Update currency feature availability
    if (!features.currency) {
        const currencyElements = document.querySelectorAll('.currency-section, .currency-widget');
        currencyElements.forEach(el => {
            el.style.display = 'none';
        });
    }
}

// Tile Layers
const streets = L.tileLayer("https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}", {
    attribution: "Tiles &copy; Esri &mdash; Source: Esri, DeLorme, NAVTEQ, USGS, Intermap, iPC, NRCAN, Esri Japan, METI, Esri China (Hong Kong), Esri (Thailand), TomTom, 2012"
});

const satellite = L.tileLayer("https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}", {
    attribution: "Tiles &copy; Esri &mdash; Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP, and the GIS User Community"
});

const basemaps = {
  "Streets": streets,
  "Satellite": satellite
};

//  loading Countries dynamically from the API
let countries = [];

// ============================================================
// INITIALIZATION
// ============================================================

$(document).ready(function() {
    console.log('Application starting...');
    
    // Hide loading screen immediately
    setTimeout(function() {
        $('#loadingScreen').fadeOut(500);
    }, 500);
    
    // Initialize map
    initializeMap();
    
    // Load countries
    populateCountrySelect();
    
    // Setup event listeners
    setupEventListeners();
    
    // Automatically get user's location on startup
    setTimeout(function() {
        autoGetUserLocation();
    }, 1000);
    
    console.log('Application initialized');
});

function initializeMap() {
    // Initialize map with all controls disabled
    map = L.map('map', {
        layers: [streets],
        zoomControl: false,      // Disable default zoom control
        attributionControl: false // Disable attribution control
    }).setView([20, 0], 2);

    // Remove any existing zoom controls
    map.eachLayer(function(layer) {
        if (layer instanceof L.Control.Zoom) {
            map.removeControl(layer);
        }
    });

    //  zoom control positioned in bottom left
    L.control.zoom({
        position: 'bottomleft'
    }).addTo(map);

    // layer control with overlays for markers
    const overlays = {
        "Airports": L.layerGroup(),
        "Cities": L.layerGroup(),
        "Universities": L.layerGroup(),
        "Stadiums": L.layerGroup()
    };
    
    L.control.layers(basemaps, overlays, {
        position: 'topright'
    }).addTo(map);
    
    // Store overlays globally for access
    window.mapOverlays = overlays;

    // Initialize marker cluster
    markerCluster = L.markerClusterGroup({
        chunkedLoading: true,
        maxClusterRadius: 50
    });
    map.addLayer(markerCluster);
}

function populateCountrySelect() {
    const select = $('#countrySelect');
    
    console.log('Loading countries from Box.com data source...');
    
    // Load countries from PHP API (using Box.com as primary source)
    $.ajax({
        url: 'app/Controllers/Api/countries.php?action=list',
        method: 'GET',
        dataType: 'json',
        timeout: 10000, // 10 second timeout
        success: function(data) {
            console.log('API Response:', data);
            
            // Check if data is valid
            if (!data) {
                console.error('No data received from API');
                loadFallbackCountries();
                return;
            }
            
            // Handle both array format and object format with countries property
            let countriesData = data;
            if (data && data.countries && Array.isArray(data.countries)) {
                countriesData = data.countries;
                console.log(`Data source: ${data.source || 'Unknown'}`);
            } else if (Array.isArray(data)) {
                countriesData = data;
                console.log('Data source: Direct array');
            }
            
            if (Array.isArray(countriesData) && countriesData.length > 0) {
                // Sort countries alphabetically by name
                countriesData.sort((a, b) => a.name.localeCompare(b.name));
                
                // Store countries globally for other functions to use
                countries = countriesData;
                
                select.empty();
                select.append('<option value="">Select Country...</option>');
                countriesData.forEach(country => {
                    select.append(`<option value="${country.code}">${country.name}</option>`);
                });
                
                console.log(`✓ Loaded ${countriesData.length} countries from ${data.source || 'API'}`);
                showNotification(`Loaded ${countriesData.length} countries from ${data.source || 'API'}`, 'success');
            } else {
                console.error('Invalid data format received:', data);
                console.log('Data type:', typeof data);
                console.log('Is array:', Array.isArray(data));
                console.log('Has countries property:', data && data.countries);
                loadFallbackCountries();
            }
        },
        error: function(xhr, status, error) {
            console.error('AJAX Error Details:');
            console.error('Status:', status);
            console.error('Error:', error);
            console.error('Response Text:', xhr.responseText);
            console.error('Status Code:', xhr.status);
            
            // Try to parse error response
            let errorMessage = 'Failed to load countries';
            try {
                const errorData = JSON.parse(xhr.responseText);
                if (errorData.error) {
                    errorMessage = errorData.error;
                }
            } catch (e) {
                // Use default error message
            }
            
            // Check if it's a connection issue
            if (xhr.status === 0 || xhr.status === 404) {
                errorMessage = 'Cannot connect to server. Please make sure Apache is running.';
                console.error('Server connection failed - Apache may not be running');
            }
            
            // Fallback to hardcoded countries if API fails
            console.log('API failed, using fallback countries...');
            showBoxError(errorMessage);
        }
    });
}

function showBoxError(customMessage = null) {
    console.error('Country Loading Error:', customMessage);
    
    // Load fallback countries first
    loadFallbackCountries();
    
    // Show appropriate error message
    if (customMessage && customMessage.includes('Cannot connect to server')) {
        showNotification('Server not accessible. Using fallback countries. Please start Apache to access live data.', 'warning');
    } else {
        showNotification(`Failed to load country data: ${customMessage || 'Using fallback countries'}`, 'warning');
    }
}



function calculateCountryCenter(north, south) {
    try {
        const northVal = parseFloat(north);
        const southVal = parseFloat(south);
        if (isNaN(northVal) || isNaN(southVal)) return 0;
        return northVal - ((northVal - southVal) / 2);
    } catch (e) {
        return 0;
    }
}

function showBoxError(customMessage = null) {
    const select = $('#countrySelect');
    select.empty();
    const errorMessage = customMessage || 'Box.com API Error - Please check connection';
    select.append(`<option value="">${errorMessage}</option>`);
    showNotification(`Failed to load countries from Box.com. ${customMessage || 'Please check your internet connection.'}`, 'error');
}

// Note: Now using Box.com as primary data source
// This ensures all country data comes from the Box.com GeoJSON file

// Debug function to test specific country codes
function testCountryCode(countryCode) {
    console.log(`Testing country code: ${countryCode}`);
    
    // Test the API directly
    $.ajax({
        url: `app/Controllers/Api/countries.php?action=info&code=${countryCode}`,
        method: 'GET',
        dataType: 'json',
        timeout: 10000,
        success: function(data) {
            console.log(`✓ Success for ${countryCode}:`, data);
        },
        error: function(xhr, status, error) {
            console.error(`✗ Failed for ${countryCode}:`, { status, error, response: xhr.responseText });
        }
    });
}



// Test Box.com loading
function testBoxComLoading() {
    console.log('Testing Box.com loading...');
    
    $.ajax({
        url: 'app/Controllers/Api/countries.php?action=test-box',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            console.log('Box.com Test Results:', data);
            
            if (data.success) {
                console.log('✓ Box.com test completed successfully');
                console.log('Download result:', data.download_result);
                console.log('File size:', data.file_size, 'bytes');
                console.log('URL tests:', data.url_tests);
                
                showNotification(`Box.com test: ${data.download_result}`, 'info');
            } else {
                console.error('✗ Box.com test failed:', data.error);
                showNotification(`Box.com test failed: ${data.error}`, 'error');
            }
        },
        error: function(xhr, status, error) {
            console.error('Box.com test AJAX error:', { status, error, xhr });
            showNotification('Box.com test failed - AJAX error', 'error');
        }
    });
}

// Helper functions for formatting data
function formatPopulation(population) {
    if (population >= 1000000000) {
        return (population / 1000000000).toFixed(1) + 'B';
    } else if (population >= 1000000) {
        return (population / 1000000).toFixed(1) + 'M';
    } else if (population >= 1000) {
        return (population / 1000).toFixed(1) + 'K';
    }
    return population.toString();
}

function formatArea(area) {
    if (area >= 1000000) {
        return (area / 1000000).toFixed(1) + 'M km²';
    } else if (area >= 1000) {
        return (area / 1000).toFixed(1) + 'K km²';
    }
    return area.toFixed(1) + ' km²';
}

// Global currency cache
let currencyCache = null;
let currencyInfoCache = {};



// Function to load currency information from API
function loadCurrencyInfoFromAPI(currencyCode, callback) {
    if (currencyInfoCache[currencyCode]) {
        callback(currencyInfoCache[currencyCode]);
        return;
    }
    
    $.ajax({
        url: 'app/Controllers/Api/currency.php',
        method: 'GET',
        data: {
            action: 'currencies'
        },
        dataType: 'json',
        timeout: 10000,
        success: function(data) {
            if (data && data.currencies) {
                // Cache all currency data
                Object.keys(data.currencies).forEach(code => {
                    if (!currencyInfoCache[code]) {
                        currencyInfoCache[code] = {
                            name: data.currencies[code],
                            symbol: getCurrencySymbol(code)
                        };
                    }
                });
                
                // Return the requested currency info
                const currencyInfo = currencyInfoCache[currencyCode] || getCurrencyInfo(currencyCode);
                callback(currencyInfo);
            } else {
                callback(getCurrencyInfo(currencyCode));
            }
        },
        error: function() {
            // Fallback to static data on error
            callback(getCurrencyInfo(currencyCode));
        }
    });
}



// Load currency list from OpenExchangeRates
function loadCurrencyList() {
    if (currencyCache) {
        return Promise.resolve(currencyCache);
    }

    return new Promise((resolve, reject) => {
        $.ajax({
            url: '../app/Controllers/Api/currency.php?action=currencies',
            method: 'GET',
            dataType: 'json',
            success: function(data) {
                currencyCache = data.currencies;
                resolve(data.currencies);
            },
            error: function() {
                // Fallback to static list
                const staticCurrencies = {
                    'USD': 'United States Dollar',
                    'EUR': 'Euro',
                    'GBP': 'British Pound Sterling',
                    'JPY': 'Japanese Yen',
                    'CAD': 'Canadian Dollar',
                    'AUD': 'Australian Dollar',
                    'CHF': 'Swiss Franc',
                    'CNY': 'Chinese Yuan',
                    'INR': 'Indian Rupee',
                    'BRL': 'Brazilian Real',
                    'MXN': 'Mexican Peso',
                    'ZAR': 'South African Rand',
                    'KRW': 'South Korean Won',
                    'SGD': 'Singapore Dollar',
                    'NZD': 'New Zealand Dollar',
                    'NOK': 'Norwegian Krone',
                    'SEK': 'Swedish Krona',
                    'DKK': 'Danish Krone',
                    'PLN': 'Polish Zloty',
                    'CZK': 'Czech Republic Koruna',
                    'HUF': 'Hungarian Forint',
                    'RON': 'Romanian Leu',
                    'BGN': 'Bulgarian Lev',
                    'HRK': 'Croatian Kuna',
                    'RSD': 'Serbian Dinar',
                    'UAH': 'Ukrainian Hryvnia',
                    'TRY': 'Turkish Lira',
                    'RUB': 'Russian Ruble',
                    'ILS': 'Israeli New Sheqel',
                    'AED': 'United Arab Emirates Dirham',
                    'SAR': 'Saudi Riyal',
                    'QAR': 'Qatari Rial',
                    'KWD': 'Kuwaiti Dinar',
                    'BHD': 'Bahraini Dinar',
                    'OMR': 'Omani Rial',
                    'JOD': 'Jordanian Dinar',
                    'LBP': 'Lebanese Pound',
                    'EGP': 'Egyptian Pound',
                    'MAD': 'Moroccan Dirham',
                    'TND': 'Tunisian Dinar',
                    'DZD': 'Algerian Dinar',
                    'LYD': 'Libyan Dinar',
                    'ETB': 'Ethiopian Birr',
                    'NGN': 'Nigerian Naira',
                    'GHS': 'Ghanaian Cedi',
                    'UGX': 'Ugandan Shilling',
                    'TZS': 'Tanzanian Shilling',
                    'KES': 'Kenyan Shilling',
                    'ZMW': 'Zambian Kwacha',
                    'BWP': 'Botswanan Pula',
                    'NAD': 'Namibian Dollar',
                    'SZL': 'Swazi Lilangeni',
                    'LSL': 'Lesotho Loti',
                    'MWK': 'Malawian Kwacha',
                    'ZWL': 'Zimbabwean Dollar',
                    'AOA': 'Angolan Kwanza',
                    'MZN': 'Mozambican Metical',
                    'STN': 'São Tomé and Príncipe Dobra',
                    'CVE': 'Cape Verdean Escudo',
                    'XOF': 'CFA Franc BCEAO',
                    'XAF': 'CFA Franc BEAC',
                    'XPF': 'CFP Franc',
                    'SCR': 'Seychellois Rupee',
                    'MUR': 'Mauritian Rupee'
                };
                currencyCache = staticCurrencies;
                resolve(staticCurrencies);
            }
        });
    });
}

function formatLanguages(languages) {
    if (!languages) return 'N/A';
    
    // Split by comma and take first few languages
    const langList = languages.split(',').slice(0, 3).map(lang => {
        // Extract language name from language codes like 'en-NG' -> 'English'
        const langCode = lang.trim().split('-')[0];
        const langNames = {
            'en': 'English', 'fr': 'French', 'ar': 'Arabic', 'sw': 'Swahili',
            'ha': 'Hausa', 'yo': 'Yoruba', 'ig': 'Igbo', 'ff': 'Fulani',
            'pt': 'Portuguese', 'es': 'Spanish', 'de': 'German', 'it': 'Italian',
            'ru': 'Russian', 'zh': 'Chinese', 'ja': 'Japanese', 'ko': 'Korean',
            'hi': 'Hindi', 'ur': 'Urdu', 'bn': 'Bengali', 'ta': 'Tamil',
            'am': 'Amharic', 'om': 'Oromo', 'ti': 'Tigrinya', 'so': 'Somali',
            'zu': 'Zulu', 'xh': 'Xhosa', 'af': 'Afrikaans', 'st': 'Sesotho',
            'tn': 'Tswana', 'ss': 'Swati', 'nr': 'Ndebele', 've': 'Venda',
            'ts': 'Tsonga', 'nso': 'Northern Sotho'
        };
        return langNames[langCode] || langCode;
    });
    
    return langList.join(', ');
}

function setupEventListeners() {
    // Country selection change
    $('#countrySelect').on('change', function() {
        try {
            const countryCode = $(this).val();
            if (countryCode) {
                const country = countries.find(c => c.code === countryCode);
                if (country) {
                    currentCountry = country;
                    map.setView([country.lat, country.lng], 6);
                    updateCountryInfo(country);
                    // Highlight country border
                    highlightCountryBorder(countryCode);
                }
            } else {
                // Clear border when no country is selected
                clearCountryBorder();
            }
        } catch (error) {
            console.error('Error selecting country:', error);
            showNotification('Error loading country data', 'error');
        }
    });

    // Control button events
    $('#locationBtn').on('click', getCurrentLocation);
    $('#weatherBtn').on('click', showWeatherModal);
    $('#currencyBtn').on('click', showCurrencyModal);
    $('#newsBtn').on('click', showNewsModal);
    $('#infoBtn').on('click', showCountryModal);

    // Currency calculator
    $('#fromAmount').on('input', calculateCurrency);
}

function hideLoadingScreen() {
    setTimeout(() => {
        $('#loadingScreen').fadeOut(500);
    }, 1500);
}

/**
 * Automatically get user's location on startup (silent mode)
 */
function autoGetUserLocation() {
    if (navigator.geolocation) {
        console.log('Attempting to get user location automatically...');
        
        navigator.geolocation.getCurrentPosition(
            function(position) {
                currentLocation = {
                    lat: position.coords.latitude,
                    lng: position.coords.longitude
                };
                
                console.log('User location detected:', currentLocation);
                
                // Add location marker
                addLocationMarker(currentLocation);
                
                // Center map on location with smooth animation
                map.setView([currentLocation.lat, currentLocation.lng], 10);
                
                // Try to determine country from coordinates
                determineCountryFromLocation(currentLocation);
                
                // Show subtle success notification
                showNotification('📍 Your location has been detected', 'success');
                
                // Optional: Send location to backend for logging/analytics
                logUserLocation(currentLocation);
            },
            function(error) {
                // Handle different types of geolocation errors silently
                console.log('Geolocation not available or denied:', error.message);
                
                // Don't show error notifications for automatic location detection
                // User can still manually click the location button if needed
                switch(error.code) {
                    case error.PERMISSION_DENIED:
                        console.log('User denied location access');
                        break;
                    case error.POSITION_UNAVAILABLE:
                        console.log('Location information unavailable');
                        break;
                    case error.TIMEOUT:
                        console.log('Location request timeout');
                        break;
                }
            },
            {
                // Geolocation options
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 300000 // Cache location for 5 minutes
            }
        );
    } else {
        console.log('Geolocation not supported by this browser');
    }
}

/**
 * Log user location to backend (optional analytics)
 */
function logUserLocation(location) {
    $.ajax({
        url: 'app/Controllers/Api/log_location.php',
        method: 'POST',
        data: {
            lat: location.lat,
            lng: location.lng,
            timestamp: new Date().toISOString(),
            user_agent: navigator.userAgent
        },
        success: function(response) {
            console.log('Location logged to backend');
        },
        error: function() {
            // Silently fail - logging is optional
            console.log('Location logging failed (optional feature)');
        }
    });
}

// ============================================================
// LOCATION SERVICES
// ============================================================

function getCurrentLocation() {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(
            function(position) {
                currentLocation = {
                    lat: position.coords.latitude,
                    lng: position.coords.longitude
                };
                
                // Add location marker
                addLocationMarker(currentLocation);
                
                // Center map on location
                map.setView([currentLocation.lat, currentLocation.lng], 10);
                
                // Try to determine country from coordinates
                determineCountryFromLocation(currentLocation);
                
                // Show success message
                showNotification('Location found!', 'success');
            },
            function(error) {
                console.error('Geolocation error:', error);
                showNotification('Unable to get your location', 'error');
            }
        );
    } else {
        showNotification('Geolocation not supported', 'error');
    }
}

function addLocationMarker(location) {
    // Remove existing location marker
    map.eachLayer(layer => {
        if (layer.options && layer.options.isLocationMarker) {
            map.removeLayer(layer);
        }
    });

    // Add new location marker
    const locationIcon = L.divIcon({
        className: 'custom-location-marker',
        html: '<i class="fas fa-map-marker-alt" style="color: #dc3545; font-size: 24px;"></i>',
        iconSize: [30, 30],
        iconAnchor: [15, 30]
    });

    const marker = L.marker([location.lat, location.lng], {
        icon: locationIcon,
        isLocationMarker: true
    }).addTo(map);

    marker.bindPopup('<b>Your Location</b><br>Lat: ' + location.lat.toFixed(4) + '<br>Lng: ' + location.lng.toFixed(4));
}

function determineCountryFromLocation(location) {
    // This is a simplified version - in production, use reverse geocoding API
    // For demo purposes, we'll just show a notification
    showNotification('Location detected! Select a country to see more details.', 'info');
}

// ============================================================
// SAMPLE DATA AND MARKERS
// ============================================================

/**
 * Add sample markers for a country
 */
function addSampleMarkers(country) {
    try {
        // Clear existing markers
        clearAllMarkers();
        
        // Generate sample markers based on country
        const sampleMarkers = generateSampleMarkers(country);
        
        // Add markers to appropriate overlay groups
        sampleMarkers.forEach(markerData => {
            try {
                const marker = createCustomMarker(markerData);
                
                // Add to appropriate overlay group
                if (window.mapOverlays && window.mapOverlays[markerData.type]) {
                    window.mapOverlays[markerData.type].addLayer(marker);
                }
                
                // Also add to cluster
                if (markerCluster) {
                    markerCluster.addLayer(marker);
                }
            } catch (error) {
                console.log('Error adding marker:', error.message);
            }
        });
        
        console.log(`Added ${sampleMarkers.length} sample markers for ${country.name}`);
    } catch (error) {
        console.log('Error in addSampleMarkers:', error.message);
    }
}

/**
 * Generate sample markers for a country
 */
function generateSampleMarkers(country) {
    const markers = [];
    const markerTypes = ['Airports', 'Cities', 'Universities', 'Stadiums'];
    
    // Generate 2-4 markers of each type
    markerTypes.forEach(type => {
        const count = Math.floor(Math.random() * 3) + 2; // 2-4 markers
        
        for (let i = 0; i < count; i++) {
            const lat = country.lat + (Math.random() - 0.5) * 2; // Within 1 degree
            const lng = country.lng + (Math.random() - 0.5) * 2;
            
            markers.push({
                lat: lat,
                lng: lng,
                name: `${type.slice(0, -1)} ${i + 1}`,
                type: type,
                country: country.name
            });
        }
    });
    
    return markers;
}

/**
 * Clear all markers from overlays and cluster
 */
function clearAllMarkers() {
    // Clear cluster
    if (markerCluster) {
        markerCluster.clearLayers();
    }
    
    // Clear overlays
    if (window.mapOverlays) {
        Object.values(window.mapOverlays).forEach(overlay => {
            overlay.clearLayers();
        });
    }
}

function highlightCountryBorder(countryCode) {
    try {
        // Remove existing border layer
        if (countryBorderLayer) {
            map.removeLayer(countryBorderLayer);
            countryBorderLayer = null;
        }
        
        if (!countryCode) {
            return;
        }
        
        // Fetch country borders from API
        $.ajax({
            url: 'app/Controllers/Api/countries.php?action=borders&code=' + countryCode,
            method: 'GET',
            dataType: 'json',
            timeout: 10000,
            success: function(data) {
                try {
                    if (data && data.success && data.geometry) {
                        // Create GeoJSON layer for country border
                        const geoJsonLayer = L.geoJSON(data.geometry, {
                            style: {
                                color: '#ff6b35',
                                weight: 3,
                                opacity: 0.8,
                                fillColor: '#ff6b35',
                                fillOpacity: 0.1
                            },
                            onEachFeature: function(feature, layer) {
                                // Add hover effects
                                layer.on('mouseover', function(e) {
                                    this.setStyle({
                                        weight: 4,
                                        opacity: 1,
                                        fillOpacity: 0.2
                                    });
                                });
                                
                                layer.on('mouseout', function(e) {
                                    this.setStyle({
                                        weight: 3,
                                        opacity: 0.8,
                                        fillOpacity: 0.1
                                    });
                                });
                            }
                        });
                        
                        // Add to map
                        countryBorderLayer = geoJsonLayer;
                        map.addLayer(countryBorderLayer);
                        
                        // Fit map to country bounds
                        const bounds = geoJsonLayer.getBounds();
                        if (bounds && bounds.isValid()) {
                            map.fitBounds(bounds, { padding: [20, 20], maxZoom: 8 });
                        }
                        
                        console.log('Country border highlighted for:', countryCode);
                    } else {
                        // Border data not available - this is normal for some countries
                        console.log('No border data available for:', countryCode);
                    }
                } catch (error) {
                    console.log('Error displaying borders for:', countryCode, error.message);
                }
            },
            error: function(xhr, status, error) {
                // Silently handle - some countries don't have border data
                console.log('Border data not available for:', countryCode);
            }
        });
    } catch (error) {
        console.log('Error in highlightCountryBorder:', error.message);
    }
}

function clearCountryBorder() {
    if (countryBorderLayer) {
        map.removeLayer(countryBorderLayer);
        countryBorderLayer = null;
    }
}



function createCustomMarker(point) {
    const iconClass = getIconForType(point.type);
    const iconColor = getColorForType(point.type);
    
    const customIcon = L.divIcon({
        className: 'custom-marker',
        html: `<i class="${iconClass}" style="color: ${iconColor};"></i>`,
        iconSize: [30, 30],
        iconAnchor: [15, 15]
    });

    const marker = L.marker([point.lat, point.lng], { icon: customIcon });
    marker.bindPopup(`<b>${point.name}</b><br>Type: ${point.type}<br>Country: ${point.country}`);
    
    return marker;
}

function getIconForType(type) {
    const icons = {
        'Airports': 'fas fa-plane',
        'Cities': 'fas fa-city',
        'Universities': 'fas fa-graduation-cap',
        'Stadiums': 'fas fa-futbol',
        'landmark': 'fas fa-monument',
        'hospital': 'fas fa-hospital',
        'restaurant': 'fas fa-utensils',
        'hotel': 'fas fa-bed',
        'museum': 'fas fa-university'
    };
    return icons[type] || 'fas fa-map-marker-alt';
}

function getColorForType(type) {
    const colors = {
        'Airports': '#0d6efd',
        'Cities': '#198754',
        'Universities': '#fd7e14',
        'Stadiums': '#dc3545',
        'landmark': '#dc3545',
        'hospital': '#dc3545',
        'restaurant': '#ffc107',
        'hotel': '#6f42c1',
        'museum': '#20c997'
    };
    return colors[type] || '#6c757d';
}

// ============================================================
// MODAL FUNCTIONS
// ============================================================

function showCountryModal() {
    if (!currentCountry) {
        showNotification('Please select a country first', 'warning');
        return;
    }
    
    $('#countryInfo').html(`
        <div class="text-center">
            <div class="spinner-border" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        </div>
    `);
    
    $('#countryModal').modal('show');
    
    // Simulate API call delay
    setTimeout(() => {
        displayCountryInfo(currentCountry);
    }, 1000);
}

function displayCountryInfo(country) {
    if (!country || !country.code) {
        console.error('Invalid country object:', country);
        showNotification('Invalid country selected', 'error');
        return;
    }
    
    console.log('Loading country info for:', country.code, country.name);
    
    // Show loading state
    $('#countryInfo').html(`
        <div class="fade-in">
            <div class="country-header text-center mb-4">
                <h4>${country.name}</h4>
                <div class="country-codes mb-2">
                    <span class="badge bg-primary me-1">${country.code}</span>
                    <span class="badge bg-info">Loading...</span>
                </div>
                <small class="text-muted">Data source: GeoNames.org</small>
            </div>
            <div class="text-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Loading country information...</p>
            </div>
        </div>
    `);
    
    // Load country info from PHP API
    $.ajax({
        url: 'app/Controllers/Api/countries.php?action=info&code=' + encodeURIComponent(country.code),
        method: 'GET',
        dataType: 'json',
        timeout: 30000, // 30 second timeout
        success: function(data) {
            console.log('Country info loaded successfully:', data);
            $('#countryInfo').html(`
                <div class="fade-in">
                    <div class="country-header text-center mb-4">
                        <h4>${data.name}</h4>
                        <div class="country-codes mb-2">
                            <span class="badge bg-primary me-1">${data.iso_a2}</span>
                            <span class="badge bg-secondary me-1">${data.iso_a3}</span>
                            <span class="badge bg-info">${data.continent}</span>
                        </div>
                        <small class="text-muted">Data source: ${data.data_source || 'GeoNames.org'}</small>
                    </div>
                    
                    <div class="country-basic-info">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="info-card">
                                    <div class="info-icon">
                                        <i class="fas fa-map-marker-alt"></i>
                                    </div>
                                    <div class="info-content">
                                        <div class="info-label">Capital</div>
                                        <div class="info-value">${data.capital}</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="info-card">
                                    <div class="info-icon">
                                        <i class="fas fa-users"></i>
                                    </div>
                                    <div class="info-content">
                                        <div class="info-label">Population</div>
                                        <div class="info-value">${data.population}</div>
                                        ${data.population_raw ? `<small class="text-muted">Exact: ${data.population_raw.toLocaleString()}</small>` : ''}
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="info-card">
                                    <div class="info-icon">
                                        <i class="fas fa-dollar-sign"></i>
                                    </div>
                                    <div class="info-content">
                                        <div class="info-label">Currency</div>
                                        <div class="info-value">${data.currency}</div>
                                        ${data.currency_symbol ? `<small class="text-muted">Symbol: ${data.currency_symbol}</small>` : ''}
                                        ${data.currency_code ? `<small class="text-muted">Code: ${data.currency_code}</small>` : ''}
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="info-card">
                                    <div class="info-icon">
                                        <i class="fas fa-globe"></i>
                                    </div>
                                    <div class="info-content">
                                        <div class="info-label">Language(s)</div>
                                        <div class="info-value">${data.language}</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="info-card">
                                    <div class="info-icon">
                                        <i class="fas fa-expand-arrows-alt"></i>
                                    </div>
                                    <div class="info-content">
                                        <div class="info-label">Area</div>
                                        <div class="info-value">${data.area}</div>
                                        ${data.area_raw ? `<small class="text-muted">Exact: ${data.area_raw.toLocaleString()} km²</small>` : ''}
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="info-card">
                                    <div class="info-icon">
                                        <i class="fas fa-phone"></i>
                                    </div>
                                    <div class="info-content">
                                        <div class="info-label">Phone Code</div>
                                        <div class="info-value">${data.phone || 'N/A'}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    ${data.neighbours ? `
                    <div class="country-details mt-4">
                        <h6>Neighboring Countries</h6>
                        <div class="neighbours">
                            ${data.neighbours.split(',').map(neighbor => 
                                `<span class="badge bg-outline-secondary me-1 mb-1">${neighbor.trim()}</span>`
                            ).join('')}
                        </div>
                    </div>
                    ` : ''}
                    
                    ${data.postal_code_format ? `
                    <div class="country-details mt-3">
                        <h6>Postal Code Format</h6>
                        <code>${data.postal_code_format}</code>
                    </div>
                    ` : ''}
                </div>
            `);
        },
        error: function(xhr, status, error) {
            console.error('Country info API error:', {
                status: status,
                error: error,
                response: xhr.responseText,
                country: country.code
            });
            
            // Try direct GeoNames API call as fallback
            console.log('API failed, trying direct GeoNames call...');
            loadCountryInfoDirectly(country);
        }
    });
}

function loadCountryInfoDirectly(country) {
    console.log('Loading country info directly from GeoNames for:', country.code);
    
    // Show loading state for direct call
    $('#countryInfo').html(`
        <div class="fade-in">
            <div class="country-header text-center mb-4">
                <h4>${country.name}</h4>
                <div class="country-codes mb-2">
                    <span class="badge bg-primary me-1">${country.code}</span>
                    <span class="badge bg-success">Secure API</span>
                </div>
                <small class="text-muted">Data source: GeoNames.org (via PHP)</small>
            </div>
            <div class="text-center">
                <div class="spinner-border text-warning" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Loading from GeoNames via PHP endpoint...</p>
            </div>
        </div>
    `);
    
    // Call GeoNames API through PHP endpoint (secure)
    $.ajax({
        url: 'app/Controllers/Api/geonames.php',
        method: 'GET',
        data: {
            action: 'country_info',
            code: country.code
        },
        dataType: 'json',
        timeout: 30000,
        success: function(data) {
            console.log('GeoNames API response via PHP:', data);
            
            // Check for API errors
            if (data && data.error) {
                console.error('GeoNames API Error:', data.error);
                showDirectAPIError(`GeoNames API Error: ${data.error}`);
                return;
            }
            
            if (data) {
                displayCountryInfoFromData(data, 'GeoNames.org (via PHP)');
            } else {
                showDirectAPIError('No country data found in GeoNames response');
            }
        },
        error: function(xhr, status, error) {
            console.error('GeoNames API error via PHP:', { status, error, xhr });
            let errorMessage = 'Failed to load country information from GeoNames';
            
            if (status === 'timeout') {
                errorMessage = 'Request timed out - please check your internet connection';
            } else if (status === 'parsererror') {
                errorMessage = 'Invalid response from GeoNames API';
            }
            
            showDirectAPIError(errorMessage);
        }
    });
}

function displayCountryInfoFromData(countryData, dataSource) {
    // Handle both direct GeoNames format and PHP endpoint format
    const countryName = countryData.countryName || countryData.name;
    const countryCode = countryData.countryCode || countryData.iso_a2;
    const isoAlpha3 = countryData.isoAlpha3 || countryData.iso_a3;
    const continent = countryData.continent;
    const capital = countryData.capital;
    const languages = countryData.languages || '';
    const currencyCode = countryData.currencyCode || countryData.currency;
    
    // Format population - handle both raw number and pre-formatted string
    let population, formattedPopulation;
    if (typeof countryData.population === 'string' && countryData.population.includes(',')) {
        // Already formatted by PHP endpoint
        population = parseInt(countryData.population.replace(/,/g, '')) || 0;
        formattedPopulation = countryData.population;
    } else {
        // Raw number from direct API
        population = parseInt(countryData.population) || 0;
        formattedPopulation = formatPopulation(population);
    }
    
    // Format area - handle both raw number and pre-formatted string
    let area, formattedArea;
    if (typeof countryData.area === 'string' && countryData.area.includes('km²')) {
        // Already formatted by PHP endpoint
        area = parseFloat(countryData.area.replace(/[,\s]km²/g, '')) || 0;
        formattedArea = countryData.area;
    } else {
        // Raw number from direct API
        area = parseFloat(countryData.areaInSqKm) || 0;
        formattedArea = formatArea(area);
    }
    
    // Get currency info (will use cached data or fallback to static)
    const currencyInfo = getCurrencyInfo(currencyCode);
    
    // Load live currency data from API in background
    loadCurrencyInfoFromAPI(currencyCode, function(liveCurrencyInfo) {
        // Update the display if we got live data
        if (liveCurrencyInfo && liveCurrencyInfo.name !== currencyInfo.name) {
            // Update the currency display with live data
            $('.currency-info .info-value').eq(0).text(liveCurrencyInfo.name);
            $('.currency-info .info-value').eq(1).text(liveCurrencyInfo.symbol);
        }
    });
    
    // Format languages
    const formattedLanguages = formatLanguages(languages);
    
    $('#countryInfo').html(`
        <div class="fade-in">
            <div class="country-header text-center mb-4">
                <h4>${countryName}</h4>
                <div class="country-codes mb-2">
                    <span class="badge bg-primary me-1">${countryCode}</span>
                    <span class="badge bg-secondary me-1">${isoAlpha3 || countryCode}</span>
                    <span class="badge bg-info">${continent || 'N/A'}</span>
                </div>
                <small class="text-muted">Data source: ${dataSource}</small>
            </div>
            
            <div class="country-basic-info">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <div class="info-card">
                            <div class="info-icon">
                                <i class="fas fa-map-marker-alt"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-label">Capital</div>
                                <div class="info-value">${capital || 'N/A'}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="info-card">
                            <div class="info-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-label">Population</div>
                                <div class="info-value">${formattedPopulation}</div>
                                ${population > 0 ? `<small class="text-muted">Exact: ${population.toLocaleString()}</small>` : ''}
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="info-card">
                            <div class="info-icon">
                                <i class="fas fa-dollar-sign"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-label">Currency</div>
                                <div class="info-value">${currencyInfo.name}</div>
                                ${currencyInfo.symbol ? `<small class="text-muted">Symbol: ${currencyInfo.symbol}</small>` : ''}
                                ${currencyCode ? `<small class="text-muted">Code: ${currencyCode}</small>` : ''}
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="info-card">
                            <div class="info-icon">
                                <i class="fas fa-globe"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-label">Language(s)</div>
                                <div class="info-value">${formattedLanguages}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="info-card">
                            <div class="info-icon">
                                <i class="fas fa-expand-arrows-alt"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-label">Area</div>
                                <div class="info-value">${formattedArea}</div>
                                ${area > 0 ? `<small class="text-muted">Exact: ${area.toLocaleString()} km²</small>` : ''}
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="info-card">
                            <div class="info-icon">
                                <i class="fas fa-phone"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-label">Phone Code</div>
                                <div class="info-value">${countryData.phone || 'N/A'}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            ${countryData.neighbours ? `
            <div class="country-details mt-4">
                <h6>Neighboring Countries</h6>
                <div class="neighbours">
                    ${countryData.neighbours.split(',').map(neighbor => 
                        `<span class="badge bg-outline-secondary me-1 mb-1">${neighbor.trim()}</span>`
                    ).join('')}
                </div>
            </div>
            ` : ''}
            
            ${countryData.postalCodeFormat ? `
            <div class="country-details mt-3">
                <h6>Postal Code Format</h6>
                <code>${countryData.postalCodeFormat}</code>
            </div>
            ` : ''}
        </div>
    `);
    
    showNotification(`Country information loaded from ${dataSource}`, 'success');
}

function showDirectAPIError(errorMessage) {
    $('#countryInfo').html(`
        <div class="fade-in">
            <div class="country-header text-center mb-4">
                <h4>${currentCountry.name}</h4>
                <div class="country-codes mb-2">
                    <span class="badge bg-primary me-1">${currentCountry.code}</span>
                    <span class="badge bg-danger">Error</span>
                </div>
                <small class="text-muted">Data source: GeoNames.org</small>
            </div>
            
            <div class="alert alert-danger mt-3">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <strong>GeoNames API Error:</strong> ${errorMessage}<br>
                <small>Please check your internet connection and try again. The country information is sourced from <a href="https://www.geonames.org/" target="_blank">GeoNames.org</a>.</small>
            </div>
            
            <div class="text-center mt-4">
                <button class="btn btn-primary me-2" onclick="displayCountryInfo(currentCountry)">
                    <i class="fas fa-refresh me-2"></i>Retry Loading
                </button>
                <button class="btn btn-outline-secondary" onclick="loadFallbackCountries()">
                    <i class="fas fa-list me-2"></i>Reload Countries
                </button>
            </div>
        </div>
    `);
    showNotification(`Failed to load country data: ${errorMessage}`, 'error');
}

function showWeatherModal() {
    if (!currentCountry) {
        showNotification('Please select a country first', 'warning');
        return;
    }
    
    $('#weatherInfo').html(`
        <div class="text-center">
            <div class="spinner-border" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        </div>
    `);
    
    $('#weatherModal').modal('show');
    
    // Simulate API call delay
    setTimeout(() => {
        displayWeatherInfo(currentCountry);
    }, 1000);
}

function displayWeatherInfo(country) {
    // Load weather forecast data from PHP API
    $.ajax({
        url: 'app/Controllers/Api/weather.php?action=forecast&city=' + encodeURIComponent(country.name) + '&country=' + country.code + '&days=4',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            let forecastHtml = '';
            
            // Generate 4-day forecast
            data.forecast.forEach((day, index) => {
                const dayIcon = getWeatherIcon(day.summary.icon || '01d');
                const isToday = day.is_today;
                
                forecastHtml += `
                    <div class="forecast-day ${isToday ? 'today' : ''}">
                        <div class="forecast-day-header">
                            <h6 class="mb-2">
                                ${isToday ? 'Today' : day.day_name}
                                ${isToday ? '<small class="text-muted ms-2">' + new Date().toLocaleDateString() + '</small>' : ''}
                            </h6>
                        </div>
                        
                        <div class="forecast-day-summary">
                            <div class="row align-items-center">
                                <div class="col-4 text-center">
                                    <div class="forecast-icon-large">
                                        <i class="${dayIcon}"></i>
                                    </div>
                                </div>
                                <div class="col-8">
                                    <div class="forecast-temps">
                                        <span class="forecast-high">${day.summary.high}°</span>
                                        <span class="forecast-low">${day.summary.low}°</span>
                                    </div>
                                    <div class="forecast-condition">${day.summary.condition}</div>
                                    <div class="forecast-details">
                                        <small class="text-muted">
                                            <i class="fas fa-tint me-1"></i>${day.summary.humidity}% 
                                            <i class="fas fa-wind me-1 ms-2"></i>${day.summary.wind_speed} m/s
                                            ${day.summary.precipitation > 20 ? `<i class="fas fa-cloud-rain me-1 ms-2"></i>${day.summary.precipitation}%` : ''}
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="forecast-periods mt-3">
                            <div class="row">
                                ${day.periods.map(period => {
                                    const periodIcon = getWeatherIcon(period.icon);
                                    return `
                                        <div class="col-3">
                                            <div class="forecast-period">
                                                <div class="period-time">${period.time}</div>
                                                <div class="period-icon">
                                                    <i class="${periodIcon}"></i>
                                                </div>
                                                <div class="period-temp">${period.temperature}°</div>
                                                <div class="period-desc">${period.period}</div>
                                            </div>
                                        </div>
                                    `;
                                }).join('')}
                            </div>
                        </div>
                    </div>
                `;
            });
            
            $('#weatherInfo').html(`
                <div class="fade-in">
                    <div class="weather-header mb-3">
                        <h5 class="mb-1">${data.location.city}, ${data.location.country}</h5>
                        <small class="text-muted">
                            ${data.location.admin1 ? data.location.admin1 + ', ' : ''}
                            4-Day Weather Forecast
                        </small>
                    </div>
                    
                    <div class="weather-forecast-4day">
                        ${forecastHtml}
                    </div>
                    
                    <div class="weather-source mt-3">
                        <small class="text-muted">Data source: ${data.data_source || 'API'}</small>
                    </div>
                </div>
            `);
        },
        error: function() {
            // Fallback to local data
            const weatherData = getSampleWeatherData(country);
            $('#weatherInfo').html(`
                <div class="fade-in">
                    <div class="weather-current">
                        <div class="text-center">
                            <div class="weather-icon">
                                <i class="fas fa-sun"></i>
                            </div>
                            <div class="weather-temp">${weatherData.temperature}°C</div>
                            <div class="weather-desc">${weatherData.description}</div>
                            <div class="weather-details">
                                <div>
                                    <i class="fas fa-tint me-1"></i>
                                    Humidity: ${weatherData.humidity}%
                                </div>
                                <div>
                                    <i class="fas fa-wind me-1"></i>
                                    Wind: ${weatherData.wind} mph
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="weather-forecast">
                        <div class="forecast-item">
                            <div class="forecast-icon">
                                <i class="fas fa-cloud-sun"></i>
                            </div>
                            <div class="forecast-temp">${weatherData.forecast.morning.temp}°C</div>
                            <div class="forecast-desc">${weatherData.forecast.morning.desc}</div>
                            <div class="forecast-time">Morning</div>
                        </div>
                        <div class="forecast-item">
                            <div class="forecast-icon">
                                <i class="fas fa-sun"></i>
                            </div>
                            <div class="forecast-temp">${weatherData.forecast.afternoon.temp}°C</div>
                            <div class="forecast-desc">${weatherData.forecast.afternoon.desc}</div>
                            <div class="forecast-time">Afternoon</div>
                        </div>
                        <div class="forecast-item">
                            <div class="forecast-icon">
                                <i class="fas fa-cloud-moon"></i>
                            </div>
                            <div class="forecast-temp">${weatherData.forecast.evening.temp}°C</div>
                            <div class="forecast-desc">${weatherData.forecast.evening.desc}</div>
                            <div class="forecast-time">Evening</div>
                        </div>
                    </div>
                </div>
            `);
            showNotification('Using offline weather data', 'warning');
        }
    });
}

function showCurrencyModal() {
    if (!currentCountry) {
        showNotification('Please select a country first', 'warning');
        return;
    }
    
    // Reset the modal content
    $('#currencyInfo label').eq(1).text('Local Currency');
    $('#fromAmount').val('1');
    $('#toAmount').val('0.00');
    $('.currency-details').html('<div class="text-center"><div class="spinner-border spinner-border-sm" role="status"></div> Loading exchange rate...</div>');
    
    $('#currencyModal').modal('show');
    
    // Update currency labels and load live exchange rate
    loadExchangeRateFromAPI(currentCountry, function(currencyInfo) {
        $('#currencyInfo label').eq(1).text(currencyInfo.code);
        // Calculate initial conversion with live data
        calculateCurrency();
    });
}

function calculateCurrency() {
    const fromAmount = parseFloat($('#fromAmount').val()) || 0;
    
    if (!currentCountry) {
        $('#toAmount').val('0.00');
        return;
    }
    
    // Use the new API function for consistent data
    loadExchangeRateFromAPI(currentCountry, function(currencyInfo) {
        const exchangeRate = currencyInfo.rate || 1.0;
        const convertedAmount = (fromAmount * exchangeRate).toFixed(2);
        $('#toAmount').val(convertedAmount);
        
        // Update currency info display with live data
        updateCurrencyInfoWithLiveData(currencyInfo, fromAmount, convertedAmount);
    });
}

function updateCurrencyInfoWithLiveData(currencyInfo, fromAmount, convertedAmount) {
    // Update the currency info display with live data
    const infoHTML = `
        <div class="row">
            <div class="col-6">
                <div class="currency-rate">
                    <small class="text-muted">Exchange Rate</small>
                    <div class="rate-value">1 USD = ${currencyInfo.rate.toFixed(4)} ${currencyInfo.code}</div>
                </div>
            </div>
            <div class="col-6">
                <div class="currency-rate">
                    <small class="text-muted">Last Updated</small>
                    <div class="rate-value">${currencyInfo.lastUpdated || 'Live'}</div>
                </div>
            </div>
        </div>
        <div class="row mt-2">
            <div class="col-12">
                <div class="currency-conversion">
                    <small class="text-muted">Conversion</small>
                    <div class="conversion-value">${fromAmount} USD = ${convertedAmount} ${currencyInfo.code}</div>
                    <small class="text-success">Source: ${currencyInfo.source || 'Live API'}</small>
                </div>
            </div>
        </div>
    `;
    
    // Update the currency details section
    $('.currency-details').html(infoHTML);
}

function updateCurrencyInfo(data, currencyInfo, fromAmount, convertedAmount) {
    const infoHtml = `
        <div class="currency-info mt-3">
            <div class="row">
                <div class="col-6">
                    <div class="currency-rate">
                        <small class="text-muted">Exchange Rate</small>
                        <div class="rate-value">1 USD = ${data ? data.rates[currencyInfo.code] : getExchangeRate(currentCountry)} ${currencyInfo.code}</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="currency-date">
                        <small class="text-muted">Last Updated</small>
                        <div class="date-value">${data ? data.date : 'N/A'}</div>
                    </div>
                </div>
            </div>
            <div class="currency-source mt-2">
                <small class="text-muted">Source: ${data ? data.source : 'Local Data'}</small>
            </div>
        </div>
    `;
    
    // Remove existing currency info and add new one
    $('.currency-info').remove();
    $('#currencyInfo').append(infoHtml);
}

function showNewsModal() {
    if (!currentCountry) {
        showNotification('Please select a country first', 'warning');
        return;
    }
    
    $('#newsInfo').html(`
        <div class="text-center">
            <div class="spinner-border" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        </div>
    `);
    
    $('#newsModal').modal('show');
    
    // Simulate API call delay
    setTimeout(() => {
        displayNewsInfo(currentCountry);
    }, 1000);
}

function displayNewsInfo(country) {
    // Load news data from PHP API
    $.ajax({
        url: 'app/Controllers/Api/news.php?action=country&country=' + country.code + '&pageSize=5',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Check if the response contains an error
            if (data.error) {
                const newsHTML = `
                    <div class="fade-in">
                        <div class="text-center py-4">
                            <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                            <h6 class="text-warning">${data.error}</h6>
                            <p class="text-muted">Please configure API keys for news services.</p>
                            <div class="mt-3">
                                <small class="text-muted">
                                    News sources available:<br>
                                    <a href="https://newsapi.org/" target="_blank" class="text-decoration-none">NewsAPI.org</a> | 
                                    <a href="https://gnews.io/" target="_blank" class="text-decoration-none">GNews.io</a> | 
                                    <a href="https://mediastack.com/" target="_blank" class="text-decoration-none">Mediastack</a> | 
                                    <a href="https://feeds.bbci.co.uk/news/rss.xml" target="_blank" class="text-decoration-none">RSS Feeds</a>
                                </small>
                            </div>
                        </div>
                    </div>
                `;
                $('#newsInfo').html(newsHTML);
                showNotification('News service unavailable', 'error');
                return;
            }
            
            let newsHTML = `
                <div class="fade-in">
                    <div class="news-header mb-3">
                        <h6>Latest News from ${country.name}</h6>
                        <small class="text-muted">Source: ${data.source || 'News API'}</small>
                    </div>
            `;
            
            if (data.articles && data.articles.length > 0) {
                data.articles.forEach((article, index) => {
                    const publishedDate = new Date(article.publishedAt);
                    const timeAgo = getTimeAgo(publishedDate);
                    const hasImage = article.urlToImage && article.urlToImage !== 'https://via.placeholder.com/400x200?text=News+Image';
                    
                    newsHTML += `
                        <div class="news-item mb-3">
                            <div class="row">
                                ${hasImage ? `
                                <div class="col-3">
                                    <img src="${article.urlToImage}" class="img-fluid rounded news-image" alt="News image">
                                </div>
                                <div class="col-9">
                                ` : '<div class="col-12">'}
                                    <div class="news-content">
                                        <h6 class="news-title">${article.title}</h6>
                                        ${article.description ? `<p class="news-description">${article.description}</p>` : ''}
                                        <div class="news-meta">
                                            <span class="news-source badge bg-secondary me-2">${article.source.name}</span>
                                            <span class="news-time text-muted">${timeAgo}</span>
                                        </div>
                                        <div class="news-actions mt-2">
                                            <a href="${article.url}" target="_blank" class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-external-link-alt me-1"></i>Read More
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                });
            } else {
                newsHTML += `
                    <div class="text-center py-4">
                        <i class="fas fa-newspaper fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No news articles found for ${country.name}</p>
                    </div>
                `;
            }
            
            newsHTML += '</div>';
            $('#newsInfo').html(newsHTML);
        },
        error: function(xhr, status, error) {
            // Show error message when news API fails
            let errorMessage = 'Failed to load news';
            let errorDetails = '';
            
            if (xhr.responseJSON && xhr.responseJSON.error) {
                errorMessage = xhr.responseJSON.error;
                errorDetails = 'Multiple news sources are available including RSS feeds.';
            } else if (status === 'timeout') {
                errorMessage = 'Request timed out';
                errorDetails = 'Please check your internet connection and try again.';
            } else if (status === 'parsererror') {
                errorMessage = 'Invalid response from news service';
                errorDetails = 'The news service returned invalid data.';
            }
            
            const newsHTML = `
                <div class="fade-in">
                    <div class="text-center py-4">
                        <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                        <h6 class="text-warning">${errorMessage}</h6>
                        <p class="text-muted">${errorDetails}</p>
                        <div class="mt-3">
                            <small class="text-muted">
                                To get real news, please configure API keys for:<br>
                                <a href="https://newsapi.org/" target="_blank" class="text-decoration-none">NewsAPI.org</a> | 
                                <a href="https://newsdata.io/" target="_blank" class="text-decoration-none">NewsData.io</a> | 
                                <a href="https://gnews.io/" target="_blank" class="text-decoration-none">GNews.io</a> | 
                                <a href="https://mediastack.com/" target="_blank" class="text-decoration-none">Mediastack</a>
                            </small>
                        </div>
                    </div>
                </div>
            `;
            
            $('#newsInfo').html(newsHTML);
            showNotification('News service unavailable', 'error');
        }
    });
}

// ============================================================
// SAMPLE DATA FUNCTIONS
// ============================================================

// Note: Local fallback data removed - now using GeoNames.org as primary data source
// This ensures all country information comes from the authoritative GeoNames database

function getSampleWeatherData(country) {
    const weatherData = {
        temperature: Math.floor(Math.random() * 30) + 5,
        description: ['Sunny', 'Partly Cloudy', 'Cloudy', 'Rainy'][Math.floor(Math.random() * 4)],
        humidity: Math.floor(Math.random() * 40) + 40,
        wind: (Math.random() * 20 + 5).toFixed(1),
        forecast: {
            morning: { temp: Math.floor(Math.random() * 25) + 5, desc: 'Partly Cloudy' },
            afternoon: { temp: Math.floor(Math.random() * 30) + 10, desc: 'Sunny' },
            evening: { temp: Math.floor(Math.random() * 20) + 5, desc: 'Clear' }
        }
    };
    
    return weatherData;
}

// Cache for country currency data
let countryCurrencyCache = {};

function getCurrencyInfo(country) {
    // Return cached data if available
    if (countryCurrencyCache[country.code]) {
        return countryCurrencyCache[country.code];
    }
    
    // Fallback to static data
    const staticCurrencies = {
        'US': { code: 'USD', rate: 1.0 },
        'GB': { code: 'GBP', rate: 0.79 },
        'CA': { code: 'CAD', rate: 1.35 },
        'AU': { code: 'AUD', rate: 1.52 },
        'DE': { code: 'EUR', rate: 0.85 },
        'FR': { code: 'EUR', rate: 0.85 },
        'IT': { code: 'EUR', rate: 0.85 },
        'ES': { code: 'EUR', rate: 0.85 },
        'JP': { code: 'JPY', rate: 110.0 },
        'CN': { code: 'CNY', rate: 6.45 },
        'IN': { code: 'INR', rate: 74.5 },
        'BR': { code: 'BRL', rate: 5.2 },
        'RU': { code: 'RUB', rate: 73.8 },
        'ZA': { code: 'ZAR', rate: 14.7 },
        'MX': { code: 'MXN', rate: 20.1 }
    };
    
    const fallbackData = staticCurrencies[country.code] || { code: 'USD', rate: 1.0 };
    countryCurrencyCache[country.code] = fallbackData;
    return fallbackData;
}

function getExchangeRate(country) {
    return getCurrencyInfo(country).rate;
}

// Function to load live exchange rates from API
function loadExchangeRateFromAPI(country, callback) {
    if (countryCurrencyCache[country.code]) {
        callback(countryCurrencyCache[country.code]);
        return;
    }
    
    $.ajax({
        url: 'app/Controllers/Api/currency.php',
        method: 'GET',
        data: {
            action: 'country-currency',
            country: country.code
        },
        dataType: 'json',
        timeout: 10000,
        success: function(data) {
            if (data && data.currency_code && data.exchange_rate_to_usd) {
                const currencyInfo = {
                    code: data.currency_code,
                    rate: data.exchange_rate_to_usd,
                    name: data.currency_name,
                    symbol: data.currency_symbol,
                    lastUpdated: data.last_updated,
                    source: data.source
                };
                
                // Cache the data
                countryCurrencyCache[country.code] = currencyInfo;
                callback(currencyInfo);
            } else {
                // Fallback to static data
                callback(getCurrencyInfo(country));
            }
        },
        error: function() {
            // Fallback to static data on error
            callback(getCurrencyInfo(country));
        }
    });
}


// ============================================================
// UTILITY FUNCTIONS
// ============================================================

function showNotification(message, type = 'info') {
    // Create notification element
    const notification = $(`
        <div class="alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show position-fixed" 
             style="top: 80px; right: 20px; z-index: 9999; min-width: 300px;">
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    `);
    
    $('body').append(notification);
    
    // Auto remove after 5 seconds
    setTimeout(() => {
        notification.alert('close');
    }, 5000);
}

// Global variable to store current country border layer
let currentCountryBorder = null;

function updateCountryInfo(country) {
    try {
        console.log('Updating info for:', country.name);
        
        // Note: Border highlighting is handled by highlightCountryBorder() 
        // called from country selection event
        
        // Add sample markers for the country (if function exists)
        if (typeof addSampleMarkers === 'function') {
            addSampleMarkers(country);
        }
    } catch (error) {
        console.error('Error updating country info:', error);
        // Don't show error notification - just log it
        console.log('Continuing despite error');
    }
}

/**
 * Load and display country borders with enhanced styling
 */
function loadCountryBorders(countryCode) {
    try {
        // Remove existing country border if any
        if (currentCountryBorder) {
            map.removeLayer(currentCountryBorder);
            currentCountryBorder = null;
        }
        
        if (!countryCode) {
            return;
        }
        
        // Load country borders from API
        $.ajax({
            url: 'app/Controllers/Api/countries.php?action=borders&code=' + countryCode,
            method: 'GET',
            dataType: 'json',
            success: function(borderData) {
                console.log('Border data loaded for:', countryCode);
            
            if (borderData && borderData.success && borderData.geometry) {
                // Create GeoJSON layer with enhanced styling
                currentCountryBorder = L.geoJSON(borderData, {
                    style: {
                        color: '#ff6b35',           // Deep orange border color
                        weight: 4,                  // Thick border
                        opacity: 0.9,               // High opacity for visibility
                        fillColor: '#ff6b35',       // Fill color
                        fillOpacity: 0.1,           // Light fill opacity
                        dashArray: null,            // Solid line (no dashes)
                        lineCap: 'round',           // Rounded line caps
                        lineJoin: 'round'           // Rounded line joins
                    },
                    onEachFeature: function(feature, layer) {
                        // Add popup with country information
                        if (feature.properties) {
                            const props = feature.properties;
                            const popupContent = `
                                <div class="country-border-popup">
                                    <h5>${props.name || countryCode}</h5>
                                    <p><strong>Code:</strong> ${props.iso_a2 || countryCode}</p>
                                    ${props.capital ? `<p><strong>Capital:</strong> ${props.capital}</p>` : ''}
                                    ${props.population ? `<p><strong>Population:</strong> ${props.population.toLocaleString()}</p>` : ''}
                                </div>
                            `;
                            layer.bindPopup(popupContent);
                        }
                        
                        // Add hover effects
                        layer.on({
                            mouseover: function(e) {
                                const layer = e.target;
                                layer.setStyle({
                                    weight: 6,
                                    opacity: 1.0,
                                    fillOpacity: 0.2
                                });
                            },
                            mouseout: function(e) {
                                const layer = e.target;
                                layer.setStyle({
                                    weight: 4,
                                    opacity: 0.9,
                                    fillOpacity: 0.1
                                });
                            }
                        });
                    }
                }).addTo(map);
                
                // Fit map to country bounds with padding
                const bounds = currentCountryBorder.getBounds();
                map.fitBounds(bounds, {
                    padding: [20, 20],
                    maxZoom: 8
                });
                
                console.log('Country borders displayed successfully');
            } else {
                // Border data not available for this country - this is normal
                console.log('No border data available for:', countryCode);
            }
        },
        error: function(xhr, status, error) {
            // Silently handle error - some countries may not have border data
            console.log('Border data not available for:', countryCode);
        }
    });
    } catch (error) {
        console.log('Error in loadCountryBorders:', error.message);
        // Silently continue - don't show error to user
    }
}

/**
 * Get time ago string from date
 */
function getTimeAgo(date) {
    const now = new Date();
    const diffInSeconds = Math.floor((now - date) / 1000);
    
    if (diffInSeconds < 60) {
        return 'Just now';
    } else if (diffInSeconds < 3600) {
        const minutes = Math.floor(diffInSeconds / 60);
        return `${minutes} minute${minutes > 1 ? 's' : ''} ago`;
    } else if (diffInSeconds < 86400) {
        const hours = Math.floor(diffInSeconds / 3600);
        return `${hours} hour${hours > 1 ? 's' : ''} ago`;
    } else {
        const days = Math.floor(diffInSeconds / 86400);
        return `${days} day${days > 1 ? 's' : ''} ago`;
    }
}

/**
 * Get weather icon class based on OpenWeather icon code
 */
function getWeatherIcon(iconCode) {
    const iconMap = {
        '01d': 'fas fa-sun',           // clear sky day
        '01n': 'fas fa-moon',          // clear sky night
        '02d': 'fas fa-cloud-sun',     // few clouds day
        '02n': 'fas fa-cloud-moon',    // few clouds night
        '03d': 'fas fa-cloud',         // scattered clouds
        '03n': 'fas fa-cloud',
        '04d': 'fas fa-cloud',         // broken clouds
        '04n': 'fas fa-cloud',
        '09d': 'fas fa-cloud-rain',    // shower rain
        '09n': 'fas fa-cloud-rain',
        '10d': 'fas fa-cloud-sun-rain', // rain day
        '10n': 'fas fa-cloud-moon-rain', // rain night
        '11d': 'fas fa-bolt',          // thunderstorm
        '11n': 'fas fa-bolt',
        '13d': 'fas fa-snowflake',     // snow
        '13n': 'fas fa-snowflake',
        '50d': 'fas fa-smog',          // mist
        '50n': 'fas fa-smog'
    };
    
    return iconMap[iconCode] || 'fas fa-cloud';
}

/**
 * Get wind direction from degrees
 */
function getWindDirection(degrees) {
    if (degrees === null || degrees === undefined) return '';
    
    const directions = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 
                       'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
    const index = Math.round(degrees / 22.5) % 16;
    return directions[index];
}

// ============================================================
// RESPONSIVE HANDLING
// ============================================================

$(window).on('resize', function() {
    // Handle responsive adjustments
    if (map) {
        setTimeout(() => {
            map.invalidateSize();
        }, 100);
    }
});

// ============================================================
// ERROR HANDLING
// ============================================================

window.addEventListener('error', function(e) {
    console.error('Global error:', e.error);
    showNotification('An error occurred. Please try again.', 'error');
});
