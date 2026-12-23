<?php

use App\Models\Empleado;
use App\Models\Turno;
use App\Services\RegistroDePases;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Empleados')] class extends Component {
    use WithPagination;

    #[Url]
    public string $buscar = '';

    #[Url]
    public string $turno = '';

    /** @var list<string> */
    public array $seleccion = [];

    public string $turnoNuevo = '';

    public ?int $editando = null;
    public string $numero = '';
    public string $nombre = '';
    public string $turnoId = '';
    public bool $activo = true;

    public ?int $autorizando = null;
    public string $motivo = '';

    public function updated(string $campo): void
    {
        if (in_array($campo, ['buscar', 'turno'], true)) {
            $this->resetPage();
            $this->seleccion = [];
        }
    }

    #[Computed]
    public function empleados()
    {
        $texto = trim($this->buscar);

        return Empleado::query()->with('turno')
            ->when($texto !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('numero', $texto)
                ->orWhere('nombre', 'like', '%'.addcslashes($texto, '%_\\').'%')))
            ->when($this->turno !== '', fn ($q) => $q->where('turno_id', $this->turno))
            ->orderByDesc('activo')->orderBy('nombre')->orderBy('id')
            ->paginate(20);
    }

    #[Computed]
    public function turnos()
    {
        return Turno::query()->orderBy('nombre')->get();
    }

    public function disponibles(Empleado $empleado): int
    {
        $pases = app(RegistroDePases::class);
        $jornada = $empleado->turno->jornada(now())->format('Y-m-d');

        return max(0, $pases->permitidas($empleado, $jornada) - $pases->usadas($empleado, $jornada));
    }

    public function editar(?int $id = null): void
    {
        $this->resetValidation();
        $empleado = $id === null ? new Empleado(['turno_id' => Turno::porDefecto()->id]) : Empleado::findOrFail($id);
        $this->editando = $id;
        $this->numero = (string) $empleado->numero;
        $this->nombre = (string) $empleado->nombre;
        $this->turnoId = (string) $empleado->turno_id;
        $this->activo = $empleado->activo;
        Flux::modal('empleado')->show();
    }

    public function guardar(): void
    {
        $datos = $this->validate([
            'numero' => ['required', 'string', 'max:32', 'unique:empleados,numero,'.($this->editando ?? 'NULL')],
            'nombre' => ['required', 'string', 'max:128'],
            'turnoId' => ['required', 'exists:turnos,id'],
            'activo' => ['boolean'],
        ], attributes: ['numero' => 'número', 'turnoId' => 'turno']);

        Empleado::updateOrCreate(['id' => $this->editando], [
            'numero' => trim($datos['numero']),
            'nombre' => trim($datos['nombre']),
            'turno_id' => $datos['turnoId'],
            'activo' => $datos['activo'],
        ]);

        Flux::modal('empleado')->close();
        Flux::toast(variant: 'success', text: 'Empleado guardado.');
    }

    public function cambiarTurno(): void
    {
        $this->validate([
            'seleccion' => ['required', 'array'],
            'turnoNuevo' => ['required', 'exists:turnos,id'],
        ], attributes: ['seleccion' => 'selección', 'turnoNuevo' => 'turno']);

        $total = Empleado::query()->whereIn('id', $this->seleccion)->update(['turno_id' => $this->turnoNuevo]);
        $this->reset('seleccion', 'turnoNuevo');
        Flux::toast(variant: 'success', text: "Turno cambiado a {$total} empleados.");
    }

    public function pedirAutorizacion(int $id): void
    {
        $this->resetValidation();
        $this->autorizando = Empleado::findOrFail($id)->id;
        $this->motivo = '';
        Flux::modal('autorizar')->show();
    }

    public function autorizar(): void
    {
        $this->validate(['motivo' => ['required', 'string', 'max:255']]);
        $empleado = Empleado::with('turno')->findOrFail($this->autorizando);

        $empleado->autorizaciones()->create([
            'turno_id' => $empleado->turno_id,
            'jornada' => $empleado->turno->jornada(now())->format('Y-m-d'),
            'user_id' => auth()->id(),
            'motivo' => trim($this->motivo),
        ]);

        Flux::modal('autorizar')->close();
        Flux::toast(variant: 'success', text: "Comida extra autorizada para {$empleado->nombre}.");
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <flux:heading size="xl" level="1">Empleados</flux:heading>
        <flux:button wire:click="editar" icon="plus" variant="primary">Agregar empleado</flux:button>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <flux:input label="Buscar" placeholder="Número o nombre" wire:model.live.debounce.400ms="buscar" />
        <flux:select label="Turno" wire:model.live="turno">
            <flux:select.option value="">Todos</flux:select.option>
            @foreach ($this->turnos as $opcion)
                <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($seleccion !== [])
        <form wire:submit="cambiarTurno" class="flex flex-wrap items-end gap-3 rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:select :label="'Cambiar de turno a '.count($seleccion).' seleccionados'" wire:model="turnoNuevo" class="max-w-xs">
                <flux:select.option value="">Elija un turno</flux:select.option>
                @foreach ($this->turnos as $opcion)
                    <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:button type="submit">Cambiar turno</flux:button>
        </form>
    @endif

    @if ($this->empleados->isEmpty())
        <flux:text>No hay empleados. Puede traerlos desde <flux:link :href="route('terminales')" wire:navigate>Terminales</flux:link> o agregarlos aquí.</flux:text>
    @else
        <flux:table :paginate="$this->empleados">
            <flux:table.columns>
                <flux:table.column></flux:table.column>
                <flux:table.column>Número</flux:table.column>
                <flux:table.column>Nombre</flux:table.column>
                <flux:table.column>Turno</flux:table.column>
                <flux:table.column>Comida de este turno</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->empleados as $empleado)
                    <flux:table.row :key="$empleado->id">
                        <flux:table.cell><flux:checkbox wire:model.live="seleccion" :value="(string) $empleado->id" :aria-label="'Seleccionar a '.$empleado->nombre" /></flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $empleado->numero }}</flux:table.cell>
                        <flux:table.cell variant="strong">{{ $empleado->nombre }}</flux:table.cell>
                        <flux:table.cell>{{ $empleado->turno->nombre }}</flux:table.cell>
                        <flux:table.cell>
                            @if (! $empleado->activo)
                                <flux:badge size="sm">Dado de baja</flux:badge>
                            @elseif ($this->disponibles($empleado) > 0)
                                <flux:badge size="sm" color="green">Disponible</flux:badge>
                            @else
                                <flux:badge size="sm" color="amber">Ya comió</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button size="sm" variant="ghost" wire:click="pedirAutorizacion({{ $empleado->id }})" :disabled="! $empleado->activo">Autorizar extra</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="editar({{ $empleado->id }})">Editar</flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal name="empleado" class="w-full max-w-md">
        <form wire:submit="guardar" class="flex flex-col gap-5">
            <flux:heading size="lg">{{ $editando ? 'Editar empleado' : 'Agregar empleado' }}</flux:heading>
            <flux:input label="Número" description="Debe ser igual al número registrado en los terminales." wire:model="numero" />
            <flux:input label="Nombre" wire:model="nombre" />
            <flux:select label="Turno" wire:model="turnoId">
                @foreach ($this->turnos as $opcion)
                    <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:checkbox label="Activo" wire:model="activo" />
            <flux:button type="submit" variant="primary">Guardar empleado</flux:button>
        </form>
    </flux:modal>

    <flux:modal name="autorizar" class="w-full max-w-md">
        <form wire:submit="autorizar" class="flex flex-col gap-5">
            <flux:heading size="lg">Autorizar una comida extra</flux:heading>
            <flux:text>Vale solo para el turno actual del empleado. Queda registrado su usuario como responsable.</flux:text>
            <flux:input label="Motivo" wire:model="motivo" />
            <flux:button type="submit" variant="primary">Autorizar comida extra</flux:button>
        </form>
    </flux:modal>
</div>
