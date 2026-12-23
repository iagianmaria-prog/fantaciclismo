<?php

namespace App\Http\Controllers;

use App\Models\StageRace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StageRaceController extends Controller
{
    public function show(StageRace $stageRace)
    {
        $team = Auth::user()->playerTeam;
        $lineup = $stageRace->getLineupForTeam($team);

        // Crediti della squadra in ogni tappa: risultati più bonus, dalla formazione unica
        $races = $stageRace->races()
            ->with(['lineups' => fn ($q) => $q->where('player_team_id', $team->id)])
            ->orderByRaw('stage_number is null')
            ->orderBy('stage_number')
            ->get()
            ->map(fn ($race) => [
                'race' => $race,
                'credits' => $race->lineups->first()?->calculateCreditsEarned() ?? 0,
                'has_results' => $race->hasResults() || $race->bonuses()->exists(),
            ]);

        return view('stage-races.show', [
            'stageRace' => $stageRace,
            'team' => $team,
            'lineup' => $lineup,
            'races' => $races,
            'totalCredits' => $races->sum('credits'),
        ]);
    }

    public function lineup(StageRace $stageRace)
    {
        if (!$stageRace->isLineupOpen() || !$stageRace->hasGeneratedStages()) {
            return redirect()->route('stage-races.show', $stageRace)
                ->with('error', 'La formazione per questa corsa non si può più modificare.');
        }

        $team = Auth::user()->playerTeam;
        $lineup = $stageRace->getLineupForTeam($team);

        return view('stage-races.lineup', [
            'stageRace' => $stageRace,
            'availableRiders' => $team->riders()->with('category')->get(),
            'selectedRiderIds' => $lineup ? $lineup->riders->pluck('id')->toArray() : [],
            'maxRiders' => $stageRace->lineup_size,
        ]);
    }

    public function saveLineup(Request $request, StageRace $stageRace)
    {
        if (!$stageRace->isLineupOpen() || !$stageRace->hasGeneratedStages()) {
            return redirect()->route('stage-races.show', $stageRace)
                ->with('error', 'La formazione per questa corsa non si può più modificare.');
        }

        $request->validate([
            'riders' => 'required|array|min:1|max:' . $stageRace->lineup_size,
            'riders.*' => 'integer|distinct',
        ]);

        $team = Auth::user()->playerTeam;
        $riderIds = array_map('intval', $request->riders);

        if ($team->riders()->whereIn('id', $riderIds)->count() !== count($riderIds)) {
            return back()->with('error', 'Alcuni corridori selezionati non appartengono alla tua squadra.');
        }

        $stageRace->saveLineup($team, $riderIds);

        return redirect()->route('stage-races.show', $stageRace)
            ->with('status', 'Formazione salvata: vale per tutte le tappe e le classifiche finali.');
    }
}
