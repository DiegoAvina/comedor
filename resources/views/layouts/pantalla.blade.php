<!DOCTYPE html>
<html lang="es">
    <head>
        @include('partials.head')
    </head>
    <body class="bg-zinc-900 antialiased">
        {{ $slot }}
        @fluxScripts
    </body>
</html>
