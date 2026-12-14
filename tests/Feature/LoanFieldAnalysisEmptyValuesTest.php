<?php

namespace Tests\Feature;

use App\Livewire\Credit\LoanFieldAnalysisForm;
use Tests\TestCase;

/**
 * Fiche d'analyse terrain : un champ nombre laissé vide arrive en chaîne vide ''.
 * En production (MySQL strict), '' dans une colonne décimale provoquait
 * « Incorrect decimal value: '' for column loan_field_visits.housing_value ».
 */
class LoanFieldAnalysisEmptyValuesTest extends TestCase
{
    private function preparer(array $data, bool $videEnZero = false): array
    {
        $form = new LoanFieldAnalysisForm();
        $methode = new \ReflectionMethod($form, 'moneyData');
        $methode->setAccessible(true);

        return $methode->invoke($form, $data, $videEnZero);
    }

    public function test_champ_vide_devient_null(): void
    {
        $donnees = $this->preparer([
            'housing_value' => '',
            'monthly_rent' => '50',
            'rent_paid_in_advance' => '  ',
            'housing_type' => 'location',
            'origin_province' => 'Sud kivu',
            'residence_duration' => '2',
        ]);

        $this->assertNull($donnees['housing_value']);
        $this->assertNull($donnees['rent_paid_in_advance']);
        $this->assertSame(50.0, $donnees['monthly_rent']);
        $this->assertSame('location', $donnees['housing_type']);
        $this->assertSame('Sud kivu', $donnees['origin_province']);
    }

    public function test_bilan_et_tresorerie_vides_deviennent_zero_sauf_commentaires(): void
    {
        $donnees = $this->preparer(['bank' => '', 'stock' => '1200,5', 'comments' => ''], true);

        $this->assertSame(0, $donnees['bank']);
        $this->assertSame(1200.5, $donnees['stock']);
        $this->assertNull($donnees['comments']);
    }
}
