<?php

namespace App\Console\Commands;

use App\Models\MemberNotification;
use App\Models\MobileDevice;
use App\Services\FcmSender;
use Illuminate\Console\Command;
use Throwable;

/**
 * Envoie aux téléphones les notifications en attente (chaque minute).
 */
class SendMobilePush extends Command
{
    protected $signature = 'mobile:send-push';

    protected $description = 'Envoie aux téléphones des membres les notifications en attente';

    /** Au-delà, l'information n'est plus fraîche : elle reste lisible dans l'application. */
    private const MAX_AGE_HOURS = 2;

    private const MAX_ATTEMPTS = 3;

    public function handle(FcmSender $fcm): int
    {
        if (! $fcm->isConfigured()) {
            $this->info('Firebase non configuré : aucun envoi.');

            return self::SUCCESS;
        }

        $pending = MemberNotification::query()
            ->whereNull('pushed_at')
            ->where('push_attempts', '<', self::MAX_ATTEMPTS)
            ->where('created_at', '>=', now()->subHours(self::MAX_AGE_HOURS))
            ->oldest('id')
            ->limit(200)
            ->get();

        $devices = MobileDevice::query()->connected()
            ->whereIn('user_id', $pending->pluck('user_id')->unique())
            ->get()
            ->groupBy('user_id');

        foreach ($pending as $notification) {
            $delivered = false;
            $failed = false;

            foreach ($devices->get($notification->user_id, []) as $device) {
                try {
                    if ($fcm->send($device, $notification)) {
                        $delivered = true;
                    } else {
                        $device->delete();
                    }
                } catch (Throwable $e) {
                    $failed = true;
                    report($e);
                }
            }

            // Un téléphone servi suffit : retenter ferait un doublon sur celui-ci
            if ($failed && ! $delivered) {
                $notification->increment('push_attempts');
            } else {
                $notification->update(['pushed_at' => now()]);
            }
        }

        return self::SUCCESS;
    }
}
