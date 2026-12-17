# Restaura en Docker un respaldo descargado (el que llega por correo o el del botón "Descargar respaldo").
# Uso:  .\docker\restaurar-respaldo.ps1 "C:\Users\TU\Downloads\respaldo-20261217-030001.json.gz"
param([Parameter(Mandatory = $true)][string]$Archivo)

if (-not (Test-Path $Archivo)) { Write-Error "No existe el archivo: $Archivo"; exit 1 }
$compose = @('compose', '-p', 'mi-nuevo-futbol', '-f', 'docker-compose.prod.yml', '--env-file', 'docker.env')
$nombre = Split-Path $Archivo -Leaf

docker @compose cp $Archivo "app:/var/www/html/storage/app/respaldos/$nombre"
docker @compose exec -T app php artisan migrate --force
docker @compose exec -T app php artisan respaldo:restaurar "/var/www/html/storage/app/respaldos/$nombre" --force
Write-Host "Listo: el respaldo quedo cargado en Docker."
