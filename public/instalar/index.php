<?php

/*
 * Asistente de instalación (Fase 4.10, docs/PROPUESTA-FASE-4.10.md).
 *
 * PHP aparte de Laravel: corre antes de que exista el .env. Solo responde si instalar.ps1 dejó
 * un código de un solo uso y la instalación no está bloqueada (storage/instalado.lock); si no, 404.
 */

declare(strict_types=1);

use App\Support\Instalacion\Asistente;

$raiz = dirname(__DIR__, 2);

function no_encontrado(): never
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No encontrado.';
    exit;
}

if (! is_file($raiz.'/vendor/autoload.php')) {
    no_encontrado();
}

require $raiz.'/vendor/autoload.php';

$acceso = new App\Support\Instalacion\Acceso($raiz);

if (! $acceso->disponible()) {
    no_encontrado();
}

$https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name('GHINSTALAR');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();

header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'");

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$asistente = new Asistente($raiz, $_SESSION);

function e(mixed $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

$resultado = null;
$pasoResultado = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (! hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        echo 'La página venció. Vuelve a cargarla.';
        exit;
    }

    if (($_POST['accion'] ?? '') === 'entrar') {
        if ($asistente->entrar((string) ($_POST['usuario'] ?? ''), (string) ($_POST['clave'] ?? ''), (string) ($_POST['codigo'] ?? ''))) {
            session_regenerate_id(true);
        } else {
            $_SESSION['error_entrada'] = 'Usuario, clave o código no válidos.';
        }

        if (! $acceso->disponible()) {
            no_encontrado();
        }

        header('Location: ./');
        exit;
    }

    $pasoResultado = (int) ($_POST['paso'] ?? 0);
    $resultado = $asistente->procesar($pasoResultado, $_POST);

    if ($pasoResultado === 8 && $resultado['ok']) {
        $_SESSION = [];
        session_destroy();
        $terminado = true;
    } else {
        $_SESSION['ultimo'] = ['paso' => $pasoResultado, 'resultado' => $resultado];
        header('Location: ./');
        exit;
    }
}

if (isset($_SESSION['ultimo'])) {
    ['paso' => $pasoResultado, 'resultado' => $resultado] = $_SESSION['ultimo'];
    unset($_SESSION['ultimo']);
}

$terminado ??= false;
$autorizado = ! $terminado && $asistente->autorizado();
$actual = $autorizado ? $asistente->pasoActual() : 0;
$d = $autorizado ? $asistente->datos() : [];
$claves = $autorizado ? $asistente->clavesParaMostrar() : null;
$errorEntrada = $_SESSION['error_entrada'] ?? null;
unset($_SESSION['error_entrada']);

$valor = fn (string $campo, string $porDefecto = '') => e($d[$campo] ?? $porDefecto);
$marcado = fn (string $campo, bool $porDefecto = false) => ($d[$campo] ?? $porDefecto) ? 'checked' : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Instalar · Desayunos GH</title>
<style>
  :root { --azul: #1e3a5f; --gris: #64748b; --fondo: #f1f5f9; --verde: #15803d; --rojo: #b91c1c; --ambar: #b45309; }
  * { box-sizing: border-box; }
  body { margin: 0; font: 15px/1.5 "Segoe UI", Calibri, Arial, sans-serif; color: #1f2937; background: var(--fondo); }
  header { background: var(--azul); color: #fff; padding: 16px 32px; }
  header h1 { margin: 0; font-size: 20px; }
  header p { margin: 2px 0 0; color: #cbd5e1; font-size: 13px; }
  .marco { display: grid; grid-template-columns: 240px 1fr; gap: 24px; max-width: 1100px; margin: 24px auto; padding: 0 24px; }
  nav ol { list-style: none; margin: 0; padding: 0; }
  nav li { padding: 8px 12px; border-radius: 8px; margin-bottom: 4px; color: var(--gris); }
  nav li.hecho { color: var(--verde); }
  nav li.hecho::before { content: "✔ "; }
  nav li.actual { background: #fff; color: var(--azul); font-weight: 600; }
  main { background: #fff; border-radius: 12px; padding: 24px 28px; }
  h2 { margin-top: 0; color: var(--azul); }
  fieldset { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 16px 4px; margin: 0 0 16px; }
  legend { font-weight: 600; color: var(--azul); padding: 0 6px; }
  label { display: block; margin-bottom: 12px; }
  label span { display: block; font-weight: 600; font-size: 13px; }
  label small, p.nota { color: var(--gris); font-size: 13px; }
  input[type=text], input[type=password], input[type=email], input[type=number], select { width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; }
  .fila { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; }
  .casilla { display: flex; gap: 8px; align-items: flex-start; }
  .casilla span { font-weight: 400; }
  button { background: var(--azul); color: #fff; border: 0; border-radius: 8px; padding: 10px 18px; font: inherit; font-weight: 600; cursor: pointer; }
  .aviso { border-radius: 10px; padding: 12px 16px; margin-bottom: 16px; }
  .aviso.bien { background: #f0fdf4; border: 1px solid #bbf7d0; }
  .aviso.mal { background: #fef2f2; border: 1px solid #fecaca; }
  .aviso ul { margin: 6px 0 0; padding-left: 20px; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
  td, th { text-align: left; padding: 6px 8px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
  .ok { color: var(--verde); font-weight: 600; }
  .no { color: var(--rojo); font-weight: 600; }
  .ojo { color: var(--ambar); font-weight: 600; }
  code, .clave { font-family: Consolas, "Courier New", monospace; background: var(--fondo); padding: 2px 6px; border-radius: 6px; word-break: break-all; }
  .claves { background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 12px 16px; margin-bottom: 16px; }
</style>
</head>
<body>
<header>
  <h1>Desayunos GH · Instalación</h1>
  <p>Asistente de instalación entre ambientes (QAS y producción)</p>
</header>

<?php if ($terminado): ?>
<div class="marco" style="grid-template-columns: 1fr;">
  <main>
    <h2>Instalación terminada</h2>
    <p><span class="ok">✔</span> /instalar quedó bloqueado: desde ahora responde 404.</p>
    <p class="nota">El informe, sin claves, quedó en <code>storage\logs\instalacion-*.md</code>.</p>
    <h3>Lo que queda a mano</h3>
    <ul>
      <?php foreach ($asistente->pendientesAMano() as $titulo => $detalle): ?>
        <li><strong><?= e($titulo) ?>:</strong> <code><?= e($detalle) ?></code></li>
      <?php endforeach; ?>
    </ul>
  </main>
</div>

<?php elseif (! $autorizado): ?>
<div class="marco" style="grid-template-columns: 1fr; max-width: 520px;">
  <main>
    <h2>Entrar a la instalación</h2>
    <p class="nota">Solo el usuario instalador que se indicó en <code>instalar.ps1</code>. El código lo mostró ese script al terminar y sirve para esta instalación.</p>
    <?php if ($errorEntrada): ?><div class="aviso mal"><?= e($errorEntrada) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
      <input type="hidden" name="accion" value="entrar">
      <label><span>Usuario</span><input type="text" name="usuario" autocomplete="username" required autofocus></label>
      <label><span>Clave</span><input type="password" name="clave" autocomplete="current-password" required></label>
      <label><span>Código de instalación</span><input type="text" name="codigo" autocomplete="off" required placeholder="XXXX-XXXX-XXXX-XXXX"></label>
      <button type="submit">Entrar</button>
    </form>
  </main>
</div>

<?php else: ?>
<div class="marco">
  <nav aria-label="Pasos">
    <ol>
      <?php foreach (Asistente::PASOS as $n => $nombre): ?>
        <li class="<?= $asistente->hecho($n) ? 'hecho' : '' ?> <?= $n === $actual ? 'actual' : '' ?>"><?= $n ?>. <?= e($nombre) ?></li>
      <?php endforeach; ?>
    </ol>
  </nav>
  <main>
    <?php if ($resultado): ?>
      <div class="aviso <?= $resultado['ok'] ? 'bien' : 'mal' ?>" role="status">
        <strong>Paso <?= e($pasoResultado) ?> · <?= e(Asistente::PASOS[$pasoResultado] ?? '') ?>: <?= $resultado['ok'] ? 'hecho' : 'no se pudo' ?></strong>
        <?php if (! isset($resultado['pruebas'])): ?>
          <ul><?php foreach ($resultado['mensajes'] as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
      </div>
      <?php if (isset($resultado['pruebas'])): ?>
        <table>
          <thead><tr><th></th><th>Prueba</th><th>Resultado</th></tr></thead>
          <tbody>
          <?php foreach ($resultado['pruebas'] as $p): ?>
            <tr>
              <td class="<?= $p['ok'] ? 'ok' : ($p['obligatoria'] ? 'no' : 'ojo') ?>"><?= $p['ok'] ? '✔' : ($p['obligatoria'] ? '✘' : '!') ?></td>
              <td><?= e($p['nombre']) ?><?= $p['obligatoria'] ? '' : ' <small>(no bloquea)</small>' ?></td>
              <td><?= e($p['detalle']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($claves): ?>
      <div class="claves">
        <strong>Claves generadas: guárdalas ahora en tu gestor de claves. No se vuelven a mostrar.</strong>
        <table>
          <?php foreach ($claves as $cuenta => $clave): ?>
            <tr><td><?= e($cuenta) ?></td><td><span class="clave"><?= e($clave) ?></span></td></tr>
          <?php endforeach; ?>
        </table>
      </div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
      <input type="hidden" name="paso" value="<?= $actual ?>">

      <?php if ($actual === 1): ?>
        <h2>1. Requisitos</h2>
        <p class="nota">Revisados con el PHP de Apache, que es el que corre la aplicación. <code>instalar.ps1</code> ya revisó los de Windows.</p>
        <table>
          <?php foreach ($asistente->requisitos() as $r): ?>
            <tr><td class="<?= $r['ok'] ? 'ok' : 'no' ?>"><?= $r['ok'] ? '✔' : '✘' ?></td><td><?= e($r['nombre']) ?></td><td><?= e($r['detalle']) ?></td></tr>
          <?php endforeach; ?>
        </table>
        <button type="submit">Revisar y seguir</button>

      <?php elseif ($actual === 2): ?>
        <h2>2. Ambiente</h2>
        <fieldset><legend>Ambiente</legend>
          <div class="fila">
            <label><span>Ambiente</span>
              <select name="entorno">
                <option value="qas" <?= ($d['entorno'] ?? 'qas') === 'qas' ? 'selected' : '' ?>>QAS (correos y WhatsApp desviados)</option>
                <option value="production" <?= ($d['entorno'] ?? '') === 'production' ? 'selected' : '' ?>>Producción</option>
              </select></label>
            <label><span>Dirección del portal (APP_URL)</span><input type="text" name="app_url" value="<?= $valor('app_url', 'https://') ?>" required><small>Con https://. El QR y el correo la usan.</small></label>
          </div>
        </fieldset>
        <fieldset><legend>Correo que envía</legend>
          <div class="fila">
            <label><span>Servidor SMTP</span><input type="text" name="mail_host" value="<?= $valor('mail_host', 'smtp.gmail.com') ?>"><small>Vacío: los correos quedan en el log.</small></label>
            <label><span>Puerto</span><input type="text" name="mail_puerto" value="<?= $valor('mail_puerto', '587') ?>"></label>
            <label><span>Usuario</span><input type="text" name="mail_usuario" value="<?= $valor('mail_usuario') ?>"></label>
            <label><span>Clave (de aplicación)</span><input type="password" name="mail_clave" autocomplete="new-password"></label>
            <label><span>Remitente</span><input type="email" name="mail_remitente" value="<?= $valor('mail_remitente') ?>"></label>
            <label><span>Nombre del remitente</span><input type="text" name="mail_nombre" value="<?= $valor('mail_nombre', 'Control de Desayunos') ?>"></label>
          </div>
        </fieldset>
        <fieldset><legend>Desvío de pruebas (solo QAS; en producción quedan vacíos)</legend>
          <div class="fila">
            <label><span>Buzón de desvío</span><input type="email" name="desvio_correo" value="<?= $valor('desvio_correo') ?>"><small>Todo correo de QAS llega aquí.</small></label>
            <label><span>WhatsApp de desvío</span><input type="text" name="desvio_whatsapp" value="<?= $valor('desvio_whatsapp') ?>"><small>Número con código de país, sin +.</small></label>
          </div>
        </fieldset>
        <fieldset><legend>Usuario de soporte (administrador)</legend>
          <div class="fila">
            <label><span>Usuario</span><input type="text" name="admin_usuario" value="<?= $valor('admin_usuario') ?>" required></label>
            <label><span>Clave (12 caracteres o más)</span><input type="password" name="admin_clave" autocomplete="new-password" required minlength="12"><small>Se borra del .env al terminar el paso 6.</small></label>
          </div>
        </fieldset>
        <button type="submit">Guardar y seguir</button>

      <?php elseif ($actual === 3): ?>
        <h2>3. MySQL</h2>
        <p class="nota">Crea la base y dos cuentas: la dueña (solo para migrar) y la de la aplicación. Las claves de las dos se generan al azar.</p>
        <fieldset><legend>Servidor y cuenta root</legend>
          <div class="fila">
            <label><span>Servidor</span><input type="text" name="mysql_host" value="<?= $valor('mysql_host', '127.0.0.1') ?>"></label>
            <label><span>Puerto</span><input type="text" name="mysql_puerto" value="<?= $valor('mysql_puerto', '3306') ?>"></label>
            <label><span>Cuenta administradora</span><input type="text" name="mysql_root_usuario" value="root"></label>
            <label><span>Su clave</span><input type="password" name="mysql_root_clave" autocomplete="off"><small>Solo se usa en este paso. No se guarda.</small></label>
          </div>
        </fieldset>
        <fieldset><legend>Lo que se crea</legend>
          <div class="fila">
            <label><span>Base</span><input type="text" name="mysql_base" value="<?= $valor('mysql_base', 'ghdesayuno') ?>" required></label>
            <span></span>
            <label><span>Cuenta dueña</span><input type="text" name="mysql_dueno" value="<?= $valor('mysql_dueno', 'ghdesayuno_dueno') ?>" required></label>
            <label><span>Cuenta de la aplicación</span><input type="text" name="mysql_app" value="<?= $valor('mysql_app', 'ghdesayuno_app') ?>" required></label>
          </div>
        </fieldset>
        <button type="submit">Crear y seguir</button>

      <?php elseif ($actual === 4): ?>
        <h2>4. ICG (SQL Server)</h2>
        <p class="nota">Crea la base puente y el login de la aplicación, y corre los scripts de <code>database\icg</code>. La aplicación solo usa procedimientos firmados: no lee el ICG directo.</p>
        <fieldset><legend>Servidor y cuenta administradora</legend>
          <div class="fila">
            <label><span>Servidor</span><input type="text" name="icg_servidor" value="<?= $valor('icg_servidor') ?>" placeholder="localhost\INSTANCIA" required></label>
            <label><span>Puerto</span><input type="text" name="icg_puerto" value="<?= $valor('icg_puerto') ?>"><small>Vacío si la instancia usa su puerto propio.</small></label>
            <label><span>Autenticación</span>
              <select name="icg_auth">
                <option value="sql" <?= ($d['icg_auth'] ?? 'sql') === 'sql' ? 'selected' : '' ?>>Cuenta SQL (recomendado)</option>
                <option value="windows" <?= ($d['icg_auth'] ?? '') === 'windows' ? 'selected' : '' ?>>Windows, con la cuenta que corre Apache</option>
              </select></label>
            <span></span>
            <label><span>Cuenta administradora</span><input type="text" name="icg_admin" value="<?= $valor('icg_admin', 'sa') ?>"></label>
            <label><span>Su clave</span><input type="password" name="icg_admin_clave" autocomplete="off"><small>Solo se usa en este paso. No se guarda.</small></label>
          </div>
          <label class="casilla"><input type="checkbox" name="icg_confiar" value="1" <?= $marcado('icg_confiar', true) ?>><span>Confiar en el certificado del SQL Server (si usa uno propio, como el de Windows por defecto)</span></label>
        </fieldset>
        <fieldset><legend>Bases y cuenta</legend>
          <div class="fila">
            <label><span>Base del ICG</span><input type="text" name="icg_base" value="<?= $valor('icg_base') ?>" required placeholder="GESTION_..."></label>
            <label><span>Base puente (se crea)</span><input type="text" name="icg_puente" value="<?= $valor('icg_puente', 'GH_DESAYUNO_ICG') ?>" required></label>
            <label><span>Login de la aplicación (se crea)</span><input type="text" name="icg_lectura" value="<?= $valor('icg_lectura', 'gh_desayunos_lectura') ?>" required></label>
          </div>
        </fieldset>
        <fieldset><legend>Datos del hotel en el ICG</legend>
          <div class="fila">
            <label><span>Hotel (ICG_ID_HOTEL)</span><input type="text" name="icg_id_hotel" value="<?= $valor('icg_id_hotel', '1') ?>"></label>
            <label><span>Serie (ICG_SERIE)</span><input type="text" name="icg_serie" value="<?= $valor('icg_serie', 'AFAA') ?>"></label>
            <label><span>Código del dólar (ICG_MONEDA_DOLAR)</span><input type="text" name="icg_moneda" value="<?= $valor('icg_moneda', '2') ?>"><small>Se muestran sus últimas cotizaciones para confirmarlo.</small></label>
          </div>
        </fieldset>
        <label class="casilla"><input type="checkbox" name="icg_autorizacion" value="1" <?= $marcado('icg_autorizacion') ?>><span><strong>Tengo la autorización del cliente</strong> para instalar la carta blanca (<code>03</code>: agrega un campo a las reservas) y el aviso inmediato (<code>04</code>: una tabla y un disparador en el ICG).</span></label>
        <button type="submit">Crear, instalar y seguir</button>

      <?php elseif ($actual === 5): ?>
        <h2>5. Archivo .env</h2>
        <p class="nota">Escribe el <code>.env</code> de esta carpeta con lo de los pasos 2 a 4 y una <code>APP_KEY</code> nueva. Si ya hay uno, primero lo copia a <code>.env.bak-&lt;fecha&gt;</code>. Después muestra las claves generadas una sola vez.</p>
        <button type="submit">Escribir el .env</button>

      <?php elseif ($actual === 6): ?>
        <h2>6. Base de la aplicación</h2>
        <p class="nota">Con la cuenta dueña: <code>migrate</code> y <code>db:seed</code> (hotel, periodo y usuario de soporte, sin datos inventados). Después da los permisos de la cuenta de la aplicación (en <code>auditoria</code> solo leer y agregar), borra <code>ADMIN_PASSWORD</code> del .env y corre <code>optimize</code>.</p>
        <button type="submit">Migrar y seguir</button>

      <?php elseif ($actual === 7): ?>
        <h2>7. Pruebas</h2>
        <p class="nota">Las marcadas como obligatorias deben salir bien para terminar.</p>
        <label><span>Enviar un correo de prueba a</span><input type="email" name="correo_prueba" value=""><small>En QAS llega al buzón de desvío.</small></label>
        <button type="submit">Probar</button>

      <?php else: ?>
        <h2>8. Terminar</h2>
        <p>Todo lo que el asistente puede hacer está hecho. Esto queda a mano (pide administrador de Windows):</p>
        <ul>
          <?php foreach ($asistente->pendientesAMano() as $titulo => $detalle): ?>
            <li><strong><?= e($titulo) ?>:</strong> <code><?= e($detalle) ?></code></li>
          <?php endforeach; ?>
        </ul>
        <p class="nota">Al terminar, <code>/instalar</code> se bloquea y responde 404. Para volver a usarlo habría que borrar <code>storage\instalado.lock</code> y correr de nuevo <code>instalar.ps1</code>.</p>
        <button type="submit">Terminar y bloquear</button>
      <?php endif; ?>
    </form>
  </main>
</div>
<?php endif; ?>
</body>
</html>
