<?php

namespace Tests\Feature\Api\V1\Client;

use App\Models\Credit;
use App\Models\Repayment;
use App\Models\User;
use Tests\Concerns\BuildsClientApiSchema;
use Tests\TestCase;

/**
 * Tests des crédits et de l'échéancier vus par le client.
 *
 * Scénario chiffré (date du jour figée au 06/12/2026) :
 * crédit de 300 USD, 10 % constant, 3 échéances de 130 (100 capital + 30 intérêt).
 *   n°1 : 06/11, payée à temps                              → payée
 *   n°2 : 26/11, impayée, pénalité de 5                     → en retard, reste 135
 *   n°3 : 26/12, intérêt de 30 déjà versé                   → partielle, reste 100
 */
class CreditsTest extends TestCase
{
    use BuildsClientApiSchema;

    private const CREDITS = '/api/v1/client/credits';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClientApiSchema();
        $this->travelTo('2026-12-06 10:00:00');
    }

    private function credit(User $member, array $overrides = []): Credit
    {
        return Credit::forceCreate(array_merge([
            'user_id' => $member->id,
            'agent_id' => null,
            'currency' => 'USD',
            'amount' => 300,
            'interest_rate' => 10,
            'installments' => 3,
            'start_date' => '2026-10-06',
            'due_date' => '2026-12-26',
            'frais_credit' => 6,
            'mutuelle' => 3,
            'credit_type' => 'constant',
            'repayment_type' => 'monthly',
            'is_paid' => false,
        ], $overrides));
    }

    private function repayment(Credit $credit, array $overrides): Repayment
    {
        return Repayment::forceCreate(array_merge([
            'credit_id' => $credit->id,
            'expected_amount' => 130,
            'principal_amount' => 100,
            'interest_amount' => 30,
            'penalty' => 0,
            'total_due' => 130,
            'paid_amount' => 0,
            'is_paid' => false,
        ], $overrides));
    }

    /**
     * Crée le crédit du scénario décrit en tête de fichier.
     */
    private function scenario(User $member, array $creditOverrides = []): Credit
    {
        $credit = $this->credit($member, $creditOverrides);

        $this->repayment($credit, [
            'due_date' => '2026-11-06', 'paid_date' => '2026-11-06', 'is_paid' => true,
            'paid_amount' => 130, 'paid_principal' => 100, 'paid_interest' => 30,
        ]);
        $this->repayment($credit, [
            'due_date' => '2026-11-26', 'penalty' => 5, 'total_due' => 135,
        ]);
        $this->repayment($credit, [
            'due_date' => '2026-12-26', 'paid_amount' => 30, 'paid_interest' => 30,
        ]);

        return $credit;
    }

    public function test_la_liste_donne_les_chiffres_cles_de_chaque_credit(): void
    {
        $agent = $this->member(['role' => 'recouvreur', 'name' => 'Agent', 'postnom' => 'Ilunga', 'telephone' => '+243990000001']);
        $member = $this->member();
        $credit = $this->scenario($member, ['agent_id' => $agent->id]);

        $this->withToken($this->tokenFor($member))
            ->getJson(self::CREDITS)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $credit->id)
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.amount', '300.00')
            ->assertJsonPath('data.0.interest_rate', '10.00')
            ->assertJsonPath('data.0.method_label', 'Constant')
            ->assertJsonPath('data.0.frequency_label', 'Mensuel')
            ->assertJsonPath('data.0.fees.credit_fee', '6.00')
            ->assertJsonPath('data.0.agent.full_name', 'Agent Ilunga')
            ->assertJsonPath('data.0.agent.telephone', '+243990000001')
            ->assertJsonPath('data.0.summary.total_paid', '160.00')    // 130 + 30
            ->assertJsonPath('data.0.summary.remaining', '235.00')     // 135 + 100
            ->assertJsonPath('data.0.summary.penalties_due', '5.00')
            ->assertJsonPath('data.0.summary.installments_paid', 1)
            ->assertJsonPath('data.0.summary.installments_total', 3)
            ->assertJsonPath('data.0.summary.overdue_count', 1)
            ->assertJsonPath('data.0.summary.overdue_amount', '135.00')
            ->assertJsonPath('data.0.summary.next_due.date', '2026-11-26')
            ->assertJsonPath('data.0.summary.next_due.amount', '135.00')
            ->assertJsonPath('data.0.summary.next_due.status', 'overdue')
            ->assertJsonMissingPath('data.0.schedule'); // pas d'échéancier dans la liste
    }

    public function test_le_detail_donne_l_echeancier_complet(): void
    {
        $member = $this->member();
        $credit = $this->scenario($member);

        $this->withToken($this->tokenFor($member))
            ->getJson(self::CREDITS . '/' . $credit->id)
            ->assertOk()
            ->assertJsonCount(3, 'data.schedule')
            // n°1 payée à temps
            ->assertJsonPath('data.schedule.0.number', 1)
            ->assertJsonPath('data.schedule.0.status', 'paid')
            ->assertJsonPath('data.schedule.0.status_label', 'Payée')
            ->assertJsonPath('data.schedule.0.days_late', 0)
            ->assertJsonPath('data.schedule.0.remaining.total', '0.00')
            // n°2 en retard de 10 jours, avec pénalité
            ->assertJsonPath('data.schedule.1.status', 'overdue')
            ->assertJsonPath('data.schedule.1.days_late', 10)
            ->assertJsonPath('data.schedule.1.total_due', '135.00')
            ->assertJsonPath('data.schedule.1.remaining.total', '135.00')
            ->assertJsonPath('data.schedule.1.remaining.principal', '100.00')
            ->assertJsonPath('data.schedule.1.remaining.interest', '30.00')
            ->assertJsonPath('data.schedule.1.remaining.penalty', '5.00')
            // n°3 à venir, intérêt déjà versé
            ->assertJsonPath('data.schedule.2.status', 'partial')
            ->assertJsonPath('data.schedule.2.paid.interest', '30.00')
            ->assertJsonPath('data.schedule.2.remaining.total', '100.00')
            ->assertJsonPath('data.schedule.2.remaining.interest', '0.00');
    }

    public function test_le_credit_d_un_autre_membre_repond_404(): void
    {
        $member = $this->member();
        $other = $this->scenario($this->member());

        $token = $this->tokenFor($member);

        foreach ([$other->id, 999999] as $id) {
            $this->freshRequest()->withToken($token)
                ->getJson(self::CREDITS . '/' . $id)
                ->assertStatus(404)
                ->assertJsonPath('code', 'credit_not_found')
                ->assertJsonMissingPath('data');
        }

        $this->freshRequest()->withToken($token)
            ->getJson(self::CREDITS)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_les_credits_en_cours_passent_avant_les_rembourses(): void
    {
        $member = $this->member();
        $old = $this->credit($member, ['is_paid' => true, 'start_date' => '2026-01-10']);
        $recentPaid = $this->credit($member, ['is_paid' => true, 'start_date' => '2026-06-10']);
        $active = $this->credit($member, ['start_date' => '2026-03-10']);

        $token = $this->tokenFor($member);

        $ids = array_column($this->withToken($token)->getJson(self::CREDITS)->assertOk()->json('data'), 'id');
        $this->assertSame([$active->id, $recentPaid->id, $old->id], $ids);

        $paid = $this->freshRequest()->withToken($token)->getJson(self::CREDITS . '?status=paid')->assertOk()->json('data');
        $this->assertSame([$recentPaid->id, $old->id], array_column($paid, 'id'));
        $this->assertSame('Remboursé', $paid[0]['status_label']);

        $this->freshRequest()->withToken($token)
            ->getJson(self::CREDITS . '?status=tout')
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_une_echeance_payee_ne_doit_plus_rien_meme_si_l_imf_a_renonce_au_reste(): void
    {
        // Crédit soldé « sans intérêt » : capital payé, intérêt abandonné par l'IMF.
        // total_due (130) > paid_amount (100), mais l'échéance est payée.
        $member = $this->member();
        $credit = $this->credit($member, ['is_paid' => true, 'installments' => 1]);
        $this->repayment($credit, [
            'due_date' => '2026-11-06', 'paid_date' => '2026-11-10', 'is_paid' => true,
            'paid_amount' => 100, 'paid_principal' => 100,
        ]);

        $this->withToken($this->tokenFor($member))
            ->getJson(self::CREDITS . '/' . $credit->id)
            ->assertOk()
            ->assertJsonPath('data.summary.remaining', '0.00')
            ->assertJsonPath('data.summary.next_due', null)
            ->assertJsonPath('data.schedule.0.status', 'paid')
            ->assertJsonPath('data.schedule.0.days_late', 4) // payée 4 jours après l'échéance
            ->assertJsonPath('data.schedule.0.remaining.total', '0.00');
    }

    public function test_une_cloture_par_la_gerance_est_signalee_sans_son_motif(): void
    {
        $member = $this->member();
        $credit = $this->credit($member, ['installments' => 1]);
        $this->repayment($credit, [
            'due_date' => '2026-11-28', 'paid_date' => '2026-11-28', 'is_paid' => true,
            'paid_amount' => 130, 'paid_principal' => 100, 'paid_interest' => 30,
            'closed_at' => '2026-11-30 09:00:00', 'closure_reason' => 'Note interne de la gérance',
        ]);

        $response = $this->withToken($this->tokenFor($member))
            ->getJson(self::CREDITS . '/' . $credit->id)
            ->assertOk()
            ->assertJsonPath('data.schedule.0.status', 'paid')
            ->assertJsonPath('data.schedule.0.closed_by_management', true);

        $this->assertStringNotContainsString('Note interne', $response->getContent());
    }

    public function test_une_ancienne_echeance_sans_detail_capital_interet(): void
    {
        $member = $this->member();
        $credit = $this->credit($member, ['installments' => 1]);
        $this->repayment($credit, [
            'due_date' => '2026-12-20', 'principal_amount' => null, 'interest_amount' => null,
        ]);

        $this->withToken($this->tokenFor($member))
            ->getJson(self::CREDITS . '/' . $credit->id)
            ->assertOk()
            ->assertJsonPath('data.schedule.0.status', 'upcoming')
            ->assertJsonPath('data.schedule.0.principal', null)
            ->assertJsonPath('data.schedule.0.remaining.principal', null)
            ->assertJsonPath('data.schedule.0.remaining.total', '130.00');
    }

    public function test_un_jeton_limite_ne_donne_pas_acces_aux_credits(): void
    {
        $member = $this->member(['must_change_password' => true]);
        $credit = $this->scenario($member);
        $token = $member->createToken('Tecno', ['password:change'])->plainTextToken;

        $this->withToken($token)->getJson(self::CREDITS)->assertStatus(403);
        $this->freshRequest()->withToken($token)->getJson(self::CREDITS . '/' . $credit->id)->assertStatus(403);
    }
}
