<?php

namespace App\Support\Instalacion;

use Closure;
use RuntimeException;
use Throwable;

/**
 * Los 8 pasos de /instalar (Fase 4.10, docs/PROPUESTA-FASE-4.10.md §3.2).
 *
 * No usa Laravel: la página corre antes de que exista el .env. Guarda su avance en la sesión de PHP;
 * las claves generadas viven ahí solo hasta escribirse en el .env y se borran al terminar. Las claves
 * de root de MySQL y del administrador del SQL Server se usan dentro de su paso y no se guardan.
 */
final class Asistente
{
    public const PASOS = [
        1 => 'Requisitos',
        2 => 'Ambiente',
        3 => 'MySQL',
        4 => 'ICG',
        5 => 'Archivo .env',
        6 => 'Base de la aplicación',
        7 => 'Pruebas',
        8 => 'Terminar',
    ];

    private readonly Acceso $acceso;

    private readonly Closure $mysql;

    private readonly Closure $icg;

    /**
     * @param  array<string, mixed>  $sesion  la sesión de PHP ($_SESSION), por referencia
     * @param  Closure|null  $mysql  fn(host, puerto, usuario, clave, ?base): MySql
     * @param  Closure|null  $icg  fn(array $conexion): Icg
     */
    public function __construct(
        private readonly string $raiz,
        private array &$sesion,
        private readonly Ejecutor $ejecutor = new Ejecutor,
        ?Closure $mysql = null,
        ?Closure $icg = null,
    ) {
        $this->acceso = new Acceso($raiz);
        $this->mysql = $mysql ?? fn (string $h, string $p, string $u, string $c, ?string $b = null) => MySql::conectar($h, $p, $u, $c, $b);
        $this->icg = $icg ?? fn (array $conexion) => new Icg($conexion, $this->ejecutor, $this->acceso->rutas()['sqlcmd']);

        $this->sesion['instalar'] ??= [
            'entrada' => false,
            'hechos' => [],
            'datos' => [],
            'secretos' => [],
            'creado' => [],
            'mostrar_claves' => false,
            'fecha' => date('Ymd-His'),
        ];
    }

    public function acceso(): Acceso
    {
        return $this->acceso;
    }

    public function autorizado(): bool
    {
        return $this->acceso->disponible() && ($this->estado()['entrada'] ?? false) === true;
    }

    public function entrar(string $usuario, string $clave, string $codigo): bool
    {
        if (! $this->acceso->credencialesValidas($usuario, $clave, $codigo)) {
            return false;
        }

        $this->sesion['instalar']['entrada'] = true;

        return true;
    }

    public function pasoActual(): int
    {
        foreach (array_keys(self::PASOS) as $paso) {
            if (! ($this->estado()['hechos'][$paso] ?? false)) {
                return $paso;
            }
        }

        return 8;
    }

    public function hecho(int $paso): bool
    {
        return (bool) ($this->estado()['hechos'][$paso] ?? false);
    }

    /** @return array<string, mixed> datos sin claves, para volver a llenar los formularios */
    public function datos(): array
    {
        return $this->estado()['datos'];
    }

    /**
     * Las claves generadas, una sola vez (después de escribir el .env).
     *
     * @return array<string, string>|null
     */
    public function clavesParaMostrar(): ?array
    {
        if (! $this->estado()['mostrar_claves']) {
            return null;
        }

        $this->sesion['instalar']['mostrar_claves'] = false;
        $secretos = $this->estado()['secretos'];
        $datos = $this->datos();

        return array_filter([
            "MySQL · {$datos['mysql_dueno']} (dueña: solo para migrar y actualizar)" => $secretos['mysql_dueno'] ?? null,
            "MySQL · {$datos['mysql_app']} (la de la aplicación, ya está en el .env)" => $secretos['mysql_app'] ?? null,
            "SQL Server · {$datos['icg_lectura']} (la del ICG, ya está en el .env)" => $secretos['icg_lectura'] ?? null,
        ]);
    }

    /** @return list<array{nombre: string, ok: bool, detalle: string}> */
    public function requisitos(): array
    {
        return Requisitos::revisar($this->raiz, $this->acceso->rutas());
    }

    /**
     * @param  array<string, mixed>  $post
     * @return array{ok: bool, mensajes: list<string>, pruebas?: list<array{nombre: string, ok: bool, detalle: string}>}
     */
    public function procesar(int $paso, array $post): array
    {
        if (! $this->autorizado()) {
            return self::falla('Entra primero con el código de instalación.');
        }

        if ($paso !== $this->pasoActual()) {
            return self::falla('Ese paso no toca ahora: sigue el orden.');
        }

        $secretosDelPaso = array_values(array_filter([
            $post['mysql_root_clave'] ?? null,
            $post['icg_admin_clave'] ?? null,
            $post['mail_clave'] ?? null,
            $post['admin_clave'] ?? null,
        ], 'is_string'));

        try {
            $resultado = match ($paso) {
                1 => $this->pasoRequisitos(),
                2 => $this->pasoAmbiente($post),
                3 => $this->pasoMySql($post),
                4 => $this->pasoIcg($post),
                5 => $this->pasoEnv(),
                6 => $this->pasoBase(),
                7 => $this->pasoPruebas($post),
                8 => $this->pasoTerminar(),
            };
        } catch (Throwable $e) {
            $resultado = self::falla($e->getMessage());
        }

        $informe = $this->informe($secretosDelPaso);
        $resultado['mensajes'] = array_map(fn ($m) => $informe->limpiar((string) $m), $resultado['mensajes']);

        if ($paso !== 8) {
            $informe->anotar('Paso '.$paso.' · '.self::PASOS[$paso].($resultado['ok'] ? ' · hecho' : ' · falla'), $resultado['mensajes']);
        }

        if ($resultado['ok'] && $paso !== 8) {
            $this->sesion['instalar']['hechos'][$paso] = true;
        }

        return $resultado;
    }

    // ---------------------------------------------------------------- pasos

    private function pasoRequisitos(): array
    {
        $lista = $this->requisitos();
        $faltan = array_values(array_filter($lista, fn ($r) => ! $r['ok']));

        if ($faltan) {
            return self::falla(...array_map(fn ($r) => "{$r['nombre']}: {$r['detalle']}", $faltan));
        }

        return self::bien('Todos los requisitos están.');
    }

    private function pasoAmbiente(array $post): array
    {
        $entorno = (string) ($post['entorno'] ?? '');
        $url = rtrim(trim((string) ($post['app_url'] ?? '')), '/');
        $errores = [];

        if (! in_array($entorno, ['qas', 'production'], true)) {
            $errores[] = 'Elige el ambiente: QAS o producción.';
        }

        if (! preg_match('#^https://[a-z0-9.-]+(:\d+)?(/.*)?$#i', $url)) {
            $errores[] = 'La dirección debe empezar con https:// (la cámara de la caja solo funciona con HTTPS).';
        }

        $mailHost = trim((string) ($post['mail_host'] ?? ''));
        $mailPuerto = trim((string) ($post['mail_puerto'] ?? ''));
        $remitente = trim((string) ($post['mail_remitente'] ?? ''));

        if ($mailHost !== '') {
            if (! ctype_digit($mailPuerto)) {
                $errores[] = 'El puerto del correo debe ser un número (587 o 465).';
            }
            if (! filter_var($remitente, FILTER_VALIDATE_EMAIL)) {
                $errores[] = 'El remitente del correo no es una dirección válida.';
            }
        }

        $desvioCorreo = $entorno === 'production' ? '' : trim((string) ($post['desvio_correo'] ?? ''));
        $desvioWhatsapp = $entorno === 'production' ? '' : preg_replace('/\D/', '', (string) ($post['desvio_whatsapp'] ?? ''));

        if ($desvioCorreo !== '' && ! filter_var($desvioCorreo, FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'El buzón de desvío no es una dirección válida.';
        }

        $usuario = trim((string) ($post['admin_usuario'] ?? ''));
        $clave = (string) ($post['admin_clave'] ?? '');

        if (! preg_match('/^[A-Za-z0-9._-]{3,30}$/', $usuario)) {
            $errores[] = 'El usuario de soporte: de 3 a 30 letras, números, punto, guion o guion bajo.';
        }

        if (mb_strlen($clave) < 12) {
            $errores[] = 'La clave del usuario de soporte debe tener 12 caracteres o más.';
        }

        if ($errores) {
            return self::falla(...$errores);
        }

        $this->guardarDatos([
            'entorno' => $entorno,
            'app_url' => $url,
            'mail_host' => $mailHost,
            'mail_puerto' => $mailPuerto,
            'mail_usuario' => trim((string) ($post['mail_usuario'] ?? '')),
            'mail_remitente' => $remitente,
            'mail_nombre' => trim((string) ($post['mail_nombre'] ?? '')) ?: 'Control de Desayunos',
            'desvio_correo' => $desvioCorreo,
            'desvio_whatsapp' => (string) $desvioWhatsapp,
            'admin_usuario' => $usuario,
        ]);
        $this->guardarSecretos(['mail' => (string) ($post['mail_clave'] ?? ''), 'admin' => $clave]);

        $mensajes = ['Ambiente: '.($entorno === 'qas' ? 'QAS' : 'producción').", {$url}."];

        if ($mailHost === '') {
            $mensajes[] = 'Sin servidor de correo: los correos quedarán en el log hasta configurarlo.';
        }

        if ($entorno === 'qas' && $desvioCorreo === '') {
            $mensajes[] = 'Sin buzón de desvío: en QAS los correos quedarán en el log.';
        }

        return self::bien(...$mensajes);
    }

    private function pasoMySql(array $post): array
    {
        $datos = [
            'mysql_host' => trim((string) ($post['mysql_host'] ?? '')) ?: '127.0.0.1',
            'mysql_puerto' => trim((string) ($post['mysql_puerto'] ?? '')) ?: '3306',
            'mysql_base' => trim((string) ($post['mysql_base'] ?? '')),
            'mysql_dueno' => trim((string) ($post['mysql_dueno'] ?? '')),
            'mysql_app' => trim((string) ($post['mysql_app'] ?? '')),
        ];
        $this->guardarDatos($datos);

        $creado = $this->estado()['creado']['mysql'] ?? null;

        if ($creado !== [$datos['mysql_base'], $datos['mysql_dueno'], $datos['mysql_app']]) {
            $root = ($this->mysql)($datos['mysql_host'], $datos['mysql_puerto'], trim((string) ($post['mysql_root_usuario'] ?? 'root')), (string) ($post['mysql_root_clave'] ?? ''));
            $claveDueno = Claves::generar();
            $claveApp = Claves::generar();

            $root->crear($datos['mysql_base'], $datos['mysql_dueno'], $claveDueno, $datos['mysql_app'], $claveApp);

            $this->guardarSecretos(['mysql_dueno' => $claveDueno, 'mysql_app' => $claveApp]);
            $this->sesion['instalar']['creado']['mysql'] = [$datos['mysql_base'], $datos['mysql_dueno'], $datos['mysql_app']];
        }

        return self::bien(
            "Base {$datos['mysql_base']} creada en {$datos['mysql_host']}:{$datos['mysql_puerto']}.",
            "Cuenta dueña {$datos['mysql_dueno']} y cuenta de la aplicación {$datos['mysql_app']}, con claves generadas (se muestran en el paso 5).",
        );
    }

    private function pasoIcg(array $post): array
    {
        $windows = ($post['icg_auth'] ?? 'sql') === 'windows';
        $datos = [
            'icg_servidor' => trim((string) ($post['icg_servidor'] ?? '')),
            'icg_puerto' => trim((string) ($post['icg_puerto'] ?? '')),
            'icg_confiar' => ! empty($post['icg_confiar']),
            'icg_auth' => $windows ? 'windows' : 'sql',
            'icg_admin' => $windows ? '' : trim((string) ($post['icg_admin'] ?? '')),
            'icg_base' => trim((string) ($post['icg_base'] ?? '')),
            'icg_puente' => trim((string) ($post['icg_puente'] ?? '')),
            'icg_lectura' => trim((string) ($post['icg_lectura'] ?? '')),
            'icg_autorizacion' => ! empty($post['icg_autorizacion']),
            'icg_id_hotel' => trim((string) ($post['icg_id_hotel'] ?? '')),
            'icg_serie' => strtoupper(trim((string) ($post['icg_serie'] ?? ''))),
            'icg_moneda' => trim((string) ($post['icg_moneda'] ?? '')),
        ];
        $this->guardarDatos($datos);

        $errores = [];
        if ($datos['icg_servidor'] === '' || ! preg_match('/^[A-Za-z0-9._\\\\-]+$/', $datos['icg_servidor'])) {
            $errores[] = 'Escribe el servidor del SQL Server del ICG (por ejemplo localhost\\INSTANCIA).';
        }
        if ($datos['icg_puerto'] !== '' && ! ctype_digit($datos['icg_puerto'])) {
            $errores[] = 'El puerto del SQL Server debe ser un número o quedar vacío.';
        }
        if (! $windows && $datos['icg_admin'] === '') {
            $errores[] = 'Escribe la cuenta administradora del SQL Server.';
        }
        if (! ctype_digit($datos['icg_id_hotel']) || ! ctype_digit($datos['icg_moneda'])) {
            $errores[] = 'El hotel y la moneda del ICG son números (en GHINN: 1 y 2).';
        }
        if (! preg_match('/^[A-Z0-9]{1,4}$/', $datos['icg_serie'])) {
            $errores[] = 'La serie del ICG tiene hasta 4 letras o números (en GHINN: AFAA).';
        }
        if ($errores) {
            return self::falla(...$errores);
        }

        $icg = ($this->icg)([
            'servidor' => $datos['icg_servidor'],
            'puerto' => $datos['icg_puerto'],
            'usuario' => $windows ? null : $datos['icg_admin'],
            'clave' => $windows ? null : (string) ($post['icg_admin_clave'] ?? ''),
            'confiar' => $datos['icg_confiar'],
        ]);

        $mensajes = [];
        $nombres = [$datos['icg_servidor'], $datos['icg_puente'], $datos['icg_lectura']];

        if (($this->estado()['creado']['icg'] ?? null) !== $nombres) {
            $problemas = $icg->revisar($datos['icg_base'], $datos['icg_puente'], $datos['icg_lectura']);

            if ($problemas) {
                return self::falla(...$problemas);
            }

            $clave = Claves::generar();
            $icg->crearPuenteYLogin($datos['icg_puente'], $datos['icg_lectura'], $clave);
            $this->guardarSecretos(['icg_lectura' => $clave]);
            $this->sesion['instalar']['creado']['icg'] = $nombres;
            $mensajes[] = "Base puente {$datos['icg_puente']} y login {$datos['icg_lectura']} creados.";
        }

        $scripts = ['01_procedimientos.sql', '02_firma.sql'];
        if ($datos['icg_autorizacion']) {
            array_push($scripts, '03_carta_blanca.sql', '04_cola.sql', '02_firma.sql');
        }

        foreach ($scripts as $script) {
            $salida = $icg->correrScript($this->raiz.'/database/icg/'.$script, $datos['icg_base'], $datos['icg_puente'], $datos['icg_lectura'], $this->raiz);

            if (! $salida['ok']) {
                return self::falla("{$script} falló:", self::ultimasLineas($salida['salida']));
            }

            $mensajes[] = "{$script}: hecho.";
        }

        $cotizaciones = $icg->cotizaciones($datos['icg_base'], (int) $datos['icg_moneda']);
        $mensajes[] = $cotizaciones
            ? 'Últimas cotizaciones de la moneda '.$datos['icg_moneda'].': '.implode('; ', array_map(fn ($c) => "{$c['fecha']} = {$c['cotizacion']}", $cotizaciones)).'. Confirma que es el dólar.'
            : 'La moneda '.$datos['icg_moneda'].' no tiene cotizaciones en el ICG: revisa que sea el código del dólar.';

        return self::bien(...$mensajes);
    }

    private function pasoEnv(): array
    {
        $d = $this->datos();
        $s = $this->estado()['secretos'];

        $copia = (new ArchivoEnv($this->raiz))->escribirDesdeEjemplo([
            'APP_ENV' => $d['entorno'],
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false',
            'APP_URL' => $d['app_url'],
            'APP_TIMEZONE' => 'America/Caracas',
            'LOG_LEVEL' => 'warning',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $d['mysql_host'],
            'DB_PORT' => $d['mysql_puerto'],
            'DB_DATABASE' => $d['mysql_base'],
            'DB_USERNAME' => $d['mysql_app'],
            'DB_PASSWORD' => $s['mysql_app'],
            'SESSION_SECURE_COOKIE' => 'true',
            'MAIL_MAILER' => $d['mail_host'] !== '' ? 'smtp' : 'log',
            'MAIL_SCHEME' => $d['mail_puerto'] === '465' ? 'smtps' : 'null',
            'MAIL_HOST' => $d['mail_host'] !== '' ? $d['mail_host'] : '127.0.0.1',
            'MAIL_PORT' => $d['mail_puerto'] !== '' ? $d['mail_puerto'] : '2525',
            'MAIL_USERNAME' => $d['mail_usuario'] !== '' ? $d['mail_usuario'] : 'null',
            'MAIL_PASSWORD' => ($s['mail'] ?? '') !== '' ? $s['mail'] : 'null',
            'MAIL_FROM_ADDRESS' => $d['mail_remitente'],
            'MAIL_FROM_NAME' => $d['mail_nombre'],
            'MAIL_DESVIO_PRUEBAS' => $d['desvio_correo'],
            'WHATSAPP_DESVIO_PRUEBAS' => $d['desvio_whatsapp'],
            'ADMIN_USUARIO' => $d['admin_usuario'],
            'ADMIN_PASSWORD' => $s['admin'],
            'ICG_DB_HOST' => $d['icg_servidor'],
            'ICG_DB_PORT' => $d['icg_puerto'],
            'ICG_DB_DATABASE' => $d['icg_puente'],
            'ICG_DB_USERNAME' => $d['icg_lectura'],
            'ICG_DB_PASSWORD' => $s['icg_lectura'],
            'ICG_DB_ENCRYPT' => 'yes',
            'ICG_DB_TRUST_SERVER_CERTIFICATE' => $d['icg_confiar'] ? 'true' : 'false',
            'ICG_ID_HOTEL' => $d['icg_id_hotel'],
            'ICG_SERIE' => $d['icg_serie'],
            'ICG_MONEDA_DOLAR' => $d['icg_moneda'],
        ], $this->estado()['fecha']);

        $this->sesion['instalar']['mostrar_claves'] = true;

        $mensajes = ['.env escrito en la carpeta de la aplicación, con APP_KEY nueva.'];

        if ($copia) {
            $mensajes[] = 'El .env anterior quedó en '.basename($copia).'. Bórralo cuando ya no lo necesites: tiene claves.';
        }

        $mensajes[] = 'Guarda ahora las claves generadas en tu gestor de claves: no se vuelven a mostrar.';

        return self::bien(...$mensajes);
    }

    private function pasoBase(): array
    {
        $d = $this->datos();
        $s = $this->estado()['secretos'];
        $dueno = ['DB_USERNAME' => $d['mysql_dueno'], 'DB_PASSWORD' => $s['mysql_dueno']];
        $mensajes = [];

        foreach ([['migrate', '--force'], ['db:seed', '--force']] as $comando) {
            $salida = $this->artisan($comando, $dueno);

            if (! $salida['ok']) {
                return self::falla('php artisan '.implode(' ', $comando).' falló:', self::ultimasLineas($salida['salida']));
            }

            $mensajes[] = 'php artisan '.implode(' ', $comando).': hecho.';
        }

        $tablas = ($this->mysql)($d['mysql_host'], $d['mysql_puerto'], $d['mysql_dueno'], $s['mysql_dueno'], $d['mysql_base'])
            ->darPermisosApp($d['mysql_base'], $d['mysql_app']);
        $mensajes[] = "Permisos de {$d['mysql_app']} en {$tablas} tablas (auditoria: solo leer y agregar).";

        (new ArchivoEnv($this->raiz))->quitar('ADMIN_PASSWORD');
        $mensajes[] = 'ADMIN_PASSWORD borrada del .env.';

        $enlace = $this->artisan(['storage:link']);
        $mensajes[] = $enlace['ok'] ? 'storage:link: hecho.' : 'storage:link no se pudo (hazlo a mano como administrador: php artisan storage:link).';

        $optimizar = $this->artisan(['optimize']);

        if (! $optimizar['ok']) {
            return self::falla('php artisan optimize falló:', self::ultimasLineas($optimizar['salida']));
        }

        $mensajes[] = 'php artisan optimize: hecho.';

        // La dueña ya no hace falta en esta sesión.
        unset($this->sesion['instalar']['secretos']['mysql_dueno'], $this->sesion['instalar']['secretos']['admin']);

        return self::bien(...$mensajes);
    }

    private function pasoPruebas(array $post): array
    {
        $d = $this->datos();
        $s = $this->estado()['secretos'];
        $pruebas = [];

        $probar = $this->artisan(['icg:probar']);
        $pruebas[] = ['nombre' => 'El ICG responde con sus 13 procedimientos (icg:probar)', 'ok' => $probar['ok'], 'detalle' => self::ultimasLineas($probar['salida'], 2), 'obligatoria' => true];

        try {
            $icg = ($this->icg)(['servidor' => $d['icg_servidor'], 'puerto' => $d['icg_puerto'], 'usuario' => null, 'clave' => null, 'confiar' => $d['icg_confiar']]);
            $directo = $icg->lecturaLeeIcgDirecto($d['icg_puente'], $d['icg_lectura'], $s['icg_lectura'], $d['icg_base']);
            $pruebas[] = ['nombre' => "{$d['icg_lectura']} no puede leer el ICG directo", 'ok' => ! $directo, 'detalle' => $directo ? 'Puede leer HRESERVAS: revisa sus permisos en la base del ICG.' : 'Rechazado, como debe ser.', 'obligatoria' => true];
        } catch (Throwable $e) {
            $pruebas[] = ['nombre' => "{$d['icg_lectura']} no puede leer el ICG directo", 'ok' => false, 'detalle' => 'No se pudo conectar con esa cuenta: '.$e->getMessage(), 'obligatoria' => true];
        }

        try {
            $borra = ($this->mysql)($d['mysql_host'], $d['mysql_puerto'], $d['mysql_app'], $s['mysql_app'], $d['mysql_base'])->puedeBorrarAuditoria();
            $pruebas[] = ['nombre' => "{$d['mysql_app']} no puede borrar la auditoría", 'ok' => ! $borra, 'detalle' => $borra ? 'Puede borrar: repite el paso 6.' : 'Rechazado, como debe ser.', 'obligatoria' => true];
        } catch (Throwable $e) {
            $pruebas[] = ['nombre' => "{$d['mysql_app']} no puede borrar la auditoría", 'ok' => false, 'detalle' => 'No se pudo conectar con esa cuenta: '.$e->getMessage(), 'obligatoria' => true];
        }

        $destino = trim((string) ($post['correo_prueba'] ?? ''));
        if ($destino !== '' && filter_var($destino, FILTER_VALIDATE_EMAIL)) {
            $correo = $this->artisan(['instalacion:correo-prueba', $destino]);
            $pruebas[] = ['nombre' => 'Correo de prueba', 'ok' => $correo['ok'], 'detalle' => self::ultimasLineas($correo['salida'], 2), 'obligatoria' => false];
        } else {
            $pruebas[] = ['nombre' => 'Correo de prueba', 'ok' => false, 'detalle' => 'No se envió: escribe una dirección para probarlo.', 'obligatoria' => false];
        }

        $portada = self::portada($d['app_url']);
        $pruebas[] = ['nombre' => 'La portada responde en '.$d['app_url'], 'ok' => $portada === null, 'detalle' => $portada ?? 'Responde.', 'obligatoria' => false];

        $version = is_file($this->raiz.'/VERSION') ? trim((string) file_get_contents($this->raiz.'/VERSION')) : 'sin versión';
        $pruebas[] = ['nombre' => 'Versión instalada', 'ok' => true, 'detalle' => $version, 'obligatoria' => false];

        $obligatoriasBien = array_reduce($pruebas, fn ($bien, $p) => $bien && (! $p['obligatoria'] || $p['ok']), true);
        $mensajes = array_map(fn ($p) => ($p['ok'] ? 'OK · ' : ($p['obligatoria'] ? 'FALLA · ' : 'Aviso · '))."{$p['nombre']}: {$p['detalle']}", $pruebas);

        return ['ok' => $obligatoriasBien, 'mensajes' => $mensajes, 'pruebas' => $pruebas];
    }

    private function pasoTerminar(): array
    {
        $version = is_file($this->raiz.'/VERSION') ? trim((string) file_get_contents($this->raiz.'/VERSION')) : 'sin versión';

        $this->informe([])->anotar('Paso 8 · Terminar', ["Instalación terminada y /instalar bloqueado. Versión {$version}."]);
        $this->acceso->bloquear($version);
        $this->sesion['instalar'] = ['entrada' => false, 'hechos' => [], 'datos' => [], 'secretos' => [], 'creado' => [], 'mostrar_claves' => false, 'fecha' => date('Ymd-His'), 'terminada' => true];

        return self::bien('Listo: /instalar quedó bloqueado.');
    }

    /** Comandos que el asistente no puede correr (piden administrador de Windows). */
    public function pendientesAMano(): array
    {
        $php = $this->acceso->rutas()['php'] ?? 'C:\\wamp64\\bin\\php\\php8.3.14\\php.exe';
        $raiz = str_replace('/', '\\', $this->raiz);

        return [
            'Tarea programada (PowerShell como administrador)' => "schtasks /Create /TN \"GHDesayuno schedule\" /SC MINUTE /MO 1 /RU SYSTEM /TR \"{$php} {$raiz}\\artisan schedule:run\"",
            'Apache y HTTPS' => 'Vhost con DocumentRoot en '.$raiz.'\\public y el certificado del nombre de APP_URL (MIGRACION-PRODUCCION, Parte 7).',
            'Registro binario de MySQL y respaldos' => 'MIGRACION-PRODUCCION, Partes 4.2 y 9.',
            'Primera carga de los tickets' => 'php artisan icg:sincronizar · en producción envía los tickets a los huéspedes: córrela cuando el hotel esté listo (MIGRACION-PRODUCCION, Parte 5).',
            'Configuración en el portal' => 'Hotel, tipos de comida, restaurantes, comidas, costos y usuarios (MIGRACION-PRODUCCION, Parte 10).',
        ];
    }

    // ---------------------------------------------------------------- ayudas

    /** @return array{ok: bool, salida: string} */
    private function artisan(array $argumentos, array $entorno = []): array
    {
        $php = $this->acceso->rutas()['php'];

        if (! $php) {
            throw new RuntimeException('No se sabe dónde está el PHP de consola: vuelve a correr instalar.ps1.');
        }

        return $this->ejecutor->correr([$php, 'artisan', ...$argumentos, '--no-interaction'], $this->raiz, $entorno, 600);
    }

    private static function portada(string $url): ?string
    {
        $contexto = stream_context_create([
            'http' => ['timeout' => 10, 'ignore_errors' => true],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);

        $respuesta = @file_get_contents($url.'/login', false, $contexto);

        if ($respuesta === false) {
            return 'No responde todavía. Normal si falta el vhost o el certificado (Parte 7).';
        }

        $estado = $http_response_header[0] ?? '';

        return str_contains($estado, ' 200') ? null : "Responde: {$estado}.";
    }

    private function informe(array $secretosDelPaso): Informe
    {
        $secretos = array_merge(array_values(array_filter($this->estado()['secretos'], 'is_string')), $secretosDelPaso);

        return new Informe(Informe::para($this->raiz, $this->estado()['fecha']), $secretos);
    }

    private function estado(): array
    {
        return $this->sesion['instalar'];
    }

    private function guardarDatos(array $datos): void
    {
        $this->sesion['instalar']['datos'] = array_merge($this->sesion['instalar']['datos'], $datos);
    }

    private function guardarSecretos(array $secretos): void
    {
        $this->sesion['instalar']['secretos'] = array_merge($this->sesion['instalar']['secretos'], $secretos);
    }

    private static function ultimasLineas(string $texto, int $cuantas = 8): string
    {
        $lineas = array_values(array_filter(array_map('trim', preg_split('/\R/', $texto))));

        return implode(' · ', array_slice($lineas, -$cuantas)) ?: '(sin salida)';
    }

    private static function bien(string ...$mensajes): array
    {
        return ['ok' => true, 'mensajes' => array_values($mensajes)];
    }

    private static function falla(string ...$mensajes): array
    {
        return ['ok' => false, 'mensajes' => array_values($mensajes)];
    }
}
