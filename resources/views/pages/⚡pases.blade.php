<?php

use App\Enums\Resultado;
use App\Models\Comedor;
use App\Models\Evento;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Pases')] class extends Component {
    use WithPagination;

    #[Url]
    public string $desde = '';

    #[Url]
    public string $hasta = '';

    #[Url]
    public string $comedor = '';

    #[Url]
    public string $ver = 'todos';

    #[Url]
    public string $buscar = '';

    public function mount(): void
    {
        $hoy = now(config('comedor.zona'))->format('Y-m-d');
        $this->desde = $this->dia($this->desde) ? $this->desde : $hoy;
        $this->hasta = $this->dia($this->hasta) ? $this->hasta : $hoy;
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    private function dia(string $fecha): ?CarbonImmutable
    {
        return CarbonImmutable::canBeCreatedFromFormat($fecha, 'Y-m-d')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $fecha, config('comedor.zona'))
            : null;
    }

    private function consulta(): Builder
    {
        $hoy = CarbonImmutable::now(config('comedor.zona'))->startOfDay();
        $desde = $this->dia($this->desde) ?? $hoy;
        $hasta = $this->dia($this->hasta) ?? $hoy;

        return Evento::query()
            ->with(['empleado', 'comedor', 'consumo.turno'])
            ->where('ocurrido_en', '>=', $desde->utc())
            ->where('ocurrido_en', '<', $hasta->addDay()->utc())
            ->when($this->comedor !== '', fn ($q) => $q->where('comedor_id', $this->comedor))
            ->whereIn('resultado', match ($this->ver) {
                'comidas' => [Resultado::Consumo],
                'rechazos' => Resultado::rechazos(),
                default => [Resultado::Consumo, ...Resultado::rechazos()],
            })
            ->when(trim($this->buscar) !== '', fn ($q) => $q->whereHas('empleado', fn ($e) => $e
                ->where('numero', trim($this->buscar))
                ->orWhere('nombre', 'like', '%'.addcslashes(trim($this->buscar), '%_\\').'%')))
            ->orderByDesc('ocurrido_en')
            ->orderByDesc('id');
    }

    #[Computed]
    public function pases()
    {
        return $this->consulta()->paginate(25);
    }

    #[Computed]
    public function comedores()
    {
        return Comedor::query()->orderBy('nombre')->get();
    }

    public function exportar()
    {
        $consulta = $this->consulta();

        return response()->streamDownload(function () use ($consulta) {
            $archivo = fopen('php://output', 'w');
            fwrite($archivo, "\xEF\xBB\xBF"); // Para que Excel muestre bien los acentos.
            fputcsv($archivo, ['Fecha', 'Hora', 'Número', 'Nombre', 'Comedor', 'Método', 'Resultado', 'Turno', 'Jornada'], escape: '');

            foreach ($consulta->lazy(500) as $pase) {
                $momento = $pase->ocurrido_en->setTimezone(config('comedor.zona'));
                fputcsv($archivo, array_map(
                    // Un texto que empieza con estos signos se ejecutaría como fórmula en Excel.
                    fn ($valor) => preg_match('/^[=+\-@\t\r]/', (string) $valor) ? "'{$valor}" : $valor,
                    [
                        $momento->format('d/m/Y'), $momento->format('H:i:s'), $pase->empleado->numero, $pase->empleado->nombre,
                        $pase->comedor->nombre, $pase->metodo(), $pase->resultado->etiqueta(),
                        $pase->consumo?->turno->nombre, $pase->consumo?->jornada->format('d/m/Y'),
                    ],
                ), escape: '');
            }

            fclose($archivo);
        }, "pases-{$this->desde}-a-{$this->hasta}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <flux:heading size="xl" level="1">Pases</flux:heading>
        <flux:button wire:click="exportar" icon="arrow-down-tray">Descargar para Excel</flux:button>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <flux:input type="date" label="Desde" wire:model.live="desde" />
        <flux:input type="date" label="Hasta" wire:model.live="hasta" />
        <flux:select label="Comedor" wire:model.live="comedor">
            <flux:select.option value="">Todos</flux:select.option>
            @foreach ($this->comedores as $opcion)
                <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select label="Mostrar" wire:model.live="ver">
            <flux:select.option value="todos">Comidas y rechazos</flux:select.option>
            <flux:select.option value="comidas">Solo comidas</flux:select.option>
            <flux:select.option value="rechazos">Solo rechazos</flux:select.option>
        </flux:select>
        <flux:input label="Empleado" placeholder="Número o nombre" wire:model.live.debounce.400ms="buscar" />
    </div>

    @if ($this->pases->isEmpty())
        <flux:text>No hay pases con estos filtros.</flux:text>
    @else
        <flux:table :paginate="$this->pases">
            <flux:table.columns>
                <flux:table.column>Fecha</flux:table.column>
                <flux:table.column>Empleado</flux:table.column>
                <flux:table.column>Comedor</flux:table.column>
                <flux:table.column>Método</flux:table.column>
                <flux:table.column>Resultado</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->pases as $pase)
                    <flux:table.row :key="$pase->id">
                        <flux:table.cell class="tabular-nums">{{ $pase->ocurrido_en->setTimezone(config('comedor.zona'))->format('d/m/Y H:i') }}</flux:table.cell>
                        <flux:table.cell variant="strong">{{ $pase->empleado->numero }} · {{ $pase->empleado->nombre }}</flux:table.cell>
                        <flux:table.cell>{{ $pase->comedor->nombre }}</flux:table.cell>
                        <flux:table.cell>{{ $pase->metodo() }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$pase->resultado->esRechazo() ? 'red' : 'green'">{{ $pase->resultado->etiqueta() }}</flux:badge>
                            @if ($pase->consumo && $pase->consumo->numero > 1)
                                <flux:badge size="sm" color="amber">Extra autorizada</flux:badge>
                            @endif
                            @if ($pase->consumo?->fuera_de_horario)
                                <flux:badge size="sm">Fuera de su horario</flux:badge>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</div>
