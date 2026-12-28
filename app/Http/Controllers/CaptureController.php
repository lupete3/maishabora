<?php

namespace App\Http\Controllers;

use App\Helpers\UserLogHelper;
use App\Models\Capture;
use App\Models\CaptureReleve;
use App\Models\CompanyInformation;
use App\Services\CaptureFinDeMoisService;
use App\Services\CaptureService;
use App\Support\CaptureRapport;
use App\Support\CaptureResume;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Captures de la situation. Permissions vérifiées sur les routes :
 * voir-captures (chiffres et PDF), capturer-situation (prendre), saisir-argent-compte (montants constatés).
 */
class CaptureController extends Controller
{
    public function index(Request $request, CaptureFinDeMoisService $finDeMois)
    {
        $annee = $request->integer('annee') ?: null;

        return view('captures.index', [
            'captures' => Capture::when($annee, fn ($q) => $q
                ->where('date_situation', '>=', sprintf('%04d-01-01', $annee))
                ->where('date_situation', '<', sprintf('%04d-01-01', $annee + 1)))
                ->orderByDesc('date_situation')->orderByDesc('id')->paginate(20)->withQueryString(),
            'annee' => $annee,
            'annees' => $this->annees(),
            'manquante' => $finDeMois->manquante(),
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

        return ($request->user()->can('voir-captures') ? redirect()->route('captures.show', $capture) : redirect()->route('captures.index'))
            ->with('success', 'Capture enregistrée.');
    }

    public function show(Request $request, Capture $capture)
    {
        return view('captures.show', $this->rapport($request, $capture) + [
            'autres' => Capture::where('id', '!=', $capture->id)->orderByDesc('date_situation')->orderByDesc('id')
                ->limit(60)->get(['id', 'libelle', 'date_situation']),
        ]);
    }

    /** La capture complète en PDF, avec les mêmes blocs que la page. */
    public function pdf(Request $request, Capture $capture)
    {
        UserLogHelper::log_user_activity('Capture_situation', "Téléchargement PDF de la capture n° {$capture->id}");

        return Pdf::loadView('pdf.capture', $this->rapport($request, $capture) + ['company' => CompanyInformation::first()])
            ->setPaper('A4')
            ->download("capture-{$capture->id}-{$capture->date_situation->format('Y-m-d')}.pdf");
    }

    /** Saisie de l'argent compté, sans aucun chiffre de la capture. */
    public function saisie(Request $request, Capture $capture)
    {
        return view('captures.saisie', [
            'capture' => $capture,
            'releves' => $capture->releves()->where('saisi_par', $request->user()->id)->orderBy('id')->get(),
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

        return $this->retourReleves($request, $capture)->with('success', 'Relevé ajouté.');
    }

    /** Un relevé erroné est barré, jamais effacé. */
    public function cancelReleve(Request $request, Capture $capture, CaptureReleve $releve)
    {
        abort_unless($releve->capture_id === $capture->id, 404);
        // Sans le droit de voir la capture, on n'annule que ses propres saisies
        abort_unless($request->user()->can('voir-captures') || (int) $releve->saisi_par === (int) $request->user()->id, 403);

        if (! $releve->annule_a) {
            $releve->update(['annule_a' => now(), 'annule_par_nom' => $request->user()->name]);
            UserLogHelper::log_user_activity('Capture_situation', "Relevé « {$releve->libelle} » annulé sur la capture n° {$capture->id}");
        }

        return $this->retourReleves($request, $capture)->with('success', 'Relevé annulé.');
    }

    private function retourReleves(Request $request, Capture $capture)
    {
        return redirect()->route($request->user()->can('voir-captures') ? 'captures.show' : 'captures.saisie', $capture);
    }

    /** Tout ce que montrent la page et le PDF. */
    private function rapport(Request $request, Capture $capture): array
    {
        $reference = $request->filled('avec') ? Capture::findOrFail($request->integer('avec')) : null;
        $caisses = $this->caisses($capture);
        $valeurs = CaptureRapport::completer($this->valeurs($capture), $caisses);
        $valeursReference = $reference ? CaptureRapport::completer($this->valeurs($reference), $this->caisses($reference)) : null;

        $agents = DB::table('capture_indicateurs')
            ->where('capture_id', $capture->id)->whereNotNull('agent_id')
            ->whereIn('code', ['encours', 'risque_30', 'depots_dus', 'collecte_totale'])
            ->whereIn('periode', ['situation', 'annee'])
            ->get()->groupBy('agent_id')
            ->map(fn ($lignes) => $lignes->mapWithKeys(fn ($l) => ["{$l->code}|{$l->devise}" => (float) $l->valeur]));
        $noms = DB::table('users')->whereIn('id', $agents->keys())->get(['id', 'name', 'postnom'])
            ->mapWithKeys(fn ($u) => [$u->id => trim("{$u->name} {$u->postnom}")]);
        [$internes, $vraies] = $caisses->partition(fn ($c) => $c->nature === 'agent'
            && CaptureRapport::estCompteInterne($c->user_id === null ? null : (int) $c->user_id, $c->nom));

        return [
            'capture' => $capture,
            'reference' => $reference,
            'resumes' => array_filter(collect(CaptureService::DEVISES)
                ->mapWithKeys(fn ($d) => [$d => CaptureResume::pour($d, $valeurs, $valeursReference ?? [])])->all()),
            'blocs' => CaptureRapport::blocs($capture->date_situation, $valeurs, $valeursReference),
            'groupesCaisses' => ['Vraies caisses' => $vraies, 'Comptes internes' => $internes],
            'agents' => CaptureRapport::agents($agents, $noms, $valeurs),
            'releves' => $capture->releves()->orderBy('id')->get(),
        ];
    }

    private function caisses(Capture $capture): Collection
    {
        return DB::table('capture_caisses')->where('capture_id', $capture->id)
            ->orderByDesc('nature')->orderBy('nom')->orderBy('devise')->get();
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
