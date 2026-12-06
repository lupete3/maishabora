<?php

namespace Tests\Feature\Api\V1\Client;

use Tests\Concerns\BuildsClientApiSchema;
use Tests\TestCase;

/**
 * Confirmation du mot de passe avant l'affichage des soldes dans l'application.
 */
class PasswordConfirmTest extends TestCase
{
    use BuildsClientApiSchema;

    private const CONFIRM = '/api/v1/client/password/confirm';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClientApiSchema();
    }

    public function test_bon_mot_de_passe_confirme(): void
    {
        $member = $this->member();

        $this->withToken($this->tokenFor($member))
            ->postJson(self::CONFIRM, ['password' => $this->memberPassword])
            ->assertOk()
            ->assertExactJson(['confirmed' => true]);
    }

    public function test_mauvais_mot_de_passe_refuse_sans_deconnecter(): void
    {
        $member = $this->member();
        $token = $this->tokenFor($member);

        $this->withToken($token)
            ->postJson(self::CONFIRM, ['password' => 'mauvais'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_password')
            ->assertJsonPath('errors.password.0', 'Mot de passe incorrect.');

        // Le jeton reste valable : seule la confirmation a échoué
        $this->freshRequest()->withToken($token)->getJson('/api/v1/client/me')->assertOk();
    }

    public function test_mot_de_passe_obligatoire(): void
    {
        $member = $this->member();

        $this->withToken($this->tokenFor($member))
            ->postJson(self::CONFIRM, [])
            ->assertStatus(422)
            ->assertJsonPath('errors.password.0', 'Saisissez votre mot de passe.');
    }

    public function test_sans_jeton_refuse(): void
    {
        $this->postJson(self::CONFIRM, ['password' => $this->memberPassword])->assertStatus(401);
    }

    public function test_jeton_limite_refuse(): void
    {
        // Membre qui doit encore changer son code provisoire
        $member = $this->member(['must_change_password' => true]);
        $token = $member->createToken('Tecno', ['password:change'])->plainTextToken;

        $this->withToken($token)
            ->postJson(self::CONFIRM, ['password' => $this->memberPassword])
            ->assertStatus(403)
            ->assertJsonPath('code', 'password_change_required');
    }

    public function test_essais_en_serie_bloques(): void
    {
        $member = $this->member();
        $token = $this->tokenFor($member);

        for ($i = 0; $i < 5; $i++) {
            $this->freshRequest()->withToken($token)
                ->postJson(self::CONFIRM, ['password' => 'mauvais' . $i])
                ->assertStatus(422);
        }

        $this->freshRequest()->withToken($token)
            ->postJson(self::CONFIRM, ['password' => $this->memberPassword])
            ->assertStatus(429);
    }
}
