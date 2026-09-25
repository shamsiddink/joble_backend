<?php

use App\Support\Database\PgSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Рабочее пространство работодателя: кадровое агентство или группа компаний.
        // Все данные кабинета принадлежат тенанту, публичная лента — общая.
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 63)->unique();          // поддомен: acme.jobflow.uz
            $table->string('name', 150);
            $table->string('status', 10)->default('active');
            $table->foreignId('logo_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->jsonb('settings')->default('{}');      // брендинг, локаль, подпись в письмах
            $table->timestamps();
            $table->softDeletes();
        });
        PgSchema::check('tenants', 'status', ['active', 'suspended']);

        Schema::create('tenant_members', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('role', 10)->default('recruiter');
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['tenant_id', 'user_id']);
        });
        PgSchema::check('tenant_members', 'role', ['owner', 'admin', 'recruiter']);

        // tenant_id денормализован в offers и orders, чтобы кабинет фильтровался одним индексом
        foreach (['companies', 'offers', 'orders'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('tenant_id')->nullable()->index()->constrained()->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['orders', 'offers', 'companies'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropConstrainedForeignId('tenant_id'));
        }
        Schema::dropIfExists('tenant_members');
        Schema::dropIfExists('tenants');
    }
};
