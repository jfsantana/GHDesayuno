<?php

namespace Database\Seeders;

use App\Models\Hotel;
use App\Models\Periodo;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Siempre: el hotel de la instalación, el periodo del mes y el administrador principal (jsantana).
 * Solo fuera de production: restaurantes, comidas y un usuario de cada rol, con datos INVENTADOS
 * (nunca datos reales de GESTION_RECREO).
 */
class DatabaseSeeder extends Seeder
{
    /** En production la clave del administrador debe ser larga: la de desarrollo no lo es. */
    private const LARGO_MINIMO_CLAVE_PRODUCCION = 12;

    public function run(): void
    {
        $usuario = (string) env('ADMIN_USUARIO', 'jsantana');
        $clave = (string) env('ADMIN_PASSWORD', '');

        $this->validarClave($clave);

        DB::transaction(function () use ($usuario, $clave) {
            $hotel = Hotel::firstOrCreate(['codigo' => 'GHINN'], [
                'nombre' => 'GH Guaparo Inn',
                'ciudad' => 'Valencia',
                'nombre_remitente' => 'GH Guaparo Inn',
                'mensaje_huesped' => 'Muéstrala en el restaurante del hotel que prefieras.',
            ]);

            Periodo::actual($hotel);

            User::updateOrCreate(['usuario' => $usuario], [
                'name' => 'Jesús Santana',
                'rol' => User::ADMIN_ALL,
                'password' => $clave,
                'activo' => true,
            ]);

            // QAS se siembra como producción: sin datos inventados y con clave larga.
            if (! app()->environment(['production', 'qas'])) {
                $this->datosDeDesarrollo($hotel, $clave);
            }
        });
    }

    private function validarClave(string $clave): void
    {
        if ($clave === '') {
            throw new RuntimeException('Falta ADMIN_PASSWORD en el .env.');
        }

        if (app()->environment(['production', 'qas']) && mb_strlen($clave) < self::LARGO_MINIMO_CLAVE_PRODUCCION) {
            throw new RuntimeException('En production y qas ADMIN_PASSWORD debe tener al menos '.self::LARGO_MINIMO_CLAVE_PRODUCCION.' caracteres y no puede ser la de desarrollo.');
        }
    }

    /** Datos inventados para desarrollo: 3 restaurantes, el desayuno y un usuario por rol. */
    private function datosDeDesarrollo(Hotel $hotel, string $clave): void
    {
        $restaurantes = collect([
            ['nombre' => 'Restaurante Las Palmas', 'empresa' => 'Inversiones Palmas, C.A.', 'rif' => 'J-00000001-0', 'email' => 'palmas@restaurante.test'],
            ['nombre' => 'Café del Lobby', 'empresa' => 'Café Lobby, C.A.', 'rif' => 'J-00000002-0', 'email' => 'lobby@restaurante.test'],
            ['nombre' => 'Terraza Guaparo', 'empresa' => 'Terraza Servicios, C.A.', 'rif' => 'J-00000003-0', 'email' => 'terraza@restaurante.test'],
        ])->map(fn (array $datos) => $hotel->restaurantes()->firstOrCreate(['nombre' => $datos['nombre']], $datos + ['activo' => true]));

        $comidas = [
            // Hoy el hotel solo ofrece desayuno. Una comida por artículo del ICG (Fase 4.7): el régimen y el consumo.
            ['DES', Producto::DESAYUNO, 'Desayuno', 12.00, 9.00, '2660', 'Desayuno Inc'],
            ['DES-AD', Producto::DESAYUNO, 'Desayuno adicional', 12.00, 9.00, '2173', 'DESAYUNO'],
        ];

        foreach ($comidas as [$codigo, $tipo, $nombre, $precio, $costo, $articulo, $descripcion]) {
            $hotel->productos()->firstOrCreate(['codigo' => $codigo, 'version' => 1], [
                'tipo' => $tipo, 'nombre' => $nombre, 'precio_venta_usd' => $precio, 'costo_base_usd' => $costo, 'activo' => true,
                'codigo_icg' => $articulo, 'descripcion_icg' => $descripcion,
            ]);
        }

        $usuarios = [
            ['admin', 'Administración del hotel', User::ADMIN_HOTEL, null],
            ['financiero', 'Administración financiera', User::ADMIN_FINANCIERO, null],
            ['gerente', 'Gerencia del hotel', User::GERENTE_HOTEL, null],
            ['recepcion', 'Recepción', User::RECEPCIONISTA, null],
            ['cajero', 'Caja Las Palmas', User::CAJERO_RESTAURANTE, $restaurantes[0]->id],
            ['restaurante', 'Administración Las Palmas', User::ADMIN_RESTAURANTE, $restaurantes[0]->id],
        ];

        foreach ($usuarios as [$usuario, $nombre, $rol, $restauranteId]) {
            User::updateOrCreate(['usuario' => $usuario], [
                'name' => $nombre, 'rol' => $rol, 'restaurante_id' => $restauranteId, 'password' => $clave, 'activo' => true,
            ]);
        }
    }
}
