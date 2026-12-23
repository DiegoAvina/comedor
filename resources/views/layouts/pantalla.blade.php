<!DOCTYPE html>
<html lang="es">
    <head>
        @include('partials.head')
    </head>
    <body class="bg-estral-ink antialiased">
        {{ $slot }}
        @fluxScripts
    </body>
</html>
