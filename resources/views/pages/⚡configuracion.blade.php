<?php

use App\Models\Comedor;
use App\Models\Turno;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Configuración')] class extends Component {
    public ?int $comedorId = null;
    public string $comedor = '';

    public ?int $turnoId = null;
    public string $turno = '';
    public string $inicio = '';
    public string $fin = '';
    public bool $predeterminado = false;

    #[Computed]
    public function comedores()
    {
        return Comedor::query()->withCount('equipos')->orderBy('nombre')->get();
    }

    #[Computed]
    public function turnos()
    {
        return Turno::query()->withCount('empleados')->orderBy('inicio')->get();
    }

    public function editarComedor(?int $id = null): void
    {
        $this->resetValidation();
        $this->comedorId = $id;
        $this->comedor = $id === null ? '' : Comedor::findOrFail($id)->nombre;
        Flux::modal('comedor')->show();
    }

    public function guardarComedor(): void
    {
        $this->validate(['comedor' => ['required', 'string', 'max:80', 'unique:comedores,nombre,'.($this->comedorId ?? 'NULL')]]);
        Comedor::updateOrCreate(['id' => $this->comedorId], ['nombre' => trim($this->comedor)]);
        Flux::modal('comedor')->close();
        Flux::toast(variant: 'success', text: 'Comedor guardado.');
    }

    public function editarTurno(?int $id = null): void
    {
        $this->resetValidation();
        $turno = $id === null ? new Turno : Turno::findOrFail($id);
        $this->turnoId = $id;
        $this->turno = (string) $turno->nombre;
        $this->inicio = substr((string) $turno->inicio, 0, 5);
        $this->fin = substr((string) $turno->fin, 0, 5);
        $this->predeterminado = (bool) $turno->predeterminado;
        Flux::modal('turno')->show();
    }

    public function guardarTurno(): void
    {
        $datos = $this->validate([
            'turno' => ['required', 'string', 'max:60', 'unique:turnos,nombre,'.($this->turnoId ?? 'NULL')],
            'inicio' => ['required', 'date_format:H:i'],
            'fin' => ['required', 'date_format:H:i', 'different:inicio'],
            'predeterminado' => ['boolean'],
        ], attributes: ['inicio' => 'entrada', 'fin' => 'salida']);

        DB::transaction(function () use ($datos) {
            if ($datos['predeterminado']) {
                Turno::query()->update(['predeterminado' => false]);
            }

            Turno::updateOrCreate(['id' => $this->turnoId], [
                'nombre' => trim($datos['turno']),
                'inicio' => $datos['inicio'],
                'fin' => $datos['fin'],
                'predeterminado' => $datos['predeterminado'],
            ]);
        });

        Flux::modal('turno')->close();
        Flux::toast(variant: 'success', text: 'Turno guardado.');
    }
}; ?>

<div class="mx-auto flex w-full max-w-4xl flex-col gap-10">
    <flux:heading size="xl" level="1">Configuración</flux:heading>

    <section>
        <div class="flex items-center justify-between gap-4">
            <flux:heading size="lg" level="2">Comedores</flux:heading>
            <flux:button size="sm" icon="plus" wire:click="editarComedor">Agregar comedor</flux:button>
        </div>
        @if ($this->comedores->isEmpty())
            <flux:text class="mt-3">Agregue el primer comedor para poder conectar su terminal.</flux:text>
        @else
            <flux:table class="mt-3">
                <flux:table.columns>
                    <flux:table.column>Nombre</flux:table.column>
                    <flux:table.column align="end">Terminales</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->comedores as $fila)
                        <flux:table.row :key="$fila->id">
                            <flux:table.cell variant="strong">{{ $fila->nombre }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $fila->equipos_count }}</flux:table.cell>
                            <flux:table.cell align="end"><flux:button size="sm" variant="ghost" wire:click="editarComedor({{ $fila->id }})">Editar</flux:button></flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </section>

    <section>
        <div class="flex items-center justify-between gap-4">
            <flux:heading size="lg" level="2">Turnos</flux:heading>
            <flux:button size="sm" icon="plus" wire:click="editarTurno">Agregar turno</flux:button>
        </div>
        <flux:text class="mt-1">Cada empleado tiene derecho a una comida por turno, en cualquier comedor. Si el turno cruza la medianoche, la comida cuenta para el día en que entró.</flux:text>
        <flux:table class="mt-3">
            <flux:table.columns>
                <flux:table.column>Nombre</flux:table.column>
                <flux:table.column>Horario</flux:table.column>
                <flux:table.column align="end">Empleados</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->turnos as $fila)
                    <flux:table.row :key="$fila->id">
                        <flux:table.cell variant="strong">{{ $fila->nombre }} @if ($fila->predeterminado)<flux:badge size="sm">Para empleados nuevos</flux:badge>@endif</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ substr($fila->inicio, 0, 5) }} a {{ substr($fila->fin, 0, 5) }}{{ $fila->fin < $fila->inicio ? ' del día siguiente' : '' }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $fila->empleados_count }}</flux:table.cell>
                        <flux:table.cell align="end"><flux:button size="sm" variant="ghost" wire:click="editarTurno({{ $fila->id }})">Editar</flux:button></flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </section>

    <flux:modal name="comedor" class="w-full max-w-md">
        <form wire:submit="guardarComedor" class="flex flex-col gap-5">
            <flux:heading size="lg">{{ $comedorId ? 'Editar comedor' : 'Agregar comedor' }}</flux:heading>
            <flux:input label="Nombre" wire:model="comedor" />
            <flux:button type="submit" variant="primary">Guardar comedor</flux:button>
        </form>
    </flux:modal>

    <flux:modal name="turno" class="w-full max-w-md">
        <form wire:submit="guardarTurno" class="flex flex-col gap-5">
            <flux:heading size="lg">{{ $turnoId ? 'Editar turno' : 'Agregar turno' }}</flux:heading>
            <flux:input label="Nombre" wire:model="turno" />
            <div class="grid grid-cols-2 gap-4">
                <flux:input label="Entrada" type="time" wire:model="inicio" />
                <flux:input label="Salida" type="time" wire:model="fin" />
            </div>
            <flux:checkbox label="Asignar a los empleados nuevos" wire:model="predeterminado" />
            <flux:button type="submit" variant="primary">Guardar turno</flux:button>
        </form>
    </flux:modal>
</div>
