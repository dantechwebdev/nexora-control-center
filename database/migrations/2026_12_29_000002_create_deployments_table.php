<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deployments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('base_url');
            // Ciphertext only: App\Models\Deployment casts this `encrypted`
            // (Laravel Crypt / APP_KEY). Never store or log the plaintext.
            $table->text('management_key');
            // Registry status: active | maintenance | archived
            $table->string('status')->default('active');
            $table->text('notes')->nullable();
            // Last health snapshot from GET /manage/health.
            $table->string('last_health_status')->default('unknown'); // unknown|ok|error
            $table->timestamp('last_health_at')->nullable();
            $table->json('last_health_payload')->nullable();
            $table->text('last_health_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployments');
    }
};
