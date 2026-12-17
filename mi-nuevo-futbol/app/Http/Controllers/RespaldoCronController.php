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

        if (! $destino) {
            return response()->json(['ok' => false, 'error' => 'Falta RESPALDO_EMAIL (o SUPERADMIN_EMAIL).'], 503);
        }
        if (config('mail.default') === 'log') {
            return response()->json(['ok' => false, 'error' => 'El correo no está configurado (MAIL_MAILER=log): el respaldo no se puede enviar.'], 503);
        }

        $ruta = null;
        try {
            $ruta = Respaldo::crear();
            Mail::to($destino)->send(new RespaldoDiario($ruta));

            return response()->json(['ok' => true, 'kb' => round(filesize($ruta) / 1024, 1)]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'error' => 'No se pudo generar o enviar el respaldo.'], 500);
        } finally {
            // En el servidor no se deja copia: la copia segura es la del correo
            if ($ruta && is_file($ruta)) {
                @unlink($ruta);
            }
        }
    }
}
