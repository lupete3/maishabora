<?php

namespace Tests\Feature;

use App\Http\Controllers\ReceiptController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Reçus de transaction de la page membre : l'original (agence) et le duplicata (client).
 * L'application les imprime en deux envois (?exemplaire=original puis ?exemplaire=duplicata) ;
 * sans paramètre, les deux tickets restent disponibles en un seul envoi.
 * « ?exemplaires=1 » garde l'ancien comportement : un seul ticket, sans mention.
 */
class ReceiptDuplicataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('code')->nullable();
            $t->string('name');
            $t->string('postnom')->nullable();
            $t->string('prenom')->nullable();
            $t->string('telephone')->nullable();
            $t->string('role')->default('membre');
            $t->timestamps();
        });
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('currency');
            $t->decimal('balance', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('type');
            $t->string('currency');
            $t->decimal('amount', 15, 2);
            $t->decimal('balance_after', 15, 2)->default(0);
            $t->text('description')->nullable();
            $t->timestamps();
        });

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Caissier', 'role' => 'caissier', 'code' => null, 'telephone' => null],
            ['id' => 2, 'name' => 'MATABISHI', 'role' => 'membre', 'code' => '3420260000000166', 'telephone' => '+243970000000'],
        ]);
        DB::table('accounts')->insert(['id' => 1, 'user_id' => 2, 'currency' => 'CDF', 'balance' => 50000]);
        DB::table('transactions')->insert([
            'id' => 77, 'account_id' => 1, 'user_id' => 1, 'type' => 'depot', 'currency' => 'CDF', 'amount' => 25000,
            'created_at' => '2026-12-12 10:00:00', 'updated_at' => '2026-12-12 10:00:00',
        ]);

        $this->actingAs(User::find(1));
    }

    public function test_recu_pc_contient_original_puis_duplicata(): void
    {
        $html = app(ReceiptController::class)->generate(77)->render();

        $original = strpos($html, 'ORIGINAL - Exemplaire agence');
        $duplicata = strpos($html, 'DUPLICATA - Exemplaire client');
        $this->assertNotFalse($original);
        $this->assertNotFalse($duplicata);
        $this->assertLessThan($duplicata, $original);                       // l'original d'abord
        $this->assertSame(2, substr_count($html, 'REÇU DE TRANSACTION'));   // deux tickets complets
        $this->assertSame(2, substr_count($html, '<div>#77</div>'));
        $this->assertSame(2, substr_count($html, '25 000,00 CDF'));
        $this->assertSame(1, substr_count($html, 'class="saut"'));          // une seule séparation
    }

    public function test_recu_pos_contient_deux_tickets_le_duplicata_sur_une_nouvelle_page(): void
    {
        $pages = fn (string $pdf) => preg_match_all('#/Type\s*/Page[^s]#', $pdf);

        request()->merge(['exemplaires' => 1]);
        $simple = app(ReceiptController::class)->generatePos(77)->getContent();
        request()->merge(['exemplaires' => null]);
        $double = app(ReceiptController::class)->generatePos(77)->getContent();

        $this->assertStringStartsWith('%PDF', $double);
        // Le duplicata commence sur une nouvelle page : exactement deux fois les pages d'un ticket
        $this->assertSame(2 * $pages($simple), $pages($double));
    }

    public function test_un_seul_exemplaire_sur_demande_comme_avant(): void
    {
        request()->merge(['exemplaires' => 1]);

        $html = app(ReceiptController::class)->generate(77)->render();
        $this->assertSame(1, substr_count($html, 'REÇU DE TRANSACTION'));
        $this->assertStringNotContainsString('ORIGINAL', $html);
        $this->assertStringNotContainsString('DUPLICATA', $html);

        $pdf = app(ReceiptController::class)->generatePos(77)->getContent();
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    public function test_deux_envois_un_exemplaire_par_impression(): void
    {
        request()->merge(['exemplaire' => 'original']);
        $html = app(ReceiptController::class)->generate(77)->render();
        $this->assertSame(1, substr_count($html, 'REÇU DE TRANSACTION'));
        $this->assertStringContainsString('ORIGINAL - Exemplaire agence', $html);
        $this->assertStringNotContainsString('DUPLICATA', $html);
        // Ouverte seule dans un onglet, la page enchaîne sur le duplicata
        $this->assertStringContainsString('exemplaire=duplicata', $html);
        $pdfOriginal = app(ReceiptController::class)->generatePos(77)->getContent();

        request()->merge(['exemplaire' => 'duplicata']);
        $html = app(ReceiptController::class)->generate(77)->render();
        $this->assertSame(1, substr_count($html, 'REÇU DE TRANSACTION'));
        $this->assertStringContainsString('DUPLICATA - Exemplaire client', $html);
        $this->assertStringNotContainsString('ORIGINAL', $html);
        $this->assertStringNotContainsString('exemplaire=duplicata', $html); // dernière impression

        // POS : chaque envoi est un PDF d'un seul ticket
        request()->merge(['exemplaire' => null, 'exemplaires' => 1]);
        $simple = app(ReceiptController::class)->generatePos(77)->getContent();
        $pages = fn (string $pdf) => preg_match_all('#/Type\s*/Page[^s]#', $pdf);
        $this->assertSame($pages($simple), $pages($pdfOriginal));
    }
}
