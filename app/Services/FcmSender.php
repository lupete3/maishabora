<?php

namespace App\Services;

use App\Models\MemberNotification;
use App\Models\MobileDevice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Envoi d'une notification à un téléphone par Firebase Cloud Messaging
 * (API HTTP v1). Le fichier de compte de service est désigné par
 * FIREBASE_CREDENTIALS ; il ne doit jamais entrer dans Git.
 */
class FcmSender
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function isConfigured(): bool
    {
        $path = $this->credentialsPath();

        return $path !== null && is_readable($path);
    }

    /**
     * @return bool false si ce téléphone n'existe plus chez Firebase
     *
     * @throws \Throwable si l'envoi a échoué et doit être retenté
     */
    public function send(MobileDevice $device, MemberNotification $notification): bool
    {
        $credentials = $this->credentials();

        // FCM n'accepte que des chaînes dans « data »
        $data = array_map('strval', ($notification->data ?? []) + [
            'notification_id' => $notification->id,
            'type' => $notification->type,
        ]);

        $response = Http::withToken($this->accessToken($credentials))
            ->connectTimeout(5)
            ->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send", [
                'message' => [
                    'token' => $device->fcm_token,
                    'notification' => ['title' => $notification->title, 'body' => $notification->body],
                    'data' => $data,
                    'android' => [
                        'priority' => 'HIGH',
                        'notification' => ['channel_id' => 'operations'],
                    ],
                ],
            ]);

        // Application désinstallée ou adresse remplacée
        if (collect($response->json('error.details'))->contains('errorCode', 'UNREGISTERED')) {
            return false;
        }

        $response->throw();

        return true;
    }

    /**
     * Jeton d'accès Google (valable 1 h), gardé 50 minutes.
     */
    private function accessToken(array $credentials): string
    {
        return Cache::remember('fcm.access_token.' . sha1($credentials['client_email']), now()->addMinutes(50), function () use ($credentials) {
            $now = time();
            $payload = self::base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']))
                . '.' . self::base64Url(json_encode([
                    'iss' => $credentials['client_email'],
                    'scope' => self::SCOPE,
                    'aud' => self::TOKEN_URL,
                    'iat' => $now,
                    'exp' => $now + 3600,
                ]));

            if (! openssl_sign($payload, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Firebase : clé privée illisible.');
            }

            return Http::asForm()->connectTimeout(5)->timeout(10)->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $payload . '.' . self::base64Url($signature),
            ])->throw()->json('access_token');
        });
    }

    private function credentials(): array
    {
        $credentials = json_decode((string) file_get_contents($this->credentialsPath()), true);

        foreach (['project_id', 'client_email', 'private_key'] as $key) {
            if (empty($credentials[$key])) {
                throw new RuntimeException("Firebase : « {$key} » manque dans le fichier de compte de service.");
            }
        }

        return $credentials;
    }

    private function credentialsPath(): ?string
    {
        $path = config('services.firebase.credentials');
        if (! $path) {
            return null;
        }

        // Chemin absolu (Linux ou Windows), sinon relatif au projet
        return preg_match('#^(/|[A-Za-z]:[\\\\/])#', $path) ? $path : base_path($path);
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
