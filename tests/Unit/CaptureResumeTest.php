<?php

namespace Tests\Unit;

use App\Support\CaptureRapport;
use App\Support\CaptureResume;
use PHPUnit\Framework\TestCase;

class CaptureResumeTest extends TestCase
{
    public function test_les_signaux_suivent_les_seuils_et_la_valeur_affichee(): void
    {
        foreach ([[49, 'success'], [49.96, 'warning'], [99, 'warning'], [100, 'danger']] as [$risque, $signal]) {
            $this->assertSame($signal, $this->cartes(['encours' => 1000, 'risque_30' => $risque])[1]['signal'], (string) $risque);
        }
        foreach ([[200, 'success'], [150, 'warning'], [99, 'danger'], [-1, 'danger']] as [$caisse, $signal]) {
            $this->assertSame($signal, $this->cartes(['depots_dus' => 1000, 'caisses_total' => $caisse, 'caisses_negatives' => $caisse < 0 ? 1 : 0])[3]['signal'], (string) $caisse);
        }
    }

    public function test_une_devise_sans_chiffre_n_a_pas_de_resume_et_sans_credit_pas_de_signal(): void
    {
        $this->assertSame([], CaptureResume::pour('USD', ['situation|encours|CDF' => 5]));
        $cartes = $this->cartes(['depots_dus' => 1000, 'caisses_total' => 500]);
        $this->assertSame(['—', 'info'], [$cartes[1]['valeur'], $cartes[1]['signal']]);
    }

    public function test_la_comparaison_donne_le_sens_de_l_evolution(): void
    {
        $avant = ['situation|encours|CDF' => 1000, 'situation|risque_30|CDF' => 60];
        $cartes = CaptureResume::pour('CDF', ['situation|encours|CDF' => 1500, 'situation|risque_30|CDF' => 60], $avant);

        $this->assertSame('En hausse de 500 CDF', $cartes[0]['evolution']);
        $this->assertSame('En baisse, 6,0 % dans la capture comparée', $cartes[1]['evolution']);
    }

    public function test_les_comptes_internes_ne_sont_pas_de_l_argent_en_caisse(): void
    {
        $caisse = fn (string $nature, ?int $user, string $nom, float $solde) => (object) ['nature' => $nature, 'user_id' => $user, 'nom' => $nom, 'devise' => 'CDF', 'solde' => $solde];
        $valeurs = CaptureRapport::completer(['situation|caisse_centrale|CDF' => 100, 'situation|depots_dus|CDF' => 1000], collect([
            $caisse('centrale', null, 'Caisse centrale', 100),
            $caisse('agent', 12, 'CAISSE 01', 50),
            $caisse('agent', 13, 'COMMISSION CARNET', 400),
            $caisse('agent', 14, 'RETENU MISE', 500),
            $caisse('agent', 95, 'Intérêts', 600),
        ]));

        $this->assertEquals([150, 1500], [$valeurs['situation|caisses_total|CDF'], $valeurs['situation|comptes_internes|CDF']]);
        $this->assertSame('warning', CaptureResume::pour('CDF', $valeurs)[3]['signal']);
    }

    private function cartes(array $situation): array
    {
        $valeurs = [];
        foreach ($situation as $code => $valeur) {
            $valeurs["situation|{$code}|CDF"] = $valeur;
        }

        return CaptureResume::pour('CDF', $valeurs);
    }
}
