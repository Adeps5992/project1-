<?php
?><!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gazetteer</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
        referrerpolicy="no-referrer">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet-easybutton@2/src/easy-button.css">
    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/leaflet.extra-markers@1.2.1/dist/css/leaflet.extra-markers.min.css">
    <link rel="stylesheet" href="assets/css/styles.css">
</head>

<body class="bg-dark">
    <div id="loader"
        class="position-fixed top-0 start-0 w-100 h-100 d-flex flex-column justify-content-center align-items-center bg-dark text-white">
        <div class="spinner-border text-info mb-3" role="status"></div>
        <p class="lead mb-0">Loading Gazetteer...</p>
    </div>

    <nav class="navbar navbar-expand-lg navbar-dark transparent-nav px-3">
        <div class="container-fluid flex-column flex-lg-row align-items-center justify-content-center gap-3">
            <a class="navbar-brand fw-semibold text-uppercase" href="#">Gazetteer</a>
            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-center">
                <select id="countrySelect" class="form-select form-select-sm w-auto"></select>
            </div>
        </div>
    </nav>

    <main class="position-relative">
        <div id="map"></div>
    </main>

    <div class="modal fade" id="countryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-fullscreen-md-down">
            <div class="modal-content">
                <div class="modal-header">
                    <h1 class="modal-title fs-4" id="countryModalLabel">Country overview</h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="countryDetails" class="row g-4"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="newsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-lg modal-fullscreen-md-down">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h1 class="modal-title fs-4">Today's Headlines</h1>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="newsList" class="list-group"></div>
                    <div id="newsPagination" class="d-flex justify-content-between align-items-center mt-3">
                        <button id="prevNewsBtn" class="btn btn-outline-secondary btn-sm" disabled>Previous</button>
                        <button id="nextNewsBtn" class="btn btn-outline-primary btn-sm" disabled>Next</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
    <script
        src="https://cdn.jsdelivr.net/npm/leaflet.extra-markers@1.2.1/dist/js/leaflet.extra-markers.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/leaflet-easybutton@2/src/easy-button.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios@1.7.2/dist/axios.min.js"></script>
    <script src="assets/js/main.js"></script>
</body>

</html>