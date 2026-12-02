<?php

namespace Tests\Feature;

use App\Support\ImagenCategoria;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImagenCategoriaTest extends TestCase
{
    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config([
            'services.supabase.url' => 'https://eventify-test.supabase.co',
            'services.supabase.key' => 'test-publishable-key',
        ]);

        // Archivo temporal con el mismo esquema de nombres que usará el proyecto (categoria en minúsculas, sin tildes).
        $this->archivo = public_path('img/categorias/zz-prueba-categoria.png');
        @mkdir(dirname($this->archivo), 0775, true);
        file_put_contents($this->archivo, 'x');
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);

        parent::tearDown();
    }

    public function test_la_imagen_se_busca_por_el_nombre_de_la_categoria(): void
    {
        $this->assertStringContainsString('img/categorias/zz-prueba-categoria.png', ImagenCategoria::url('Zz Prueba Categoría'));
        $this->assertNull(ImagenCategoria::url('Categoria sin imagen'));
        $this->assertNull(ImagenCategoria::url(null));
    }

    public function test_la_foto_propia_del_evento_tiene_prioridad_y_se_ignoran_urls_inseguras(): void
    {
        $base = ['tipos_evento' => ['nombre' => 'Zz Prueba Categoria']];

        $this->assertSame(
            'https://cdn.example.com/a.jpg',
            ImagenCategoria::paraEvento($base + ['fotos_evento' => [['url' => 'https://cdn.example.com/a.jpg', 'orden' => 1]]])
        );
        $this->assertStringContainsString(
            'zz-prueba-categoria.png',
            ImagenCategoria::paraEvento($base + ['fotos_evento' => [['url' => "javascript:alert('x')", 'orden' => 1]]])
        );
        $this->assertStringContainsString(
            'zz-prueba-categoria.png',
            ImagenCategoria::paraEvento($base + ['fotos_evento' => [['url' => "https://x.com/a.jpg');background:url('y", 'orden' => 1]]])
        );
    }

    public function test_el_inicio_y_el_detalle_muestran_la_imagen_de_la_categoria(): void
    {
        $evento = [
            'id' => 'e1', 'organizador_id' => 'org-9', 'nombre' => 'Evento de prueba', 'descripcion' => null,
            'ubicacion' => 'La Paz', 'fecha_inicio' => now()->addDay()->toIso8601String(),
            'fecha_fin' => now()->addDays(2)->toIso8601String(), 'precio' => 10, 'cupo' => 10,
            'entradas_vendidas' => 0, 'estado' => 'publicado', 'tipo_evento_id' => '1',
            'tipos_evento' => ['nombre' => 'Zz Prueba Categoria'], 'fotos_evento' => [],
        ];

        Http::fake([
            '*rest/v1/tipos_evento*' => Http::response([['id' => '1', 'nombre' => 'Zz Prueba Categoria']]),
            '*rest/v1/eventos*' => Http::response([$evento]),
        ]);

        $this->get('/')->assertOk()->assertSee('img/categorias/zz-prueba-categoria.png', false);
        $this->get('/eventos/e1')->assertOk()->assertSee('img/categorias/zz-prueba-categoria.png', false);
    }
}
