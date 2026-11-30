<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="casin-user-id" content="{{ Auth::id() ?? '' }}">
    <title>Daftar Stasiun Terdekat - CasIn.id</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="stations-page">
    @include('partials.site-header', ['activeNav' => 'stations', 'headerClass' => 'stations-header'])

    <main class="stations-main">
        @include('partials.station-catalog', [
            'showIntro' => false,
            'formAction' => route('stations.index'),
        ])
    </main>

    @include('partials.vehicle-modal')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin="" defer></script>
</body>
</html>
