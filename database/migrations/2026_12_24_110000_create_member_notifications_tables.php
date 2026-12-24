<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications de l'application mobile.
 *
 * - member_notifications : ce que le membre lit dans l'application. Séparée de
 *   `notifications`, qui sert à la cloche du personnel dans l'application web.
 * - mobile_devices : adresse Firebase (FCM) de chaque téléphone connecté.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('title');
            $table->text('body');
            // Écran à ouvrir dans l'application (ex. {"credit_id": 41})
            $table->json('data')->nullable();
            // Empêche de créer deux fois la même notification
            $table->string('dedupe_key', 100)->unique();
            $table->timestamp('read_at')->nullable();
            // Envoi au téléphone : vide = à envoyer
            $table->timestamp('pushed_at')->nullable();
            $table->unsignedTinyInteger('push_attempts')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
            $table->index(['pushed_at', 'created_at']);
        });

        Schema::create('mobile_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Jeton de connexion du téléphone : sans lui, plus aucun envoi
            $table->unsignedBigInteger('access_token_id')->index();
            // Empreinte SHA-256 : l'adresse complète est trop longue pour un index unique
            $table->string('fcm_token_hash', 64)->unique();
            $table->text('fcm_token');
            $table->string('platform', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_devices');
        Schema::dropIfExists('member_notifications');
    }
};
