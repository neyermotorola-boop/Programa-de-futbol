# Restaura en Docker un respaldo: el .json.gz del boton "Descargar respaldo", o el .json.gz.enc cifrado que guarda GitHub.
# Uso:  .\docker\restaurar-respaldo.ps1 "C:\Users\TU\Downloads\respaldo-20261217.json.gz.enc" -Clave "tu-clave-de-respaldo"
param(
    [Parameter(Mandatory = $true)][string]$Archivo,
    [string]$Clave
)

if (-not (Test-Path $Archivo)) { Write-Error "No existe el archivo: $Archivo"; exit 1 }

if ($Archivo.EndsWith('.enc')) {
    if (-not $Clave) { Write-Error "El archivo esta cifrado: agrega -Clave 'tu-clave'"; exit 1 }
    $openssl = (Get-Command openssl -ErrorAction SilentlyContinue).Source
    if (-not $openssl) { $openssl = 'C:\Program Files\Git\usr\bin\openssl.exe' }
    if (-not (Test-Path $openssl)) { Write-Error "No se encontro openssl (viene con Git for Windows)"; exit 1 }
    $plano = [System.IO.Path]::Combine([System.IO.Path]::GetTempPath(), [System.IO.Path]::GetFileName($Archivo).Replace('.enc', ''))
    $env:CLAVE_RESPALDO = $Clave
    & $openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -in $Archivo -out $plano -pass env:CLAVE_RESPALDO
    Remove-Item Env:CLAVE_RESPALDO
    if ($LASTEXITCODE -ne 0) { Write-Error "No se pudo descifrar: la clave no es correcta"; exit 1 }
    $Archivo = $plano
}

$compose = @('compose', '-p', 'mi-nuevo-futbol', '-f', 'docker-compose.prod.yml', '--env-file', 'docker.env')
$nombre = Split-Path $Archivo -Leaf

docker @compose cp $Archivo "app:/var/www/html/storage/app/respaldos/$nombre"
docker @compose exec -T app php artisan migrate --force
docker @compose exec -T app php artisan respaldo:restaurar "/var/www/html/storage/app/respaldos/$nombre" --force
Write-Host "Listo: el respaldo quedo cargado en Docker."
