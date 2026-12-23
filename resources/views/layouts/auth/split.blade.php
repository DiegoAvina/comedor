<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-estral-paper antialiased dark:bg-estral-ink">
        <div class="grid min-h-svh lg:grid-cols-[1.5fr_1fr]">
            <aside class="relative isolate hidden flex-col justify-between overflow-hidden p-12 text-white lg:flex">
                <img src="/brand/nave.webp" alt="" class="absolute inset-0 -z-20 size-full object-cover">
                <div class="absolute inset-0 -z-10 bg-linear-to-t from-estral-ink/95 via-estral-ink/55 to-estral-blue/60"></div>

                <img src="/brand/logo-blanco.png" alt="Estral" class="h-11 w-auto self-start">

                <div>
                    <p class="text-sm uppercase tracking-[0.45em] text-white/80">Comprometidos con la innovación desde</p>
                    <p class="font-display text-[clamp(6rem,14vw,15rem)] leading-none">1980</p>
                    <span class="mt-4 block h-1.5 w-24 bg-estral-orange"></span>
                    <p class="mt-4 font-display text-2xl uppercase">Control de comedor</p>
                </div>
            </aside>

            <main class="flex flex-col items-center justify-center border-t-8 border-estral-orange p-6 md:p-10 lg:border-s-8 lg:border-t-0">
                <div class="flex w-full max-w-sm flex-col gap-8">
                    <div class="flex justify-center lg:hidden">
                        <img src="/brand/logo-azul.png" alt="Estral" class="h-12 w-auto dark:hidden">
                        <img src="/brand/logo-blanco.png" alt="Estral" class="hidden h-12 w-auto dark:block">
                    </div>
                    {{ $slot }}
                </div>
            </main>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
