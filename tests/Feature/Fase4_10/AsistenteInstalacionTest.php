<?php

namespace Tests\Feature\Fase4_10;

use App\Support\Instalacion\Acceso;
use App\Support\Instalacion\ArchivoEnv;
use App\Support\Instalacion\Asistente;
use App\Support\Instalacion\Claves;
use App\Support\Instalacion\Ejecutor;
use App\Support\Instalacion\Icg;
use App\Support\Instalacion\MySql;
use App\Support\Instalacion\Requisitos;
use Illuminate\Support\Facades\File;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Fase 4.10 · Asistente de instalación (docs/PROPUESTA-FASE-4.10.md).
 * Sin MySQL ni SQL Server reales: la base, el ICG y los comandos son dobles de prueba.
 */
class AsistenteInstalacionTest extends TestCase
{
    private string $raiz;

    private array $sesion = [];

    private string $memoria = '';

    private EjecutorFalso $ejecutor;

    private ?MySqlFalso $mysqlDoble = null;

    private ?IcgFalsoInstalacion $icgDoble = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->raiz = storage_path('framework/testing/instalar-'.bin2hex(random_bytes(4)));
        foreach (['storage/logs', 'bootstrap/cache', 'public/build', 'database/icg'] as $carpeta) {
            File::ensureDirectoryExists($this->raiz.'/'.$carpeta);
        }
        File::copy(base_path('.env.example'), $this->raiz.'/.env.example');
        File::put($this->raiz.'/public/build/manifest.json', '{}');
        File::put($this->raiz.'/VERSION', 'v0.1-fase-4.10');

        $acceso = new Acceso($this->raiz);
        $acceso->guardarCodigo('ABCD-EFGH-JKLM-NPQR');
        $acceso->guardarInstalador('jsantana', 'clave-de-prueba-1');
        File::put($this->raiz.'/sqlcmd.exe', '');
        File::put($acceso->archivoRutas(), json_encode(['php' => PHP_BINARY, 'sqlcmd' => $this->raiz.'/sqlcmd.exe']));

        // El paso 1 revisa el PHP que corre: en las pruebas, el de consola.
        $this->memoria = (string) ini_get('memory_limit');
        ini_set('memory_limit', '1G');

        $this->ejecutor = new EjecutorFalso;
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->raiz);
        ini_set('memory_limit', $this->memoria);

        parent::tearDown();
    }

    private function asistente(): Asistente
    {
        return new Asistente(
            $this->raiz,
            $this->sesion,
            $this->ejecutor,
            function (string $host, string $puerto, string $usuario, string $clave, ?string $base = null) {
                $this->mysqlDoble ??= new MySqlFalso(new PDO('sqlite::memory:'));
                $this->mysqlDoble->conexiones[] = $usuario;

                return $this->mysqlDoble;
            },
            function (array $conexion) {
                $this->icgDoble ??= new IcgFalsoInstalacion($conexion, $this->ejecutor, 'C:\\sqlcmd.exe');

                return $this->icgDoble;
            },
        );
    }

    private function datosAmbiente(array $cambios = []): array
    {
        return $cambios + [
            'entorno' => 'qas',
            'app_url' => 'https://localhost:1',
            'mail_host' => 'smtp.example.test',
            'mail_puerto' => '587',
            'mail_usuario' => 'envios@example.test',
            'mail_clave' => 'clave-del-correo-123',
            'mail_remitente' => 'envios@example.test',
            'mail_nombre' => 'Control de Desayunos',
            'desvio_correo' => 'pruebas@example.test',
            'desvio_whatsapp' => '+58 412 000 0000',
            'admin_usuario' => 'soporte',
            'admin_clave' => 'clave-soporte-larga-1',
        ];
    }

    private function datosIcg(array $cambios = []): array
    {
        return $cambios + [
            'icg_servidor' => 'localhost\\ICG',
            'icg_puerto' => '',
            'icg_auth' => 'sql',
            'icg_admin' => 'sa',
            'icg_admin_clave' => 'clave-del-sa-9',
            'icg_confiar' => '1',
            'icg_base' => 'GESTION_PRUEBA',
            'icg_puente' => 'GH_DESAYUNO_ICG',
            'icg_lectura' => 'gh_desayunos_lectura',
            'icg_id_hotel' => '1',
            'icg_serie' => 'afaa',
            'icg_moneda' => '2',
        ];
    }

    private function hastaPaso(int $paso): Asistente
    {
        $a = $this->asistente();
        $this->assertTrue($a->entrar('jsantana', 'clave-de-prueba-1', 'abcd-efgh-jklm-npqr'));

        $pasos = [
            1 => [],
            2 => $this->datosAmbiente(),
            3 => ['mysql_host' => '127.0.0.1', 'mysql_puerto' => '3306', 'mysql_root_usuario' => 'root', 'mysql_root_clave' => 'clave-root-7', 'mysql_base' => 'ghdesayuno', 'mysql_dueno' => 'ghdesayuno_dueno', 'mysql_app' => 'ghdesayuno_app'],
            4 => $this->datosIcg(),
            5 => [],
            6 => [],
            7 => ['correo_prueba' => 'yo@example.test'],
        ];

        for ($n = 1; $n < $paso; $n++) {
            $r = $a->procesar($n, $pasos[$n]);
            $this->assertTrue($r['ok'], "Paso {$n}: ".implode(' | ', $r['mensajes']));
        }

        return $a;
    }

    /** P4.10-01 */
    public function test_las_claves_generadas_son_largas_y_seguras_para_env_y_sql(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $clave = Claves::generar();
            $this->assertSame(32, strlen($clave));
            $this->assertMatchesRegularExpression('/^[A-Za-z][A-Za-z0-9\-_.@%+]+$/', $clave);
            $this->assertMatchesRegularExpression('/[A-Z]/', $clave);
            $this->assertMatchesRegularExpression('/[a-z]/', $clave);
            $this->assertMatchesRegularExpression('/[0-9]/', $clave);
            $this->assertMatchesRegularExpression('/[\-_.@%+]/', $clave);
            $this->assertSame($clave, ArchivoEnv::comoValor($clave), 'Sin comillas en el .env');
        }

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}(-[A-Z2-9]{4}){3}$/', Claves::codigo());
    }

    /** P4.10-02 */
    public function test_el_env_se_escribe_desde_el_ejemplo_y_guarda_copia_del_anterior(): void
    {
        $env = new ArchivoEnv($this->raiz);
        $this->assertNull($env->escribirDesdeEjemplo(['APP_ENV' => 'qas', 'MAIL_FROM_NAME' => 'Control de Desayunos', 'NUEVA_VARIABLE' => 'x']));

        $texto = File::get($env->ruta());
        $this->assertStringContainsString("APP_ENV=qas\n", $texto);
        $this->assertStringContainsString("MAIL_FROM_NAME=\"Control de Desayunos\"\n", $texto);
        $this->assertStringContainsString("NUEVA_VARIABLE=x\n", $texto);
        $this->assertStringContainsString('ICG_SERIE=AFAA', $texto, 'Lo demás queda como en .env.example');

        $copia = $env->escribirDesdeEjemplo(['APP_ENV' => 'production'], '20261218-1200');
        $this->assertSame($env->ruta().'.bak-20261218-1200', $copia);
        $this->assertStringContainsString('APP_ENV=qas', File::get($copia));
        $this->assertSame('production', $env->leer('APP_ENV'));
        $this->assertSame('Control de Desayunos', $env->leer('APP_NAME'));

        $env->cambiar(['ADMIN_PASSWORD' => 'algo']);
        $env->quitar('ADMIN_PASSWORD');
        $this->assertSame('', $env->leer('ADMIN_PASSWORD'));
    }

    /** P4.10-03 */
    public function test_solo_entra_el_instalador_con_su_clave_y_el_codigo(): void
    {
        $acceso = new Acceso($this->raiz);
        $this->assertTrue($acceso->disponible());
        $this->assertFalse($acceso->credencialesValidas('jsantana', 'otra-clave', 'ABCD-EFGH-JKLM-NPQR'));
        $this->assertFalse($acceso->credencialesValidas('otro', 'clave-de-prueba-1', 'ABCD-EFGH-JKLM-NPQR'));
        $this->assertFalse($acceso->credencialesValidas('jsantana', 'clave-de-prueba-1', 'XXXX-XXXX-XXXX-XXXX'));
        $this->assertTrue($acceso->credencialesValidas('JSantana', 'clave-de-prueba-1', 'abcd-efgh-jklm-npqr'));

        // El archivo del instalador guarda el bcrypt, nunca la clave.
        $this->assertStringNotContainsString('clave-de-prueba-1', File::get($acceso->archivoInstalador()));

        for ($i = 0; $i < Acceso::MAXIMO_INTENTOS; $i++) {
            $acceso->credencialesValidas('jsantana', 'mal', 'mal');
        }
        $this->assertFalse($acceso->disponible(), 'Con 10 intentos fallidos se borra el código');
    }

    /** P4.10-04 */
    public function test_los_pasos_van_en_orden_y_piden_entrar_primero(): void
    {
        $a = $this->asistente();
        $this->assertFalse($a->procesar(1, [])['ok']);
        $this->assertFalse($a->entrar('jsantana', 'mal', 'ABCD-EFGH-JKLM-NPQR'));
        $this->assertTrue($a->entrar('jsantana', 'clave-de-prueba-1', 'ABCD-EFGH-JKLM-NPQR'));

        $r = $a->procesar(3, []);
        $this->assertFalse($r['ok']);
        $this->assertSame(['Ese paso no toca ahora: sigue el orden.'], $r['mensajes']);
        $this->assertSame(1, $a->pasoActual());
        $this->assertTrue($a->procesar(1, [])['ok']);
        $this->assertSame(2, $a->pasoActual());
    }

    /** P4.10-05 */
    public function test_el_ambiente_valida_y_en_produccion_no_hay_desvios(): void
    {
        $a = $this->hastaPaso(2);

        $r = $a->procesar(2, $this->datosAmbiente(['admin_clave' => 'corta', 'app_url' => 'http://sin-https']));
        $this->assertFalse($r['ok']);
        $this->assertContains('La clave del usuario de soporte debe tener 12 caracteres o más.', $r['mensajes']);
        $this->assertContains('La dirección debe empezar con https:// (la cámara de la caja solo funciona con HTTPS).', $r['mensajes']);

        $this->assertTrue($a->procesar(2, $this->datosAmbiente(['entorno' => 'production']))['ok']);
        $this->assertSame('', $a->datos()['desvio_correo']);
        $this->assertSame('', $a->datos()['desvio_whatsapp']);
    }

    /** P4.10-06 */
    public function test_instalacion_completa_con_dobles(): void
    {
        $a = $this->hastaPaso(3);

        // Paso 3: base y cuentas con claves generadas.
        $this->assertTrue($a->procesar(3, ['mysql_root_clave' => 'clave-root-7', 'mysql_base' => 'ghdesayuno', 'mysql_dueno' => 'ghdesayuno_dueno', 'mysql_app' => 'ghdesayuno_app'])['ok']);
        $this->assertSame(['ghdesayuno', 'ghdesayuno_dueno', 'ghdesayuno_app'], array_slice($this->mysqlDoble->creado, 0, 3));
        $this->assertNotSame($this->mysqlDoble->creado[3], $this->mysqlDoble->creado[4], 'Una clave distinta para cada cuenta');

        // Paso 4: sin la autorización solo 01 y 02.
        $r = $a->procesar(4, $this->datosIcg());
        $this->assertTrue($r['ok'], implode(' | ', $r['mensajes']));
        $this->assertSame(['01_procedimientos.sql', '02_firma.sql'], $this->icgDoble->scripts);
        $this->assertStringContainsString('2026-12-18 = 100', implode(' ', $r['mensajes']));

        // Paso 5: el .env y las claves, una sola vez.
        $this->assertTrue($a->procesar(5, [])['ok']);
        $env = new ArchivoEnv($this->raiz);
        $this->assertSame('qas', $env->leer('APP_ENV'));
        $this->assertSame('false', $env->leer('APP_DEBUG'));
        $this->assertSame('ghdesayuno_app', $env->leer('DB_USERNAME'));
        $this->assertSame($this->mysqlDoble->creado[4], $env->leer('DB_PASSWORD'));
        $this->assertSame('gh_desayunos_lectura', $env->leer('ICG_DB_USERNAME'));
        $this->assertSame('AFAA', $env->leer('ICG_SERIE'));
        $this->assertSame('pruebas@example.test', $env->leer('MAIL_DESVIO_PRUEBAS'));
        $this->assertSame('584120000000', $env->leer('WHATSAPP_DESVIO_PRUEBAS'));
        $this->assertStringStartsWith('base64:', (string) $env->leer('APP_KEY'));
        $this->assertCount(3, $a->clavesParaMostrar());
        $this->assertNull($a->clavesParaMostrar(), 'No se vuelven a mostrar');

        // Paso 6: migrar con la dueña, permisos y ADMIN_PASSWORD fuera.
        $this->assertSame('clave-soporte-larga-1', $env->leer('ADMIN_PASSWORD'));
        $this->assertTrue($a->procesar(6, [])['ok']);
        $migrar = $this->ejecutor->comandos[0];
        $this->assertSame(['artisan', 'migrate', '--force', '--no-interaction'], array_slice($migrar['comando'], 1));
        $this->assertSame('ghdesayuno_dueno', $migrar['entorno']['DB_USERNAME']);
        $this->assertSame($this->mysqlDoble->creado[3], $migrar['entorno']['DB_PASSWORD']);
        $this->assertStringNotContainsString($this->mysqlDoble->creado[3], implode(' ', $migrar['comando']), 'La clave no va en la línea de comandos');
        $this->assertSame(['ghdesayuno', 'ghdesayuno_app'], $this->mysqlDoble->permisos);
        $this->assertSame('', $env->leer('ADMIN_PASSWORD'));

        // Paso 7: las pruebas obligatorias bien; la portada no responde, pero no bloquea.
        $r = $a->procesar(7, ['correo_prueba' => 'yo@example.test']);
        $this->assertTrue($r['ok'], implode(' | ', $r['mensajes']));
        $portada = collect($r['pruebas'])->firstWhere('nombre', 'La portada responde en https://localhost:1');
        $this->assertFalse($portada['ok']);
        $this->assertFalse($portada['obligatoria']);

        // Paso 8: bloqueo.
        $this->assertTrue($a->procesar(8, [])['ok']);
        $acceso = new Acceso($this->raiz);
        $this->assertTrue($acceso->bloqueada());
        $this->assertFalse($acceso->disponible());
        $this->assertFileDoesNotExist($acceso->archivoCodigo());
        $this->assertFileDoesNotExist($acceso->archivoInstalador());
        $this->assertSame([], $this->sesion['instalar']['secretos']);

        // El informe no lleva ninguna clave.
        $informe = File::get(collect(File::files($this->raiz.'/storage/logs'))->first()->getPathname());
        $this->assertStringContainsString('Paso 6 · Base de la aplicación · hecho', $informe);
        foreach ([$this->mysqlDoble->creado[3], $this->mysqlDoble->creado[4], $this->icgDoble->claveLectura, 'clave-root-7', 'clave-del-sa-9', 'clave-del-correo-123', 'clave-soporte-larga-1'] as $secreto) {
            $this->assertStringNotContainsString($secreto, $informe);
        }
    }

    /** P4.10-07 */
    public function test_con_autorizacion_instala_carta_blanca_y_cola_y_vuelve_a_firmar(): void
    {
        $a = $this->hastaPaso(4);
        $this->assertTrue($a->procesar(4, $this->datosIcg(['icg_autorizacion' => '1']))['ok']);
        $this->assertSame(['01_procedimientos.sql', '02_firma.sql', '03_carta_blanca.sql', '04_cola.sql', '02_firma.sql'], $this->icgDoble->scripts);
    }

    /** P4.10-08 */
    public function test_si_un_script_falla_no_sigue_y_al_reintentar_no_crea_de_nuevo(): void
    {
        $a = $this->hastaPaso(4);
        $this->icgDoble ??= new IcgFalsoInstalacion([], $this->ejecutor, null);
        $this->icgDoble->fallar = '02_firma.sql';

        $r = $a->procesar(4, $this->datosIcg());
        $this->assertFalse($r['ok']);
        $this->assertSame('02_firma.sql falló:', $r['mensajes'][0]);
        $this->assertSame(4, $a->pasoActual());

        $this->icgDoble->fallar = null;
        $this->assertTrue($a->procesar(4, $this->datosIcg())['ok']);
        $this->assertSame(1, $this->icgDoble->creaciones, 'La base puente y el login se crean una sola vez');
    }

    /** P4.10-09 */
    public function test_las_pruebas_obligatorias_detienen_el_cierre(): void
    {
        $a = $this->hastaPaso(7);
        $this->mysqlDoble->borraAuditoria = true;

        $r = $a->procesar(7, []);
        $this->assertFalse($r['ok']);
        $this->assertSame(7, $a->pasoActual());
    }

    /** P4.10-10 */
    public function test_requisitos_avisan_lo_que_falta(): void
    {
        File::delete($this->raiz.'/public/build/manifest.json');
        $lista = Requisitos::revisar($this->raiz, ['php' => null, 'sqlcmd' => null]);
        $faltan = collect($lista)->where('ok', false)->pluck('nombre')->all();

        $this->assertContains('Archivos compilados (public/build)', $faltan);
        $this->assertContains('PHP de consola', $faltan);
        $this->assertContains('sqlcmd', $faltan);
        $this->assertFalse(Requisitos::todosBien($lista));
        $this->assertSame(512 * 1024 * 1024, Requisitos::bytes('512M'));
    }

    /** P4.10-11 */
    public function test_la_pagina_responde_404_sin_codigo_de_instalacion(): void
    {
        // En esta carpeta (desarrollo) no hay código de instalación.
        $proceso = new Process([PHP_BINARY, base_path('public/instalar/index.php')], base_path(), ['XDEBUG_MODE' => 'off']);
        $proceso->run();

        $this->assertSame('No encontrado.', trim($proceso->getOutput()));
    }

    /** P4.10-12 */
    public function test_02_firma_usa_el_login_que_se_le_pasa(): void
    {
        $script = File::get(base_path('database/icg/02_firma.sql'));
        $sinComentarios = preg_replace('#/\*.*?\*/#s', '', $script);

        $this->assertStringNotContainsString('gh_desayunos_lectura', $sinComentarios);
        $this->assertSame(15, substr_count($sinComentarios, '[$(LECTURA)]'), 'CREATE USER ... FOR LOGIN (2) y 13 GRANT EXECUTE');
    }

    /** P4.10-13 */
    public function test_correo_de_prueba(): void
    {
        config(['mail.default' => 'array']);

        $this->artisan('instalacion:correo-prueba', ['destino' => 'yo@example.test'])->assertSuccessful();
        $this->artisan('instalacion:correo-prueba', ['destino' => 'no-es-correo'])->assertFailed();
    }
}

class EjecutorFalso extends Ejecutor
{
    public array $comandos = [];

    public function correr(array $comando, string $carpeta, array $entorno = [], int $segundos = 300): array
    {
        $this->comandos[] = ['comando' => $comando, 'entorno' => $entorno];

        return ['ok' => true, 'salida' => 'ICG responde. El ICG responde y tiene sus 13 procedimientos.'];
    }
}

class MySqlFalso extends MySql
{
    public array $creado = [];

    public array $permisos = [];

    public array $conexiones = [];

    public bool $borraAuditoria = false;

    public function crear(string $base, string $dueno, string $claveDueno, string $app, string $claveApp, string $desde = 'localhost'): void
    {
        $this->creado = [$base, $dueno, $app, $claveDueno, $claveApp];
    }

    public function darPermisosApp(string $base, string $app, string $desde = 'localhost'): int
    {
        $this->permisos = [$base, $app];

        return 40;
    }

    public function puedeBorrarAuditoria(): bool
    {
        return $this->borraAuditoria;
    }
}

class IcgFalsoInstalacion extends Icg
{
    public array $scripts = [];

    public int $creaciones = 0;

    public ?string $fallar = null;

    public string $claveLectura = '';

    public function revisar(string $baseIcg, string $puente, string $lectura): array
    {
        return [];
    }

    public function crearPuenteYLogin(string $puente, string $lectura, string $clave): void
    {
        $this->creaciones++;
        $this->claveLectura = $clave;
    }

    public function correrScript(string $archivo, string $baseIcg, string $puente, string $lectura, string $carpeta): array
    {
        $nombre = basename($archivo);

        if ($nombre === $this->fallar) {
            return ['ok' => false, 'salida' => 'Msg 15151: Cannot find the user'];
        }

        $this->scripts[] = $nombre;

        return ['ok' => true, 'salida' => ''];
    }

    public function cotizaciones(string $baseIcg, int $moneda): array
    {
        return [['fecha' => '2026-12-18', 'cotizacion' => '100']];
    }

    public function lecturaLeeIcgDirecto(string $puente, string $lectura, string $clave, string $baseIcg): bool
    {
        return false;
    }
}
