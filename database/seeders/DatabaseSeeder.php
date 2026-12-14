<?php

namespace Database\Seeders;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Datos de PRUEBA. Las contraseñas/PIN son débiles a propósito:
     * no ejecutar este seeder en producción.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $empresa = Empresa::create([
                'nombre' => 'Parroquia La Purísima',
                'slug' => 'purisima',
                'color_primario' => '#1D4ED8',
                'color_secundario' => '#F59E0B',
                'mensaje_ticket' => '¡Gracias por apoyar a tu parroquia! Dios te bendiga.',
                'activo' => true,
            ]);

            $evento = $empresa->eventos()->create([
                'nombre' => 'Bazar Navideño 2026',
                'fecha_evento' => '2026-12-13',
                'tasa_cambio' => 40.00, // Valor de ejemplo
                'activo' => true,
            ]);

            // Puesto => [ubicación, [producto => precio]]
            $catalogo = [
                'Puesto 1 - Comida y Tortas' => ['Patio central', [
                    'Porción de torta' => 2.00,
                    'Hallaca navideña' => 3.50,
                ]],
                'Puesto 2 - Tómbola' => ['Entrada principal', [
                    'Boleto de tómbola' => 1.00,
                    'Combo 3 boletos de tómbola' => 2.50,
                ]],
                'Puesto 3 - Bebidas' => ['Salón parroquial', [
                    'Refresco' => 1.00,
                    'Vaso de ponche crema' => 1.50,
                ]],
            ];

            $puestos = [];

            foreach ($catalogo as $nombre => [$ubicacion, $productos]) {
                $puesto = $evento->puestos()->create([
                    'nombre' => $nombre,
                    'ubicacion' => $ubicacion,
                    'activo' => true,
                ]);

                foreach ($productos as $producto => $precio) {
                    $puesto->productos()->create([
                        'evento_id' => $evento->id,
                        'nombre' => $producto,
                        'precio' => $precio,
                        'activo' => true,
                    ]);
                }

                $puestos[] = $puesto;
            }

            $usuarios = [
                [
                    'empresa_id' => null,
                    'name' => 'Super Administrador',
                    'usuario' => 'superadmin',
                    'email' => 'superadmin@purisima.test',
                    'password' => 'super1234',
                    'rol' => 'superadmin',
                    'puesto_id' => null,
                ],
                [
                    'empresa_id' => $empresa->id,
                    'name' => 'Administrador La Purísima',
                    'usuario' => 'admin',
                    'email' => 'admin@purisima.test',
                    'password' => 'admin1234',
                    'rol' => 'admin',
                    'puesto_id' => null,
                ],
                [
                    'empresa_id' => $empresa->id,
                    'name' => 'Cajero de Prueba',
                    'usuario' => 'caja',
                    'email' => 'caja@purisima.test',
                    'password' => '1234',
                    'rol' => 'caja',
                    'puesto_id' => null,
                ],
                [
                    'empresa_id' => $empresa->id,
                    'name' => 'Voluntario Puesto 1',
                    'usuario' => 'puesto1',
                    'email' => 'puesto1@purisima.test',
                    'password' => '1111',
                    'rol' => 'puesto',
                    'puesto_id' => $puestos[0]->id,
                ],
            ];

            // El cast 'hashed' del modelo User cifra la contraseña al guardar.
            foreach ($usuarios as $datos) {
                User::create([...$datos, 'activo' => true]);
            }
        });

        $this->command?->table(
            ['Usuario', 'Contraseña / PIN', 'Rol'],
            [
                ['superadmin', 'super1234', 'superadmin'],
                ['admin', 'admin1234', 'admin'],
                ['caja', '1234', 'caja'],
                ['puesto1', '1111', 'puesto (Puesto 1)'],
            ]
        );
    }
}
