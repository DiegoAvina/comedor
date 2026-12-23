<?php

namespace Tests\Feature\Comedor;

use App\Models\Empleado;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

class ImportarEmpleadosTest extends ComedorTestCase
{
    public function test_muestra_el_resumen_y_solo_guarda_al_confirmar(): void
    {
        $this->actingAs(User::factory()->create());
        $nocturno = $this->nocturno();
        $this->empleado('15', $nocturno);

        $csv = mb_convert_encoding(
            "\"Número\",\"Nombre\",\"Gafete\"\r\n\"15\",\"Peña, José\",\"\"\r\n\"16\",\"Ruiz, Ana\",\"0692501082\"\r\n\"16\",\"Otra\",\"1\"\r\n",
            'Windows-1252',
            'UTF-8',
        );

        $pagina = Livewire::test('pages::empleados')
            ->set('archivo', UploadedFile::fake()->createWithContent('lista.csv', $csv))
            ->assertHasNoErrors()
            ->assertSee('está repetido');

        $this->assertSame(1, Empleado::count());

        $pagina->call('importar')->assertHasNoErrors();

        $this->assertSame(2, Empleado::count());
        $anterior = Empleado::where('numero', '15')->firstOrFail();
        $this->assertSame('Peña, José', $anterior->nombre);
        $this->assertSame($nocturno->id, $anterior->turno_id);
        $nuevo = Empleado::where('numero', '16')->firstOrFail();
        $this->assertSame('0692501082', $nuevo->gafete);
        $this->assertSame($this->diurno->id, $nuevo->turno_id);
    }

    public function test_rechaza_un_archivo_sin_las_columnas_necesarias(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::empleados')
            ->set('archivo', UploadedFile::fake()->createWithContent('lista.csv', "a,b\n1,2\n"))
            ->assertSee('debe tener las columnas');

        $this->assertSame(0, Empleado::count());
    }
}
