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
        // Подписка рабочего пространства: один активный тариф на кабинет
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 40)->unique();            // sub_xxx — во внешнем API
            $table->foreignId('tenant_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('plan', 20);
            $table->string('billing_period', 8);
            $table->unsignedBigInteger('price');                  // снимок цены периода
            $table->char('currency', 3)->default('UZS');
            $table->string('status', 16)->default('active');
            $table->timestamp('started_at');
            $table->timestamp('current_period_start');
            $table->timestamp('current_period_end');
            $table->timestamp('next_billing_date')->nullable();
            $table->boolean('auto_renew')->default(true);
            $table->timestamp('cancelled_at')->nullable();
            $table->string('payment_method', 20)->nullable();
            $table->jsonb('scheduled_change')->nullable();        // {plan, billing_period, effective_at}
            $table->timestamps();
        });
        PgSchema::check('subscriptions', 'plan', ['free', 'start', 'business', 'pro', 'enterprise']);
        PgSchema::check('subscriptions', 'billing_period', ['monthly', 'annual']);
        PgSchema::check('subscriptions', 'status', ['active', 'pending_payment', 'past_due', 'cancelled', 'expired']);
        // Активная подписка у кабинета одна
        DB::statement("CREATE UNIQUE INDEX subscriptions_tenant_active_unique ON subscriptions (tenant_id) WHERE status IN ('active', 'pending_payment') AND tenant_id IS NOT NULL");

        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 40)->unique();            // inv_xxx
            $table->string('number', 24)->unique();               // GS-2026-000123
            $table->foreignId('subscription_id')->index()->constrained()->cascadeOnDelete();
            $table->string('plan', 20);
            $table->string('billing_period', 8);
            $table->timestamp('issued_at');
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->unsignedBigInteger('amount');                 // цена периода по прайсу
            $table->unsignedBigInteger('credit')->default(0);     // зачёт остатка прошлой подписки
            $table->unsignedBigInteger('total');                  // к оплате
            $table->char('currency', 3)->default('UZS');
            $table->string('status', 8)->default('pending');
            $table->string('payment_method', 20)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
        PgSchema::check('subscription_invoices', 'status', ['paid', 'pending', 'void']);

        // Вопросы отбора хранятся в вакансии, ответы — в отклике
        Schema::table('offers', fn (Blueprint $table) => $table->jsonb('screening_questions')->default('[]'));
        Schema::table('applications', fn (Blueprint $table) => $table->jsonb('screening_answers')->nullable());
    }

    public function down(): void
    {
        Schema::table('applications', fn (Blueprint $table) => $table->dropColumn('screening_answers'));
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn('screening_questions'));
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscriptions');
    }
};
