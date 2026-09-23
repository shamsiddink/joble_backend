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
        Schema::create('bookmarks', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offer_id')->index()->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'offer_id']);
        });

        // Отклики. user_id = NULL — отклик без регистрации
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('full_name', 150);
            $table->string('email');
            $table->string('phone', 20)->nullable();
            $table->foreignId('cv_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->text('cover_letter')->nullable();
            $table->decimal('expected_salary', 14, 2)->nullable();
            $table->char('expected_currency', 3)->nullable();
            $table->string('status', 12)->default('new');
            $table->timestamps();
            $table->unique(['offer_id', 'email']);               // без дублей откликов
            $table->index(['offer_id', 'status', 'created_at']);
            $table->foreign('expected_currency')->references('code')->on('currencies');
        });
        PgSchema::check('applications', 'status', ['new', 'viewed', 'shortlisted', 'interview', 'offer', 'hired', 'rejected', 'withdrawn']);
        DB::statement('CREATE INDEX applications_user_idx ON applications (user_id, created_at DESC) WHERE user_id IS NOT NULL');

        // История статусов отклика (воронка рекрутера)
        Schema::create('application_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 12)->nullable();
            $table->string('to_status', 12);
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['application_id', 'created_at']);
        });

        // Подписки на поиск (job alerts): тот же набор фильтров, что у GET /offers
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('name', 100)->nullable();
            $table->jsonb('filters');
            $table->string('frequency', 8)->default('daily');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
        });
        PgSchema::check('saved_searches', 'frequency', ['instant', 'daily', 'weekly']);
        DB::statement('CREATE INDEX saved_searches_due_idx ON saved_searches (frequency, last_sent_at) WHERE is_active');
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_searches');
        Schema::dropIfExists('application_events');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('bookmarks');
    }
};
