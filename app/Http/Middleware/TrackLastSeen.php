<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registra l'ultima attività dell'utente collegato, per "Ultima attività" e "Collegati ora".
 */
class TrackLastSeen
{
    /** Al massimo una scrittura al minuto per utente */
    private const THROTTLE_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && (!$user->last_seen_at || $user->last_seen_at->lt(now()->subSeconds(self::THROTTLE_SECONDS)))) {
            // Aggiornamento diretto: non tocca updated_at e non scatena eventi del modello
            DB::table('users')->where('id', $user->id)->update(['last_seen_at' => now()]);
        }

        return $next($request);
    }
}
