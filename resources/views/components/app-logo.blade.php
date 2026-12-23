@props([
    'sidebar' => false,
])

<a {{ $attributes->class('flex flex-col gap-1.5 px-1') }}>
    <img src="/brand/logo-blanco.png" alt="Estral" class="h-8 w-auto self-start">
    <span class="font-display text-[0.65rem] uppercase tracking-[0.3em] text-white/70">Control de comedor</span>
</a>
