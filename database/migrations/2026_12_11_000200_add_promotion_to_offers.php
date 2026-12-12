<?php

use App\Support\Database\PgSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Спецпредложения — продвигаемые вакансии: рамка в цвете банка, бейдж и список выгод в карточке,
 * карусель над лентой. Срок действия — существующее offers.featured_until («в топе до»):
 * одна оплаченная дата и поднимает вакансию наверх ленты, и включает выделение.
 *
 *   promotion_kind  — special (спецпредложение банка) или hot (срочный найм); NULL — обычная вакансия
 *   promotion_perks — короткие выгоды: «Бонус при выходе», «ДМС для семьи»…
 *   promotion_label — своя подпись вместо «Спецпредложение»
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('promotion_kind', 10)->nullable();
            $table->jsonb('promotion_perks')->default('[]');
            $table->string('promotion_label', 40)->nullable();
        });

        PgSchema::check('offers', 'promotion_kind', ['special', 'hot']);
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn(['promotion_kind', 'promotion_perks', 'promotion_label']);
        });
    }
};
