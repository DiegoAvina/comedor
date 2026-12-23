<?php

namespace Tests\Feature\Comedor;

use App\Models\Empleado;
use App\Models\User;
use App\Services\Hikvision\Enrolador;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class EnrolarTest extends ComedorTestCase
{
    public function test_el_gafete_se_convierte_al_numero_que_lee_el_terminal(): void
    {
        $empleado = $this->empleado();

        $empleado->gafete = '1682186093';
        $this->assertSame('1830765668', $empleado->tarjeta());
        $empleado->gafete = '692501082';
        $this->assertSame('1522157097', $empleado->tarjeta());
        $empleado->gafete = '17';
        $this->assertNull($empleado->tarjeta());
    }

    public function test_al_agregar_un_empleado_se_puede_dar_de_alta_en_el_terminal(): void
    {
        $this->actingAs(User::factory()->create());
        $equipo = $this->equipo();
        $this->terminalResponde(fn (Request $r) => match (true) {
            str_contains($r->url(), 'UserInfo/Search') => Http::response(['UserInfoSearch' => ['responseStatusStrg' => 'NO MATCH']]),
            str_contains($r->url(), 'CardInfo/Search') => Http::response(['CardInfoSearch' => ['responseStatusStrg' => 'NO MATCH']]),
            default => Http::response(['statusCode' => 1]),
        });

        $pagina = Livewire::test('pages::empleados')->call('editar')
            ->set('numero', '20')->set('nombre', 'Ruiz, Ana')->set('terminales', [(string) $equipo->id])
            ->call('guardar')->assertHasErrors('gafete');
        Http::assertNothingSent();

        $pagina->set('gafete', '1682186093')->call('guardar')->assertHasNoErrors()->assertSee('dado de alta');

        $this->assertSame('1682186093', Empleado::where('numero', '20')->value('gafete'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'CardInfo/Record'));
    }

    public function test_solo_da_de_alta_a_quien_falta_y_no_toca_a_los_demas(): void
    {
        $nuevo = $this->empleado('15');
        $nuevo->update(['gafete' => '1682186093']);
        $ocupado = $this->empleado('16');
        $ocupado->update(['gafete' => '692501082']);

        $this->terminalResponde(function (Request $r) {
            $ruta = (string) parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                str_ends_with($ruta, 'UserInfo/Search') => Http::response(['UserInfoSearch' => ['responseStatusStrg' => 'OK', 'UserInfo' => [['employeeNo' => '16', 'name' => 'Otra persona', 'numOfCard' => 0]]]]),
                str_ends_with($ruta, 'CardInfo/Search') => Http::response(['CardInfoSearch' => ['responseStatusStrg' => 'NO MATCH']]),
                default => Http::response(['statusCode' => 1]),
            };
        });

        $resultado = app(Enrolador::class)->enrolar($this->equipo(), [$nuevo, $ocupado]);

        $this->assertSame('dado de alta', $resultado['15']);
        $this->assertStringStartsWith('omitido', $resultado['16']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'CardInfo/Record') && $r['CardInfo']['cardNo'] === '1830765668');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/Record') && str_contains($r->body(), '"employeeNo":"16"'));
    }
}
