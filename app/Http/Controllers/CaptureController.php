<?php

namespace App\Http\Controllers;

use App\Helpers\UserLogHelper;
use App\Models\Capture;
use App\Models\CaptureReleve;
use App\Services\CaptureService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Captures de la situation (permission capturer-situation, vérifiée sur les routes). */
class CaptureController extends Controller
{
    public function index(Request $request)
    {
        $annee = $request->integer('annee') ?: null;

        return view('captures.index', [
            'captures' => Capture::when($annee, fn ($q) => $q
                ->where('date_situation', '>=', sprintf('%04d-01-01', $annee))
                ->where('date_situation', '<', sprintf('%04d-01-01', $annee + 1)))
                ->orderByDesc('date_situation')->orderByDesc('id')->paginate(20)->withQueryString(),
            'annee' => $annee,
            'annees' => $this->annees(),
        ]);
    }

    public function store(Request $request, CaptureService $service)
    {
        $donnees = $request->validate([
            'libelle' => ['required', 'string', 'max:150'],
            'jour' => ['required', Rule::in(['aujourdhui', 'hier'])],
        ], [], ['libelle' => 'nom de la capture']);

        @set_time_limit(300);
        try {
            $capture = $service->prendre(
                $donnees['libelle'],
                $donnees['jour'] === 'hier' ? now()->subDay() : now(),
                $request->user()
            );
        } catch (RuntimeException $e) {
            // Les erreurs de base héritent aussi de RuntimeException : leur détail ne s'affiche pas
            if ($e::class !== RuntimeException::class) {
                report($e);

                return back()->withInput()->with('error', 'La capture a échoué et rien n\'a été enregistré. Réessayez.');
            }

            return back()->withInput()->with('error', $e->getMessage());
        }

        UserLogHelper::log_user_activity('Capture_situation', "Capture n° {$capture->id} « {$capture->libelle} » au {$capture->date_situation->format('d/m/Y')}");

        return redirect()->route('captures.show', $capture)->with('success', 'Capture enregistrée.');
    }

    public function show(Request $request, Capture $capture)
    {
        $autres = Capture::where('id', '!=', $capture->id)->orderByDesc('date_situation')->orderByDesc('id')
            ->limit(60)->get(['id', 'libelle', 'date_situation']);
        $reference = $request->filled('avec') ? Capture::findOrFail($request->integer('avec')) : null;

        $agents = DB::table('capture_indicateurs')
            ->where('capture_id', $capture->id)->whereNotNull('agent_id')
            ->whereIn('code', ['encours', 'risque_30', 'depots_dus', 'collecte_totale'])
            ->whereIn('periode', ['situation', 'annee'])
            ->get()->groupBy('agent_id');
        $noms = DB::table('users')->whereIn('id', $agents->keys())->get(['id', 'name', 'postnom'])
            ->mapWithKeys(fn ($u) => [$u->id => trim("{$u->name} {$u->postnom}")]);

        return view('captures.show', [
            'capture' => $capture,
            'reference' => $reference,
            'autres' => $autres,
            'valeurs' => $this->valeurs($capture),
            'valeursReference' => $reference ? $this->valeurs($reference) : [],
            'caisses' => DB::table('capture_caisses')->where('capture_id', $capture->id)
                ->orderByDesc('nature')->orderBy('nom')->orderBy('devise')->get(),
            'agents' => $agents->map(fn ($lignes) => $lignes->mapWithKeys(fn ($l) => ["{$l->code}|{$l->devise}" => (float) $l->valeur])),
            'noms' => $noms,
            'releves' => $capture->releves()->orderBy('id')->get(),
        ]);
    }

    public function storeReleve(Request $request, Capture $capture)
    {
        $donnees = $request->validate([
            'nature' => ['required', Rule::in(array_keys(CaptureReleve::NATURES))],
            'libelle' => ['required', 'string', 'max:150'],
            'devise' => ['required', Rule::in(CaptureService::DEVISES)],
            'montant' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $capture->releves()->create($donnees + [
            'saisi_par' => $request->user()->id,
            'saisi_par_nom' => $request->user()->name,
            'saisi_a' => now(),
        ]);
        UserLogHelper::log_user_activity('Capture_situation', "Relevé « {$donnees['libelle']} » ajouté à la capture n° {$capture->id}");

        return redirect()->route('captures.show', $capture)->with('success', 'Relevé ajouté.');
    }

    /** Un relevé erroné est barré, jamais effacé. */
    public function cancelReleve(Request $request, Capture $capture, CaptureReleve $releve)
    {
        abort_unless($releve->capture_id === $capture->id, 404);

        if (! $releve->annule_a) {
            $releve->update(['annule_a' => now(), 'annule_par_nom' => $request->user()->name]);
            UserLogHelper::log_user_activity('Capture_situation', "Relevé « {$releve->libelle} » annulé sur la capture n° {$capture->id}");
        }

        return redirect()->route('captures.show', $capture)->with('success', 'Relevé annulé.');
    }

    /** Chiffres de l'institution : ["periode|code|devise" => valeur]. */
    private function valeurs(Capture $capture): array
    {
        return $capture->indicateurs()->whereNull('agent_id')->get()
            ->mapWithKeys(fn ($i) => ["{$i->periode}|{$i->code}|{$i->devise}" => $i->valeur])->all();
    }

    private function annees(): array
    {
        $min = Capture::min('date_situation');

        return $min ? range(Carbon::parse(Capture::max('date_situation'))->year, Carbon::parse($min)->year) : [];
    }
}
