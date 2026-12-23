<?php

use App\Models\Comedor;
use App\Models\Equipo;
use App\Services\Hikvision\HikvisionException;
use App\Services\Hikvision\Sincronizador;
use App\Services\Hikvision\Terminal;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Terminales')] class extends Component {
    public string $comedorId = '';
    public string $nombre = '';
    public string $host = '';
    public string $usuario = 'admin';
    public string $clave = '';

    /** @var list<string> */
    public array $avisos = [];

    #[Computed]
    public function equipos()
    {
        return Equipo::query()->with('comedor')->orderBy('nombre')->get();
    }

    #[Computed]
    public function comedores()
    {
        return Comedor::query()->where('activo', true)->orderBy('nombre')->get();
    }

    public function agregar(): void
    {
        $datos = $this->validate([
            'comedorId' => ['required', 'exists:comedores,id'],
            'nombre' => ['required', 'string', 'max:80'],
            'host' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9.\-]+(:\d{1,5})?$/'],
            'usuario' => ['required', 'string', 'max:64'],
            'clave' => ['required', 'string', 'max:128'],
        ], attributes: ['comedorId' => 'comedor', 'host' => 'dirección IP', 'clave' => 'contraseña']);

        try {
            $info = (new Terminal($datos['host'], $datos['usuario'], $datos['clave']))->info();
        } catch (HikvisionException $e) {
            $this->addError('host', $e->getMessage());

            return;
        } finally {
            $this->clave = ''; // No se deja en el navegador.
        }

        // La serie identifica al equipo: si solo cambió de IP o contraseña, se actualiza el mismo registro.
        $equipo = Equipo::query()->firstOrNew(['serie' => $info['serie']]);
        $equipo->contar_desde ??= now();
        $equipo->fill([
            'comedor_id' => $datos['comedorId'],
            'nombre' => $datos['nombre'],
            'host' => $datos['host'],
            'usuario' => $datos['usuario'],
            'clave' => $datos['clave'],
            'modelo' => $info['modelo'],
            'firmware' => $info['firmware'],
            'activo' => true,
            'error' => null,
        ])->save();

        $this->reset('comedorId', 'nombre', 'host');
        Flux::modal('terminal')->close();
        Flux::toast(variant: 'success', text: "Terminal conectado: {$info['modelo']}.");
    }

    public function alternar(int $id): void
    {
        $equipo = Equipo::findOrFail($id);
        $equipo->update(['activo' => ! $equipo->activo]);
    }

    public function sincronizar(int $id, Sincronizador $sincronizador): void
    {
        $this->intentar(fn () => $sincronizador->eventos(Equipo::findOrFail($id)).' pases nuevos.');
    }

    public function traerPersonas(int $id, Sincronizador $sincronizador): void
    {
        $this->intentar(function () use ($id, $sincronizador) {
            $resultado = $sincronizador->personas(Equipo::findOrFail($id));
            $this->avisos = $resultado['avisos'];

            return "{$resultado['nuevas']} empleados nuevos.";
        });
    }

    private function intentar(callable $accion): void
    {
        try {
            Flux::toast(variant: 'success', text: $accion());
        } catch (HikvisionException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Terminales</flux:heading>
            <flux:text class="mt-1">El panel solo lee de los terminales; no cambia su configuración.</flux:text>
        </div>
        <flux:modal.trigger name="terminal">
            <flux:button icon="plus" variant="primary" :disabled="$this->comedores->isEmpty()">Conectar terminal</flux:button>
        </flux:modal.trigger>
    </div>

    @if ($this->comedores->isEmpty())
        <flux:callout icon="building-storefront" heading="Primero cree un comedor">
            <flux:callout.text>Cada terminal pertenece a un comedor. Créelo en <flux:callout.link :href="route('configuracion')" wire:navigate>Configuración</flux:callout.link>.</flux:callout.text>
        </flux:callout>
    @endif

    @if ($avisos !== [])
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Nombres que no coinciden">
            <flux:callout.text>@foreach ($avisos as $aviso)<p>{{ $aviso }}</p>@endforeach</flux:callout.text>
        </flux:callout>
    @endif

    @foreach ($this->equipos as $equipo)
        <article wire:key="equipo-{{ $equipo->id }}" class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <flux:heading size="lg" level="2">{{ $equipo->nombre }}</flux:heading>
                    <flux:text class="mt-1">{{ $equipo->comedor->nombre }} · {{ $equipo->host }}</flux:text>
                    <flux:text>{{ $equipo->modelo }} · {{ $equipo->firmware }}</flux:text>
                    <flux:text>Última consulta: {{ $equipo->sincronizado_en?->setTimezone(config('comedor.zona'))->format('d/m/Y H:i') ?? 'todavía no' }}</flux:text>
                </div>
                <flux:badge :color="! $equipo->activo ? 'zinc' : ($equipo->error ? 'red' : 'green')">{{ ! $equipo->activo ? 'Inactivo' : ($equipo->error ? 'Con error' : 'Activo') }}</flux:badge>
            </div>

            @if ($equipo->error || $equipo->aviso)
                <flux:callout class="mt-4" :variant="$equipo->error ? 'danger' : 'warning'" icon="exclamation-triangle">
                    <flux:callout.text>{{ $equipo->error ?? $equipo->aviso }}</flux:callout.text>
                </flux:callout>
            @endif

            <div class="mt-4 flex flex-wrap gap-2">
                <flux:button size="sm" wire:click="sincronizar({{ $equipo->id }})" :disabled="! $equipo->activo">Consultar pases</flux:button>
                <flux:button size="sm" wire:click="traerPersonas({{ $equipo->id }})" :disabled="! $equipo->activo">Traer empleados</flux:button>
                <flux:button size="sm" variant="ghost" wire:click="alternar({{ $equipo->id }})">{{ $equipo->activo ? 'Desactivar' : 'Activar' }}</flux:button>
            </div>
        </article>
    @endforeach

    <flux:modal name="terminal" class="w-full max-w-md">
        <form wire:submit="agregar" class="flex flex-col gap-5">
            <flux:heading size="lg">Conectar terminal</flux:heading>
            <flux:select label="Comedor" wire:model="comedorId">
                <flux:select.option value="">Elija un comedor</flux:select.option>
                @foreach ($this->comedores as $opcion)
                    <flux:select.option :value="$opcion->id">{{ $opcion->nombre }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input label="Nombre" placeholder="Entrada comedor 1" wire:model="nombre" />
            <flux:input label="Dirección IP" placeholder="192.168.3.151" wire:model="host" />
            <flux:input label="Usuario del terminal" wire:model="usuario" autocomplete="off" />
            <flux:input label="Contraseña del terminal" type="password" wire:model="clave" autocomplete="new-password" description="Se guarda cifrada." />
            <flux:text>Contarán los pases a partir de este momento; los anteriores no se toman como comidas.</flux:text>
            <flux:button type="submit" variant="primary">Conectar terminal</flux:button>
        </form>
    </flux:modal>
</div>
