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
        // Переписка по отклику: одна ветка на пару «кандидат — вакансия»
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('offer_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable();
            // Счётчики непрочитанного: пересчитывать по сообщениям дорого
            $table->unsignedInteger('candidate_unread')->default(0);
            $table->unsignedInteger('employer_unread')->default(0);
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            // candidate | employer | system — системные пишет сама площадка при смене статуса
            $table->string('author', 10);
            $table->text('body');
            $table->jsonb('meta')->default('{}');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        PgSchema::check('messages', 'author', ['candidate', 'employer', 'system']);
        DB::statement('CREATE INDEX messages_thread_idx ON messages (conversation_id, created_at DESC)');

        // Подписки браузера на уведомления (Web Push): одна на устройство
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->string('public_key', 255)->nullable();
            $table->string('auth_token', 255)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX push_subscriptions_endpoint_unique ON push_subscriptions (md5(endpoint))');
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
