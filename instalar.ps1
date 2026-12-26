<#
.SYNOPSIS
  Arranque del asistente de instalación de Desayunos GH (Fase 4.10, docs/PROPUESTA-FASE-4.10.md).

.DESCRIPTION
  1. Revisa todos los requisitos del servidor y se detiene si alguno falla.
  2. Clona la etiqueta pedida del repositorio en la carpeta de destino.
  3. composer install --no-dev, npm ci, npm run build y el archivo VERSION.
  4. Anota dónde están php.exe y sqlcmd, pide el usuario instalador (jsantana) y su clave
     (guarda solo su bcrypt) y genera el código de un solo uso de /instalar.

  Después se sigue en el navegador: http://localhost/<carpeta>/public/instalar/

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File .\instalar.ps1 -SoloRevisar -InstanciaIcg "localhost\ICG"
  powershell -ExecutionPolicy Bypass -File .\instalar.ps1 -Etiqueta v0.1-fase-4.10 -InstanciaIcg "localhost\ICG"
#>
param(
    [string] $Repositorio = 'https://github.com/jfsantana/GHDesayuno.git',
    [string] $Etiqueta = '',
    [string] $Carpeta = 'C:\wamp64\www\GHDesayuno',
    [string] $InstanciaIcg = '',
    [switch] $SoloRevisar
)

$ErrorActionPreference = 'Stop'
$requisitos = New-Object System.Collections.Generic.List[object]

function Agregar-Requisito([string] $nombre, [bool] $ok, [string] $detalle) {
    $requisitos.Add([pscustomobject]@{ Estado = $(if ($ok) { 'OK' } else { 'FALTA' }); Requisito = $nombre; Detalle = $detalle })
}

function Buscar-Comando([string] $nombre, [string[]] $alternativas) {
    $comando = Get-Command $nombre -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($comando) { return $comando.Source }
    foreach ($patron in $alternativas) {
        $encontrado = Get-ChildItem -Path $patron -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1
        if ($encontrado) { return $encontrado.FullName }
    }
    return $null
}

Write-Host ''
Write-Host 'Desayunos GH · arranque de la instalación' -ForegroundColor Cyan
Write-Host '1. Requisitos del servidor' -ForegroundColor Cyan

# --- PHP de la consola y el de Apache ---------------------------------------------------------
$extensiones = @('bcmath', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'zip', 'sqlsrv', 'pdo_sqlsrv')
# Primero el PHP de Wampserver (el mismo que usa Apache); si no está, el del PATH.
$php = Get-ChildItem -Path 'C:\wamp64\bin\php\php8.3*\php.exe' -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName
if (-not $php) { $php = Buscar-Comando 'php' @() }

if (-not $php) {
    Agregar-Requisito 'PHP 8.3 (consola)' $false 'No está. Instala Wampserver con PHP 8.3 de 64 bits y agrega su carpeta al PATH.'
} else {
    $info = (& $php -r "echo PHP_VERSION, '|', PHP_INT_SIZE * 8;") -join ''
    $partes = $info.Split('|')
    $versionOk = ([version] ($partes[0] -replace '[^0-9.].*$', '')) -ge [version] '8.3.0' -and $partes[1] -eq '64'
    Agregar-Requisito 'PHP 8.3 de 64 bits (consola)' $versionOk "PHP $($partes[0]) de $($partes[1]) bits en $php"

    $cargadas = (& $php -m) | ForEach-Object { $_.Trim().ToLower() }
    foreach ($ext in $extensiones) {
        Agregar-Requisito "Extensión $ext (consola)" ($cargadas -contains $ext) $(if ($cargadas -contains $ext) { 'Activa.' } else { 'Actívala en ' + (Join-Path (Split-Path $php) 'php.ini') })
    }

    $iniApache = Join-Path (Split-Path $php) 'phpForApache.ini'
    if (-not (Test-Path $iniApache)) {
        Agregar-Requisito 'php.ini de Apache' $false "No está $iniApache (Wampserver lo usa para Apache)."
    } else {
        $deApache = ((& $php -c $iniApache -r "echo implode(',', array_map('strtolower', get_loaded_extensions())), '|', ini_get('memory_limit');") -join '').Split('|')
        $listaApache = $deApache[0].Split(',')
        foreach ($ext in $extensiones) {
            Agregar-Requisito "Extensión $ext (Apache)" ($listaApache -contains $ext) $(if ($listaApache -contains $ext) { 'Activa.' } else { "Actívala en $iniApache y reinicia Apache." })
        }
        $memoria = $deApache[1]
        $bytes = 0
        if ($memoria -eq '-1') { $bytes = [int64]::MaxValue }
        elseif ($memoria -match '^(\d+)([KMG]?)$') {
            $bytes = [int64] $Matches[1] * $(switch ($Matches[2]) { 'G' { 1GB } 'M' { 1MB } 'K' { 1KB } default { 1 } })
        }
        Agregar-Requisito 'memory_limit de 512M o más (Apache)' ($bytes -ge 512MB) "Encontrado: $memoria en $iniApache"
    }
}

# --- Driver ODBC 18 ---------------------------------------------------------------------------
$odbc = Get-OdbcDriver -Platform '64-bit' -ErrorAction SilentlyContinue | Where-Object Name -eq 'ODBC Driver 18 for SQL Server'
Agregar-Requisito 'Microsoft ODBC Driver 18 for SQL Server' ([bool] $odbc) $(if ($odbc) { 'Instalado.' } else { 'Instálalo (64 bits) desde el sitio de Microsoft.' })

# --- Herramientas -----------------------------------------------------------------------------
$git = Buscar-Comando 'git' @('C:\Program Files\Git\cmd\git.exe')
Agregar-Requisito 'Git' ([bool] $git) $(if ($git) { $git } else { 'Instala Git para Windows.' })

$composer = Buscar-Comando 'composer' @('C:\ProgramData\ComposerSetup\bin\composer.bat')
Agregar-Requisito 'Composer' ([bool] $composer) $(if ($composer) { $composer } else { 'Instala Composer (usa el php.exe de Wamp).' })

$node = Buscar-Comando 'node' @('C:\Program Files\nodejs\node.exe')
$nodeOk = $false
$nodeDetalle = 'Instala Node 20 o superior (trae npm).'
if ($node) {
    $nodeVersion = (& $node -v).Trim()
    $nodeOk = [int] ($nodeVersion.TrimStart('v').Split('.')[0]) -ge 20
    $nodeDetalle = "$nodeVersion en $node"
}
Agregar-Requisito 'Node 20 o superior' $nodeOk $nodeDetalle

$npm = Buscar-Comando 'npm' @('C:\Program Files\nodejs\npm.cmd')
Agregar-Requisito 'npm' ([bool] $npm) $(if ($npm) { $npm } else { 'Viene con Node.' })

$sqlcmd = Buscar-Comando 'sqlcmd' @(
    'C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\*\Tools\Binn\SQLCMD.EXE',
    'C:\Program Files\Microsoft SQL Server\*\Tools\Binn\SQLCMD.EXE'
)
Agregar-Requisito 'sqlcmd' ([bool] $sqlcmd) $(if ($sqlcmd) { $sqlcmd } else { 'Instala las herramientas de línea de comandos de SQL Server.' })

# --- Servicios --------------------------------------------------------------------------------
$apache = Get-Service -ErrorAction SilentlyContinue | Where-Object { $_.Name -like 'wampapache*' -and $_.Status -eq 'Running' }
Agregar-Requisito 'Apache de Wampserver corriendo' ([bool] $apache) $(if ($apache) { $apache[0].Name } else { 'Inicia Wampserver.' })

$mysql = Get-Service -ErrorAction SilentlyContinue | Where-Object { $_.Name -like 'wampmysqld*' -and $_.Status -eq 'Running' }
Agregar-Requisito 'MySQL de Wampserver corriendo' ([bool] $mysql) $(if ($mysql) { $mysql[0].Name } else { 'Inicia Wampserver (servicio wampmysqld64).' })

if ($InstanciaIcg -eq '') {
    $InstanciaIcg = Read-Host 'Servidor del SQL Server del ICG (por ejemplo localhost\INSTANCIA)'
}
$sqlOk = $false
$sqlDetalle = 'No se indicó.'
if ($InstanciaIcg -ne '') {
    $partesSql = $InstanciaIcg.Split('\')
    $equipo = $partesSql[0].Split(',')[0]
    $local = @('localhost', '.', '(local)', '127.0.0.1', $env:COMPUTERNAME) -contains $equipo
    if ($local) {
        $servicio = $(if ($partesSql.Count -gt 1) { 'MSSQL$' + $partesSql[1] } else { 'MSSQLSERVER' })
        $sqlServicio = Get-Service -Name $servicio -ErrorAction SilentlyContinue
        $sqlOk = $sqlServicio -and $sqlServicio.Status -eq 'Running'
        $sqlDetalle = $(if ($sqlOk) { "Servicio $servicio corriendo." } else { "El servicio $servicio no existe o no está corriendo." })
    } else {
        $puerto = $(if ($partesSql[0].Contains(',')) { [int] $partesSql[0].Split(',')[1] } else { 1433 })
        $sqlOk = Test-NetConnection -ComputerName $equipo -Port $puerto -InformationLevel Quiet -WarningAction SilentlyContinue
        $sqlDetalle = $(if ($sqlOk) { "$equipo responde en el puerto $puerto." } else { "$equipo no responde en el puerto $puerto." })
    }
}
Agregar-Requisito 'SQL Server del ICG' $sqlOk $sqlDetalle

# --- Windows y carpeta ------------------------------------------------------------------------
$zona = (Get-TimeZone).Id
Agregar-Requisito 'Zona horaria America/Caracas' ($zona -eq 'Venezuela Standard Time') "Encontrada: $zona"

if (-not $SoloRevisar) {
    $carpetaOk = (-not (Test-Path $Carpeta)) -or (-not (Get-ChildItem -Path $Carpeta -Force -ErrorAction SilentlyContinue))
    Agregar-Requisito 'Carpeta de destino libre' $carpetaOk $(if ($carpetaOk) { $Carpeta } else { "$Carpeta ya tiene archivos: el asistente solo instala en limpio." })
    Agregar-Requisito 'Etiqueta a instalar' ($Etiqueta -ne '') $(if ($Etiqueta -ne '') { $Etiqueta } else { 'Pásala con -Etiqueta (por ejemplo v0.1-fase-4.10).' })
}

$requisitos | Format-Table -AutoSize -Wrap | Out-String -Width 200 | Write-Host
$faltan = @($requisitos | Where-Object Estado -eq 'FALTA')

if ($faltan.Count -gt 0) {
    Write-Host "Faltan $($faltan.Count) requisito(s). Corrígelos y vuelve a correr el script: no se instaló nada." -ForegroundColor Red
    exit 1
}

Write-Host 'Todos los requisitos están.' -ForegroundColor Green
if ($SoloRevisar) { exit 0 }

# --- 2. Código --------------------------------------------------------------------------------
Write-Host ''
Write-Host "2. Código: $Repositorio, etiqueta $Etiqueta" -ForegroundColor Cyan
$argumentos = @()
$privado = Read-Host '¿El repositorio es privado? (s/N)'
if ($privado -match '^[sS]') {
    $seguro = Read-Host 'Token de GitHub de solo lectura (no se guarda)' -AsSecureString
    $plano = [Runtime.InteropServices.Marshal]::PtrToStringBSTR([Runtime.InteropServices.Marshal]::SecureStringToBSTR($seguro))
    $basico = [Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes("x-access-token:$plano"))
    $argumentos += @('-c', "http.extraHeader=AUTHORIZATION: basic $basico")
    $plano = $null
}
$argumentos += @('clone', '--depth', '1', '--branch', $Etiqueta, $Repositorio, $Carpeta)
& $git @argumentos
$basico = $null
if ($LASTEXITCODE -ne 0) { Write-Host 'No se pudo clonar. Revisa la etiqueta, la dirección y el token.' -ForegroundColor Red; exit 1 }

# --- 3. Paquetes y compilado ------------------------------------------------------------------
Write-Host ''
Write-Host '3. Paquetes y archivos compilados' -ForegroundColor Cyan
Push-Location $Carpeta
try {
    & $composer install --no-dev --optimize-autoloader --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'composer install falló.' }
    & $npm ci
    if ($LASTEXITCODE -ne 0) { throw 'npm ci falló.' }
    & $npm run build
    if ($LASTEXITCODE -ne 0) { throw 'npm run build falló.' }
    Set-Content -Path (Join-Path $Carpeta 'VERSION') -Value $Etiqueta -Encoding ascii -NoNewline
} catch {
    Write-Host $_ -ForegroundColor Red
    exit 1
} finally {
    Pop-Location
}

# --- 4. Rutas y código de un solo uso ---------------------------------------------------------
$instalacion = Join-Path $Carpeta 'storage\instalacion'
New-Item -ItemType Directory -Force -Path $instalacion | Out-Null
[pscustomobject]@{ php = $php; sqlcmd = $sqlcmd } | ConvertTo-Json | Set-Content -Path (Join-Path $instalacion 'rutas.json') -Encoding ascii

# Usuario instalador: el único que puede entrar a /instalar (pedido de Jesús). Solo se guarda el bcrypt de su clave.
Write-Host ''
Write-Host '4. Usuario instalador de /instalar' -ForegroundColor Cyan
$usuarioInstalador = Read-Host 'Usuario instalador [jsantana]'
if ($usuarioInstalador -eq '') { $usuarioInstalador = 'jsantana' }
do {
    $c1 = [Runtime.InteropServices.Marshal]::PtrToStringBSTR([Runtime.InteropServices.Marshal]::SecureStringToBSTR((Read-Host 'Clave del instalador' -AsSecureString)))
    $c2 = [Runtime.InteropServices.Marshal]::PtrToStringBSTR([Runtime.InteropServices.Marshal]::SecureStringToBSTR((Read-Host 'Repítela' -AsSecureString)))
    $claveOk = ($c1 -eq $c2) -and ($c1.Length -ge 8)
    if (-not $claveOk) { Write-Host 'No coinciden o tiene menos de 8 caracteres. Otra vez.' -ForegroundColor Yellow }
} until ($claveOk)
# La clave va por la entrada estándar (en UTF-8), no por la línea de comandos.
$OutputEncoding = New-Object System.Text.UTF8Encoding $false
$hash = ($c1 | & $php -r 'echo password_hash(rtrim(stream_get_contents(STDIN), chr(13).chr(10)), PASSWORD_BCRYPT);') -join ''
$c1 = $null; $c2 = $null
if (-not $hash.StartsWith('$2y$')) { Write-Host 'No se pudo guardar la clave del instalador.' -ForegroundColor Red; exit 1 }
[pscustomobject]@{ usuario = $usuarioInstalador; hash = $hash } | ConvertTo-Json | Set-Content -Path (Join-Path $instalacion 'instalador.json') -Encoding ascii

$letras = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'
$azar = New-Object byte[] 16
[Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($azar)
$codigo = (0..3 | ForEach-Object { $g = $_; -join (0..3 | ForEach-Object { $letras[$azar[$g * 4 + $_] % $letras.Length] }) }) -join '-'
$sha = [Security.Cryptography.SHA256]::Create()
$resumen = -join ($sha.ComputeHash([Text.Encoding]::ASCII.GetBytes($codigo)) | ForEach-Object { $_.ToString('x2') })
Set-Content -Path (Join-Path $instalacion 'codigo.sha256') -Value $resumen -Encoding ascii -NoNewline

$www = 'C:\wamp64\www\'
$direccion = '(configura el vhost de Apache)/instalar/'
if ($Carpeta.StartsWith($www, [StringComparison]::OrdinalIgnoreCase)) {
    $direccion = 'http://localhost/' + ($Carpeta.Substring($www.Length) -replace '\\', '/') + '/public/instalar/'
}

Write-Host ''
Write-Host 'Listo. Sigue en el navegador de este servidor:' -ForegroundColor Green
Write-Host "  $direccion"
Write-Host "  Entra con el usuario $usuarioInstalador, su clave y este código de instalación: $codigo" -ForegroundColor Yellow
