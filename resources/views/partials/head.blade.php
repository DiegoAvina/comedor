<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/brand/isotipo.png" type="image/png">
<link rel="apple-touch-icon" href="/brand/isotipo.png">
<meta name="theme-color" content="#2b499e">

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
