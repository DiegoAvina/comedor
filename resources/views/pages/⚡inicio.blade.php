<?php

use App\Enums\Resultado;
use App\Models\Comedor;
use App\Models\Empleado;
use App\Models\Equipo;
use App\Models\Evento;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Inicio')] class extends Component {
    private function hoy(): CarbonImmutable
    {
        return CarbonImmutable::now(config('comedor.zona'))->startOfDay()->utc();
    }

    #[Computed]
    public function comedores()
    {
        return Comedor::query()
            ->withCount([
                'eventos as comidas' => fn ($q) => $q->where('ocurrido_en', '>=', $this->hoy())->where('resultado', Resultado::Consumo),
                'eventos as rechazos' => fn ($q) => $q->where('ocurrido_en', '>=', $this->hoy())->whereIn('resultado', Resultado::rechazos()),
            ])
            ->withMax('eventos as ultimo_pase', 'ocurrido_en')
            ->orderBy('nombre')
            ->get();
    }

    #[Computed]
    public function reincidentes()
    {
        return Evento::query()
            ->selectRaw('empleado_id, count(*) as intentos, max(ocurrido_en) as ultimo')
            ->where('resultado', Resultado::Repetido)
            ->where('ocurrido_en', '>=', now()->subDays(30))
            ->groupBy('empleado_id')
            ->orderByDesc('intentos')
            ->limit(8)
            ->with('empleado')
            ->get();
    }

    #[Computed]
    public function equipos()
    {
        return Equipo::query()->orderBy('nombre')->get();
    }

    #[Computed]
    public function empleados(): int
    {
        return Empleado::query()->where('activo', true)->count();
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-8" wire:poll.30s>
    <header class="relative isolate overflow-hidden rounded-2xl p-6 text-white sm:p-10">
        <img src="/brand/nave.webp" alt="" class="absolute inset-0 -z-20 size-full object-cover">
        <div class="absolute inset-0 -z-10 bg-linear-to-r from-estral-ink/95 via-estral-blue-dark/85 to-estral-blue/40"></div>

        <p class="text-xs uppercase tracking-[0.35em] text-white/80">{{ now(config('comedor.zona'))->locale('es')->isoFormat('dddd D [de] MMMM') }}</p>
        <h1 class="mt-2 text-2xl sm:text-3xl">Hoy en los comedores</h1>
        <p class="mt-4 font-display text-8xl leading-none tabular-nums sm:text-9xl">{{ number_format($this->comedores->sum('comidas')) }}</p>
        <p class="mt-3 border-s-4 border-estral-orange ps-3 font-display uppercase tracking-widest">Comidas registradas</p>
    </header>

    @if ($this->equipos->isEmpty())
        <flux:callout icon="signal" heading="Falta conectar el primer terminal">
            <flux:callout.text>
                Cree los comedores en <flux:callout.link :href="route('configuracion')" wire:navigate>Configuración</flux:callout.link>
                y después agregue sus <flux:callout.link :href="route('terminales')" wire:navigate>terminales</flux:callout.link>.
            </flux:callout.text>
        </flux:callout>
    @endif

    @foreach ($this->equipos as $equipo)
        @if ($equipo->error || $equipo->aviso)
            <flux:callout :variant="$equipo->error ? 'danger' : 'warning'" icon="exclamation-triangle" :heading="$equipo->nombre">
                <flux:callout.text>{{ $equipo->error ?? $equipo->aviso }}</flux:callout.text>
            </flux:callout>
        @endif
    @endforeach

    <dl class="grid gap-4 sm:grid-cols-2">
        @foreach ([
            ['Intentos rechazados', $this->comedores->sum('rechazos'), 'border-estral-orange', $this->comedores->sum('rechazos') ? 'text-estral-orange-dark dark:text-estral-orange' : ''],
            ['Empleados activos', $this->empleados, 'border-estral-blue', ''],
        ] as [$nombre, $valor, $borde, $color])
            <div class="rounded-xl border-s-8 {{ $borde }} bg-white p-6 shadow-sm dark:bg-zinc-800">
                <dt class="font-display text-xs uppercase tracking-widest text-zinc-600 dark:text-zinc-300">{{ $nombre }}</dt>
                <dd class="mt-2 font-display text-5xl tabular-nums {{ $color }}">{{ number_format($valor) }}</dd>
            </div>
        @endforeach
    </dl>

    <section>
        <flux:heading size="lg" level="2">Por comedor</flux:heading>
        @if ($this->comedores->isEmpty())
            <flux:text class="mt-3">Todavía no hay comedores.</flux:text>
        @else
            <flux:table class="mt-3">
                <flux:table.columns>
                    <flux:table.column>Comedor</flux:table.column>
                    <flux:table.column align="end">Comidas</flux:table.column>
                    <flux:table.column align="end">Rechazos</flux:table.column>
                    <flux:table.column>Último pase</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->comedores as $comedor)
                        <flux:table.row :key="$comedor->id">
                            <flux:table.cell variant="strong">{{ $comedor->nombre }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $comedor->comidas }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $comedor->rechazos }}</flux:table.cell>
                            <flux:table.cell>{{ $comedor->ultimo_pase ? \Carbon\CarbonImmutable::parse($comedor->ultimo_pase, 'UTC')->setTimezone(config('comedor.zona'))->format('d/m/Y H:i') : 'Sin pases' }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="ghost" icon="computer-desktop" :href="route('pantalla', $comedor)" target="_blank">Abrir pantalla</flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </section>

    <section>
        <flux:heading size="lg" level="2">Quién intenta comer más de una vez</flux:heading>
        <flux:text class="mt-1">Últimos 30 días.</flux:text>
        @if ($this->reincidentes->isEmpty())
            <flux:text class="mt-3">No hay intentos repetidos.</flux:text>
        @else
            <flux:table class="mt-3">
                <flux:table.columns>
                    <flux:table.column>Empleado</flux:table.column>
                    <flux:table.column align="end">Intentos</flux:table.column>
                    <flux:table.column>Último</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->reincidentes as $fila)
                        <flux:table.row :key="$fila->empleado_id">
                            <flux:table.cell variant="strong">
                                <flux:link :href="route('pases', ['buscar' => $fila->empleado->numero, 'desde' => now(config('comedor.zona'))->subDays(30)->format('Y-m-d')])" wire:navigate variant="ghost">{{ $fila->empleado->numero }} · {{ $fila->empleado->nombre }}</flux:link>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $fila->intentos }}</flux:table.cell>
                            <flux:table.cell>{{ \Carbon\CarbonImmutable::parse($fila->ultimo, 'UTC')->setTimezone(config('comedor.zona'))->format('d/m/Y H:i') }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </section>
</div>
