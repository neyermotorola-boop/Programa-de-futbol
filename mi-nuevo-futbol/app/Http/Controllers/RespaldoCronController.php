<?php

namespace App\Http\Controllers;

use App\Mail\RespaldoDiario;
use App\Services\Respaldo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Respaldo nocturno: una tarea programada (GitHub Actions o Vercel Cron) llama a esta dirección con la clave
 * CRON_SECRET; el sistema genera el respaldo y lo envía por correo.
 */
class RespaldoCronController extends Controller
{
    public function __invoke(Request $request)
    {
        $secreto = (string) config('canchas.cron_secret');
        $destino = config('canchas.respaldo_email');

        // Sin clave configurada la dirección no existe
        abort_if($secreto === '', 404);
        // La clave solo se acepta en la cabecera (en la dirección quedaría escrita en los registros)
        abort_unless(hash_equals($secreto, (string) $request->bearerToken()), 403);

        // ?modo=archivo: en vez de enviarlo por correo, devuelve el archivo (lo guarda quien llama, p. ej. GitHub)
        if ($request->query('modo') === 'archivo') {
            $ruta = null;
            try {
                $ruta = Respaldo::crear();

                return response(file_get_contents($ruta), 200, [
                    'Content-Type' => 'application/gzip',
                    'Content-Disposition' => 'attachment; filename="' . basename($ruta) . '"',
                ]);
            } catch (Throwable $e) {
                report($e);

                return response()->json(['ok' => false, 'error' => 'Falló generando el respaldo.', 'detalle' => class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 300)], 500);
            } finally {
                if ($ruta && is_file($ruta)) {
                    @unlink($ruta);
                }
            }
        }

        if (! $destino) {
            return response()->json(['ok' => false, 'error' => 'Falta RESPALDO_EMAIL (o SUPERADMIN_EMAIL).'], 503);
        }
        if (config('mail.default') === 'log') {
            return response()->json(['ok' => false, 'error' => 'El correo no está configurado (MAIL_MAILER=log): el respaldo no se puede enviar.'], 503);
        }

        $ruta = null;
        $paso = 'generando el respaldo';
        // Si PHP muere de golpe (memoria, tiempo), al menos queda escrito en el registro de Vercel
        register_shutdown_function(function () use (&$paso) {
            $e = error_get_last();
            if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) {
                error_log("RESPALDO fatal ({$paso}): {$e['message']}");
            }
        });

        try {
            $ruta = Respaldo::crear();
            $paso = 'enviando el correo';
            Mail::to($destino)->send(new RespaldoDiario($ruta));

            return response()->json(['ok' => true, 'kb' => round(filesize($ruta) / 1024, 1), 'destino' => $destino]);
        } catch (Throwable $e) {
            report($e);

            // Quien llega aquí ya mostró la clave secreta, así que se le explica el motivo real
            return response()->json([
                'ok' => false,
                'error' => "Falló {$paso}.",
                'detalle' => class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 300),
            ], 500);
        } finally {
            // En el servidor no se deja copia: la copia segura es la del correo
            if ($ruta && is_file($ruta)) {
                @unlink($ruta);
            }
        }
    }
}
