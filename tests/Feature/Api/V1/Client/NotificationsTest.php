<?php

namespace Tests\Feature\Api\V1\Client;

use App\Models\MemberNotification;
use App\Models\MobileDevice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsClientApiSchema;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use BuildsClientApiSchema;

    private const URL = '/api/v1/client';

    private ?string $credentialsFile = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClientApiSchema();
        // La vraie migration est exécutée : elle est donc testée aussi
        (require database_path('migrations/2026_12_24_110000_create_member_notifications_tables.php'))->up();
        config(['services.firebase.credentials' => null]);
        $this->travelTo('2026-12-24 10:00:00');
    }

    protected function tearDown(): void
    {
        if ($this->credentialsFile) {
            @unlink($this->credentialsFile);
        }
        parent::tearDown();
    }

    // --- Création automatique ---

    public function test_un_depot_notifie_le_membre_sans_donner_le_solde(): void
    {
        $member = $this->member();
        $this->transaction($this->account($member), 'dépôt', 5000, 987654);

        $n = MemberNotification::sole();
        $this->assertSame($member->id, $n->user_id);
        $this->assertSame('deposit', $n->type);
        $this->assertSame('Un dépôt de 5 000,00 FC a été enregistré sur votre compte le 24/12/2026 à 10:00.', $n->body);
        $this->assertStringNotContainsString('987', $n->body);
    }

    public function test_mise_et_retraits_notifient_aussi(): void
    {
        $account = $this->account($this->member(), 'USD');
        $this->transaction($account, 'mise_quotidienne', 2, 10);
        $this->transaction($account, 'retrait', 3, 7);
        $this->transaction($account, 'retrait_carte_adhesion', 4, 3);

        $this->assertSame(['deposit', 'withdrawal', 'withdrawal'], MemberNotification::orderBy('id')->pluck('type')->all());
        $this->assertStringContainsString('Une mise de 2,00 $ a été enregistrée', MemberNotification::first()->body);
    }

    public function test_la_paie_notifie_le_membre_paye_une_seule_fois(): void
    {
        $member = $this->member();
        $account = $this->account($member, 'USD');

        // Mêmes écritures que PayrollComponent : transactions imbriquées,
        // salaire net sur le compte, puis lignes internes sans account_id
        DB::beginTransaction();
        DB::transaction(function () use ($account) {
            $this->transaction($account, 'paie_sortant', 200, 9000, ['account_id' => null]);
            $this->transaction($account, 'paie_entrant', 180, 987654);
            $this->transaction($account, 'paie_entrant', 20, 500, ['account_id' => null]);
            $this->transaction($account, 'salaire_pour_retrait', 180, 700, ['account_id' => null]);
            $this->transaction($account, 'charge_salaire', 180, 800, ['account_id' => null]);
        });
        $this->assertSame(0, MemberNotification::count());
        DB::commit();

        $n = MemberNotification::sole();
        $this->assertSame($member->id, $n->user_id);
        $this->assertSame('deposit', $n->type);
        $this->assertSame('Salaire reçu', $n->title);
        $this->assertSame('Votre salaire net de 180,00 $ a été versé sur votre compte le 24/12/2026 à 10:00.', $n->body);
    }

    public function test_pas_de_notification_pour_les_ecritures_de_caisse_ou_sans_acces_mobile(): void
    {
        $account = $this->account($this->member());
        $this->transaction($account, 'dépôt', 5000, 5000, ['account_id' => null]);
        $this->transaction($account, 'Entrée de fonds', 5000, 5000);
        $this->transaction($this->account($this->member(['mobile_activated_at' => null])), 'dépôt', 5000, 5000);
        $this->transaction($this->account($this->member(['is_suspended' => true])), 'dépôt', 5000, 5000);

        $this->assertSame(0, MemberNotification::count());
    }

    public function test_une_operation_annulee_ne_notifie_personne(): void
    {
        $account = $this->account($this->member());

        DB::beginTransaction();
        $this->transaction($account, 'dépôt', 5000, 5000);
        DB::rollBack();
        $this->assertSame(0, MemberNotification::count());

        DB::transaction(fn () => $this->transaction($account, 'dépôt', 5000, 5000));
        $this->assertSame(1, MemberNotification::count());
    }

    public function test_une_panne_des_notifications_ne_bloque_pas_le_depot(): void
    {
        $account = $this->account($this->member());
        \Illuminate\Support\Facades\Schema::drop('member_notifications');

        $this->assertTrue($this->transaction($account, 'dépôt', 5000, 5000)->exists);
    }

    // --- Rappels d'échéance ---

    public function test_rappel_trois_jours_avant_puis_la_veille_sans_doublon(): void
    {
        $member = $this->member();
        $this->repayment($member, '2026-12-27', ['paid_amount' => 40]);

        $this->artisan('mobile:remind-repayments')->assertSuccessful();
        $this->artisan('mobile:remind-repayments')->assertSuccessful();
        $n = MemberNotification::sole();
        $this->assertSame('Échéance de crédit dans 3 jours', $n->title);
        $this->assertSame('Votre échéance de 60,00 $ est prévue le 27/12/2026.', $n->body);

        $this->travelTo('2026-12-25 08:00:00'); // J-2 : déjà prévenu
        $this->artisan('mobile:remind-repayments');
        $this->assertSame(1, MemberNotification::count());

        $this->travelTo('2026-12-26 08:00:00');
        $this->artisan('mobile:remind-repayments');
        $this->assertSame('Échéance de crédit demain', MemberNotification::latest('id')->first()->title);
        $this->assertSame(2, MemberNotification::count());
    }

    public function test_pas_de_rappel_pour_une_echeance_payee_lointaine_ou_passee(): void
    {
        $member = $this->member();
        $this->repayment($member, '2026-12-26', ['is_paid' => true]);
        $this->repayment($member, '2026-12-28');
        $this->repayment($member, '2026-12-24');
        $this->repayment($member, '2026-12-20');

        $this->artisan('mobile:remind-repayments')->assertSuccessful();
        $this->assertSame(0, MemberNotification::count());
    }

    // --- API ---

    public function test_liste_et_lecture_limitees_au_membre_connecte(): void
    {
        $member = $this->member();
        $other = $this->member();
        $mine = $this->account($member);
        $this->transaction($mine, 'dépôt', 1000, 1000);
        $this->transaction($mine, 'retrait', 500, 500);
        $this->transaction($this->account($other), 'dépôt', 700, 700);
        $foreign = MemberNotification::where('user_id', $other->id)->value('id');

        $this->withToken($this->tokenFor($member));
        $list = $this->getJson(self::URL . '/notifications')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('unread_count', 2)
            ->assertJsonPath('data.0.type', 'withdrawal')
            ->assertJsonPath('data.0.read', false);

        $this->postJson(self::URL . "/notifications/{$foreign}/read")->assertNotFound()
            ->assertJsonPath('code', 'notification_not_found');
        $this->postJson(self::URL . "/notifications/{$list->json('data.0.id')}/read")->assertOk()
            ->assertJsonPath('unread_count', 1);
        $this->postJson(self::URL . '/notifications/read-all')->assertOk()->assertJsonPath('unread_count', 0);

        $this->assertNull(MemberNotification::find($foreign)->read_at);
    }

    public function test_les_routes_exigent_un_jeton_complet(): void
    {
        $this->getJson(self::URL . '/notifications')->assertUnauthorized();

        $member = $this->member(['must_change_password' => true]);
        $this->withToken($member->createToken('Tecno', ['password:change'])->plainTextToken);
        $this->getJson(self::URL . '/notifications')->assertForbidden();
        $this->putJson(self::URL . '/device', ['fid' => 'abc', 'platform' => 'android'])->assertForbidden();
    }

    public function test_un_telephone_change_de_membre(): void
    {
        [$first, $second] = [$this->member(), $this->member()];
        $this->registerDevice($first, 'tel-1');
        $this->registerDevice($second, 'tel-1');

        $this->assertSame($second->id, MobileDevice::sole()->user_id);
    }

    // --- Envoi au téléphone ---

    public function test_envoi_une_seule_fois_au_telephone_connecte(): void
    {
        $this->configureFirebase();
        $member = $this->member();
        $this->registerDevice($member, 'tel-1');
        $this->transaction($this->account($member), 'dépôt', 1000, 1000);
        $this->fakeFcm(Http::response(['name' => 'ok']));

        $this->artisan('mobile:send-push')->assertSuccessful();
        $this->artisan('mobile:send-push')->assertSuccessful();

        $sent = $this->fcmRequests();
        $this->assertCount(1, $sent);
        $message = $sent[0][0]['message'];
        $this->assertSame('tel-1', $message['fid']);
        $this->assertSame('Dépôt reçu', $message['notification']['title']);
        $this->assertIsString($message['data']['notification_id']);
        $this->assertNotNull(MemberNotification::sole()->pushed_at);
    }

    public function test_rien_n_est_envoye_apres_la_deconnexion(): void
    {
        $this->configureFirebase();
        $member = $this->member();
        $this->registerDevice($member, 'tel-1');
        $member->tokens()->delete();
        $this->transaction($this->account($member), 'dépôt', 1000, 1000);
        $this->fakeFcm(Http::response(['name' => 'ok']));

        $this->artisan('mobile:send-push')->assertSuccessful();
        $this->assertCount(0, $this->fcmRequests());
    }

    public function test_application_desinstallee_le_telephone_est_oublie(): void
    {
        $this->configureFirebase();
        $member = $this->member();
        $this->registerDevice($member, 'tel-1');
        $this->transaction($this->account($member), 'dépôt', 1000, 1000);
        $this->fakeFcm(Http::response(['error' => ['details' => [['errorCode' => 'UNREGISTERED']]]], 404));

        $this->artisan('mobile:send-push')->assertSuccessful();
        $this->assertSame(0, MobileDevice::count());
    }

    public function test_panne_de_firebase_trois_essais_au_plus(): void
    {
        $this->configureFirebase();
        $member = $this->member();
        $this->registerDevice($member, 'tel-1');
        $this->transaction($this->account($member), 'dépôt', 1000, 1000);
        $this->fakeFcm(Http::response([], 503));

        foreach (range(1, 5) as $ignored) {
            $this->artisan('mobile:send-push')->assertSuccessful();
        }

        $this->assertCount(3, $this->fcmRequests());
        $this->assertNull(MemberNotification::sole()->pushed_at);
    }

    public function test_sans_firebase_ou_trop_ancienne_aucun_envoi(): void
    {
        Http::fake();
        $member = $this->member();
        $this->registerDevice($member, 'tel-1');
        $this->transaction($this->account($member), 'dépôt', 1000, 1000);
        $this->artisan('mobile:send-push')->assertSuccessful();

        $this->configureFirebase();
        $this->travel(3)->hours();
        $this->artisan('mobile:send-push')->assertSuccessful();

        Http::assertNothingSent();
    }

    // --- Aides ---

    private function repayment(User $member, string $dueDate, array $overrides = []): void
    {
        $creditId = DB::table('credits')->insertGetId([
            'user_id' => $member->id, 'currency' => 'USD', 'amount' => 100, 'interest_rate' => 0,
            'installments' => 1, 'start_date' => '2026-11-01', 'due_date' => $dueDate,
            'credit_type' => 'constant', 'repayment_type' => 'monthly',
        ]);
        DB::table('repayments')->insert(array_merge([
            'credit_id' => $creditId, 'due_date' => $dueDate, 'expected_amount' => 100, 'total_due' => 100,
        ], $overrides));
    }

    private function registerDevice(User $member, string $fid): void
    {
        $this->freshRequest()->withToken($this->tokenFor($member))
            ->putJson(self::URL . '/device', ['fid' => $fid, 'platform' => 'android'])
            ->assertNoContent();
    }

    private function configureFirebase(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $this->credentialsFile = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($this->credentialsFile, json_encode([
            'project_id' => 'maisha-test', 'client_email' => 'test@maisha-test.iam', 'private_key' => $pem,
        ]));
        config(['services.firebase.credentials' => $this->credentialsFile]);
    }

    private function fakeFcm($response): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'jeton-google']),
            'fcm.googleapis.com/*' => $response,
        ]);
    }

    private function fcmRequests(): array
    {
        return Http::recorded(fn ($request) => str_contains($request->url(), 'fcm.googleapis.com'))->values()->all();
    }
}
