<?php

namespace Tests\Feature;

use App\Http\Controllers\MemberTransactionReportController;
use App\Models\User;
use App\Services\FicheClientService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Fiche client imprimable (format du formulaire papier) : fiche remplie, fiche vierge,
 * cases cochées d'après le texte saisi, héritier = personne de référence, souscriptions par devise.
 */
class FicheClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            foreach (['code', 'name', 'postnom', 'prenom', 'telephone', 'sexe', 'email', 'role', 'lieu_naissance',
                'type_piece', 'numero_piece', 'etat_civil', 'profession', 'source_revenu', 'nom_employeur', 'nom_conjoint',
                'telephone_conjoint', 'nom_reference', 'telephone_reference', 'lien_reference', 'adresse_physique',
                'province', 'ville', 'commune', 'quartier', 'nationalite', 'niveau_etude', 'photo_profil'] as $col) {
                $t->string($col)->nullable();
            }
            $t->date('date_naissance')->nullable();
            $t->date('date_adhesion')->nullable();
            $t->integer('nombre_dependants')->nullable();
            $t->decimal('revenu_mensuel', 15, 2)->nullable();
            $t->unsignedBigInteger('agent_id')->nullable();
            $t->timestamps();
        });
        Schema::create('membership_cards', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('member_id');
            $t->string('currency');
            $t->string('card_type');
            $t->boolean('is_active')->default(true);
            $t->timestamp('cancelled_at')->nullable();
        });
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('currency');
            $t->decimal('balance', 15, 2)->default(0);
        });
        Schema::create('term_deposits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('currency', 3);
            $t->string('status');
        });

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'KAHINDO', 'postnom' => 'Agent', 'prenom' => null, 'role' => 'recouvreur'],
        ]);
        DB::table('users')->insert([
            'id' => 2, 'code' => '3420260000000304', 'name' => 'MATABISHI', 'postnom' => 'Moïse', 'prenom' => 'Patrice',
            'sexe' => 'masculin', 'telephone' => '+243979855954', 'email' => 'moise@example.org', 'role' => 'membre',
            'date_naissance' => '1981-08-23', 'lieu_naissance' => 'Bukavu', 'type_piece' => "Carte d'électeur",
            'numero_piece' => 'CE-123', 'etat_civil' => 'marié', 'nombre_dependants' => 4, 'profession' => 'Menuisier',
            'nom_conjoint' => 'BORA UZIMA', 'nom_reference' => 'BORA UZIMA BASHOMBE', 'telephone_reference' => '+243990000001',
            'lien_reference' => 'Épouse', 'adresse_physique' => 'Av. Plage 12', 'province' => 'Sud-Kivu', 'ville' => 'Bukavu',
            'commune' => 'Ibanda', 'quartier' => 'Nyalukemba', 'date_adhesion' => '2026-12-07', 'nationalite' => 'Congolaise',
            'niveau_etude' => 'Secondaire', 'agent_id' => 1,
        ]);
        DB::table('membership_cards')->insert([
            ['member_id' => 2, 'currency' => 'CDF', 'card_type' => 'epargne', 'is_active' => true, 'cancelled_at' => null],
            ['member_id' => 2, 'currency' => 'USD', 'card_type' => 'epargne', 'is_active' => false, 'cancelled_at' => null], // retiré
        ]);
        DB::table('accounts')->insert([
            ['user_id' => 2, 'currency' => 'USD', 'balance' => 15],
            ['user_id' => 2, 'currency' => 'CDF', 'balance' => 0],
        ]);
        DB::table('term_deposits')->insert(['user_id' => 2, 'currency' => 'USD', 'status' => 'active']);
    }

    public function test_les_cases_sont_cochees_d_apres_les_donnees_du_client(): void
    {
        $fiche = app(FicheClientService::class)->donnees(User::find(2));

        $this->assertFalse($fiche['vierge']);
        $this->assertSame('masculin', $fiche['cases']['sexe']);
        $this->assertSame('electeur', $fiche['cases']['piece']);
        $this->assertSame('marie', $fiche['cases']['etat_civil']);
        $this->assertSame('autre', $fiche['cases']['profession']);
        $this->assertSame('Menuisier', $fiche['autres']['profession']);
        $this->assertSame('congolaise', $fiche['cases']['nationalite']);
        $this->assertSame('secondaire', $fiche['cases']['etude']);
        $this->assertEqualsCanonicalizing(['epargne_CDF', 'courant_USD', 'bloque_USD'], $fiche['cases']['souscription']);

        // Héritier = personne de référence (décision de la gérance)
        $this->assertSame('BORA UZIMA BASHOMBE', $fiche['valeurs']['heritier']);
        $this->assertSame('+243990000001', $fiche['valeurs']['telephone_heritier']);
        $this->assertSame('MATABISHI Moïse Patrice', $fiche['valeurs']['nom']);
        $this->assertSame('23/08/1981', $fiche['valeurs']['naissance']);
        $this->assertSame('KAHINDO Agent', $fiche['valeurs']['agent']);
    }

    public function test_la_fiche_remplie_s_affiche_avec_les_donnees(): void
    {
        $html = app(MemberTransactionReportController::class)->print(2, app(FicheClientService::class))->render();

        $this->assertStringContainsString('FICHE CLIENT', $html);
        $this->assertStringContainsString('MATABISHI Moïse Patrice', $html);
        $this->assertStringContainsString('Nyalukemba', $html);
        $this->assertStringContainsString('EN CAS DE DÉCÈS', $html);
        $this->assertStringContainsString('&#10003;', $html);
    }

    public function test_la_fiche_vierge_n_a_aucune_donnee_ni_case_cochee(): void
    {
        $html = app(MemberTransactionReportController::class)->blank(app(FicheClientService::class))->render();

        $this->assertStringContainsString('Fiche client vierge', $html);
        $this->assertStringContainsString('Noms Complet', $html);
        $this->assertStringNotContainsString('&#10003;', $html);
        $this->assertStringNotContainsString('MATABISHI', $html);
        $this->assertStringNotContainsString('Retour au membre', $html);
    }

    public function test_un_texte_inconnu_va_dans_autre_et_un_champ_vide_ne_coche_rien(): void
    {
        DB::table('users')->where('id', 2)->update(['type_piece' => 'Carte de réfugié', 'etat_civil' => null, 'nationalite' => 'Rwandaise']);

        $fiche = app(FicheClientService::class)->donnees(User::find(2));

        $this->assertSame('autre', $fiche['cases']['piece']);
        $this->assertSame('Carte de réfugié', $fiche['autres']['piece']);
        $this->assertNull($fiche['cases']['etat_civil']);
        $this->assertSame('Rwandaise', $fiche['autres']['nationalite']);
    }

    public function test_photo_du_membre_ou_cadre_vide_sur_la_fiche_remplie(): void
    {
        Storage::fake('public');
        $controller = app(MemberTransactionReportController::class);

        // Sans photo : cadre vide marqué « Photo »
        $html = $controller->print(2, app(FicheClientService::class))->render();
        $this->assertStringContainsString('<div class="photo">', $html);
        $this->assertStringNotContainsString('alt="Photo du membre"', $html);

        // Photo enregistrée mais fichier disparu : cadre vide aussi
        DB::table('users')->where('id', 2)->update(['photo_profil' => 'photos_profil/absente.jpg']);
        $this->assertNull(app(FicheClientService::class)->donnees(User::find(2))['valeurs']['photo']);

        // Photo présente : affichée
        Storage::disk('public')->put('photos_profil/moise.jpg', 'image');
        DB::table('users')->where('id', 2)->update(['photo_profil' => 'photos_profil/moise.jpg']);
        $html = $controller->print(2, app(FicheClientService::class))->render();
        $this->assertStringContainsString('alt="Photo du membre"', $html);
        $this->assertStringContainsString('photos_profil/moise.jpg', $html);

        // Fiche vierge : pas de cadre photo
        $this->assertStringNotContainsString('<div class="photo">', $controller->blank(app(FicheClientService::class))->render());
    }
}
