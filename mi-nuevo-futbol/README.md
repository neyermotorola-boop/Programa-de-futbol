<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Docker y respaldos (información segura)

**Con Docker en tu computador o servidor**

```
copy docker.env.example docker.env      # edita las claves (APP_KEY, DB_PASSWORD, ...)
docker compose -f docker-compose.prod.yml --env-file docker.env up -d --build
```

Toda la información vive en volúmenes de Docker (`mysql-data`, `uploads`, `respaldos`). Sobreviven a
actualizar, reconstruir la imagen y reiniciar. Solo se borran con `docker compose down -v`: **nunca uses `-v`**.

**Respaldos**

- Cada día a las 3 a. m. se guarda un respaldo completo (se conservan los últimos 14) en `storage/app/respaldos`.
- El superadmin puede descargar uno al momento con el botón **Descargar respaldo** de su panel.
- A mano: `php artisan respaldo:crear` (en Docker: `docker compose -f docker-compose.prod.yml exec app php artisan respaldo:crear`).
- Sacar el último respaldo del contenedor a tu PC:
  `docker compose -f docker-compose.prod.yml cp app:/var/www/html/storage/app/respaldos ./respaldos`
- Restaurar (reemplaza TODA la información actual): `php artisan migrate --force` y luego
  `php artisan respaldo:restaurar ruta/del/respaldo.json.gz`.

Guarda copias del respaldo **fuera** del servidor (tu PC, Google Drive): un respaldo en el mismo disco no sirve si el disco falla.

**Fotos:** solo se usan los logos (se guardan dentro de la base de datos, así que entran en el respaldo).
La foto del diseño de uñas está apagada (`DISENOS_ACTIVOS=false`).

**Copia de la base real (Vercel) en Docker**

Vercel guarda los datos en una base de datos externa. Docker no se "conecta" a Vercel: trae una copia de esa base.
Pon en `docker.env` las variables `PROD_DB_*` (se copian de Vercel → Settings → Environment Variables; mejor con un usuario de solo lectura) y:

- Cada día a las 3:30 a. m. Docker descarga una copia a su volumen de respaldos.
- A mano: `docker compose -f docker-compose.prod.yml exec app php artisan respaldo:traer-produccion`
- Además dejarla cargada en la base local de Docker: agrega `--cargar-local` (nunca escribe en producción).

**Respaldo nocturno por correo (Vercel → tu correo → Docker)**

1. GitHub Actions (`.github/workflows/respaldo-diario.yml`) llama cada noche a `/cron/respaldo` de la página, con una clave.
2. La página genera el respaldo y lo envía por correo, adjunto, a `RESPALDO_EMAIL` (o, si no está, a `SUPERADMIN_EMAIL`).
3. Variables en Vercel: `CRON_SECRET` (una clave larga) y, si quieres otro destino, `RESPALDO_EMAIL`. El correo debe estar configurado (`MAIL_MAILER` distinto de `log`).
4. En GitHub: secreto `CRON_SECRET` con la misma clave. Se puede probar a mano en la pestaña Actions → "Respaldo diario por correo" → Run workflow.
5. Para cargar un respaldo recibido en Docker: `.\docker\restaurar-respaldo.ps1 "C:\ruta\respaldo-....json.gz"`.
