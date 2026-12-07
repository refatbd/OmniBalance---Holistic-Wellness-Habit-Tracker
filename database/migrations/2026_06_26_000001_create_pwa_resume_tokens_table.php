<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Durable "resume" tokens for the installed PWA.
     *
     * Android Chrome batches cookie-store writes in its own process memory and
     * only commits them to disk on a graceful pause. A system Force-Stop is a
     * SIGKILL — the flush never runs, so a just-issued login cookie can be lost,
     * leaving the user logged out on the next launch. To survive that, we store a
     * single-use, rotating "selector:validator" token in IndexedDB (which IS
     * flushed promptly) and replay it on launch to restore the session.
     *
     * Only the validator HASH is stored here, so a database leak cannot be
     * replayed. Tokens rotate on every use (reuse trips theft detection).
     */
    public function up(): void
    {
        Schema::create('pwa_resume_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('selector', 32)->unique();   // public lookup id (random)
            $table->string('validator', 64);            // sha256 hex of the secret half
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pwa_resume_tokens');
    }
};
