<?php

use App\Enums\Resultado;
use App\Models\Comedor;
use App\Models\Evento;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Pantalla del comedor')] #[Layout('layouts::pantalla')] class extends Component {
    public Comedor $comedor;

    #[Locked]
    public int $ultimoId = 0;

    public function mount(): void
    {
        $this->ultimoId = (int) $this->consulta()->max('id');
    }

    private function consulta()
    {
        return Evento::query()
            ->where('comedor_id', $this->comedor->id)
            ->where('resultado', '!=', Resultado::LecturaDoble);
    }

    #[Computed]
    public function pases()
    {
        return $this->consulta()->with('empleado')->latest('ocurrido_en')->latest('id')->limit(7)->get();
    }

    /** Acaba de llegar y no es un pase viejo recuperado; tolera unos minutos de desfase del reloj del terminal. */
    public function esReciente(?Evento $pase): bool
    {
        return $pase !== null
            && $pase->created_at->isAfter(now()->subSeconds(20))
            && $pase->ocurrido_en->isAfter(now()->subMinutes(5));
    }

    public function actualizar(): void
    {
        // Solo suenan los pases recientes: lo que llega tarde por un corte no debe sonar.
        $nuevos = $this->consulta()->where('id', '>', $this->ultimoId)->get();
        $this->ultimoId = max($this->ultimoId, (int) $nuevos->max('id'));

        if ($nuevos->contains(fn (Evento $e) => $e->resultado->esRechazo() && $this->esReciente($e))) {
            $this->dispatch('rechazo');
        }
    }
}; ?>

@php
    $actual = $this->pases->first();
    $reciente = $this->esReciente($actual);
    $rechazo = $reciente && $actual->resultado->esRechazo();
    $fondo = ! $reciente ? 'bg-estral-ink' : ($rechazo ? 'bg-red-700' : 'bg-green-700');
@endphp

<main
    wire:poll.2s="actualizar"
    x-data="{
        audio: null,
        activar() { this.audio = new AudioContext(); this.sonar(1) },
        sonar(veces) {
            if (! this.audio) return
            for (let i = 0; i < veces; i++) {
                const tono = this.audio.createOscillator(), volumen = this.audio.createGain(), t = this.audio.currentTime + i * 0.35
                tono.type = 'square'
                tono.frequency.value = 880
                volumen.gain.value = 0.25
                tono.connect(volumen).connect(this.audio.destination)
                tono.start(t)
                tono.stop(t + 0.22)
            }
        },
    }"
    x-on:rechazo.window="sonar(4)"
    class="relative isolate flex min-h-screen flex-col gap-8 border-t-8 border-estral-orange p-6 text-white sm:p-10 {{ $fondo }}"
>
    @if (! $reciente)
        <img src="/brand/nave.webp" alt="" class="absolute inset-0 -z-20 size-full object-cover">
        <div class="absolute inset-0 -z-10 bg-linear-to-t from-estral-ink via-estral-ink/80 to-estral-blue/70"></div>
    @endif

    <header class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-6">
            <img src="/brand/logo-blanco.png" alt="Estral" class="h-10 w-auto">
            <h1 class="border-s border-white/40 ps-6 text-xl">{{ $comedor->nombre }}</h1>
        </div>
        <button type="button" x-show="! audio" x-on:click="activar()" class="rounded-lg bg-estral-orange-dark px-5 py-3 font-display uppercase tracking-wider text-white">Activar sonido</button>
        <span x-show="audio" x-cloak>Sonido activado</span>
    </header>

    <section class="flex flex-1 flex-col items-center justify-center gap-4 text-center" aria-live="assertive">
        @if ($reciente)
            <p class="font-display text-5xl uppercase text-balance sm:text-8xl">{{ $rechazo ? $actual->resultado->etiqueta() : 'Buen provecho' }}</p>
            <p class="text-2xl sm:text-4xl">{{ $actual->empleado->nombre }}</p>
        @else
            <p class="font-display text-5xl uppercase sm:text-8xl">Listo para checar</p>
        @endif
    </section>

    <ol class="grid gap-2 text-lg">
        @foreach ($this->pases->skip($reciente ? 1 : 0)->take(5) as $pase)
            <li wire:key="pase-{{ $pase->id }}" class="flex flex-wrap justify-between gap-x-6 border-t border-white/25 pt-2">
                <span>{{ $pase->ocurrido_en->setTimezone(config('comedor.zona'))->format('H:i') }} · {{ $pase->empleado->nombre }}</span>
                <span class="{{ $pase->resultado->esRechazo() ? 'font-semibold' : '' }}">{{ $pase->resultado->etiqueta() }}</span>
            </li>
        @endforeach
    </ol>
</main>
