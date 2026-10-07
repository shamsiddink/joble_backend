<?php

use App\Support\Database\PgSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Анонимный режим кандидата: скрытые банки и отклик без имени до согласия
        Schema::table('candidate_profiles', function (Blueprint $table) {
            $table->boolean('anonymous')->default(false);
            $table->jsonb('hidden_banks')->default('[]');   // slug компаний, которым не показывать профиль
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->boolean('anonymous')->default(false);
            $table->timestamp('revealed_at')->nullable();   // кандидат открыл контакты работодателю
        });

        // Истории собеседований на странице компании — после модерации
        Schema::create('interview_experiences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 150);
            $table->jsonb('stages')->default('[]');
            $table->text('questions')->nullable();
            $table->smallInteger('difficulty')->default(3);
            $table->string('result', 20)->nullable();
            $table->timestamp('happened_at')->nullable();
            $table->string('status', 10)->default('pending');
            $table->timestamps();
        });
        PgSchema::check('interview_experiences', 'status', ['pending', 'approved', 'rejected']);
        PgSchema::constraint('interview_experiences', 'difficulty', 'difficulty BETWEEN 1 AND 5');
        DB::statement("CREATE INDEX interview_experiences_public_idx ON interview_experiences (company_id, created_at DESC) WHERE status = 'approved'");
    }

    public function down(): void
    {
        Schema::dropIfExists('interview_experiences');
        Schema::table('applications', fn (Blueprint $table) => $table->dropColumn(['anonymous', 'revealed_at']));
        Schema::table('candidate_profiles', fn (Blueprint $table) => $table->dropColumn(['anonymous', 'hidden_banks']));
    }
};
