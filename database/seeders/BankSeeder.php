<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Банки Узбекистана — лента направлений площадки.
 * slug совпадает с идентификатором банка на фронте (src/lib/banks.ts), company_slug — со slug его компании.
 * Логотипы лежат во фронте в public/banks; в API можно загрузить свой файл (logo_file_id).
 */
class BankSeeder extends Seeder
{
    /** slug, короткое имя, полное имя, файл знака, цвет, ключевые слова, плотный знак, заглушка, slug компании */
    public const BANKS = [
        ['nbu', 'НБУ', 'Национальный банк Узбекистана', 'nbu.png', '#1c4a8f', ['nbu', 'milliybank', 'национальныйбанк', 'nationalbank'], false, false, 'nbu'],
        ['sqb', 'SQB', 'Узпромстройбанк (SQB)', 'sqb.png', '#1f3c6e', ['sqb', 'sanoatqurilish', 'uzpromstroy', 'узпромстрой'], false, false, 'sqb'],
        ['agro', 'Agrobank', 'Agrobank', 'agrobank.png', '#12c35a', ['agrobank', 'агробанк'], true, false, 'agrobank'],
        ['kapital', 'Kapital', 'Kapitalbank', 'kapitalbank.png', '#f5c400', ['kapitalbank', 'капиталбанк'], true, false, 'kapitalbank'],
        ['hamkor', 'Hamkor', 'Hamkorbank', 'hamkorbank.png', '#12a454', ['hamkor', 'хамкор'], false, false, 'hamkorbank'],
        ['ipoteka', 'Ipoteka', 'Ipoteka-bank', 'ipotekabank.png', '#4caf1f', ['ipoteka', 'ипотека'], false, false, 'ipoteka-bank'],
        ['asaka', 'Asaka', 'Asakabank', 'asakabank.png', '#e3202a', ['asaka', 'асака'], true, false, 'asakabank'],
        ['xalq', 'Xalq', 'Xalq banki', 'xalqbanki.png', '#1d6b5a', ['xalqbank', 'xalqbanki', 'халкбанк', 'народныйбанк'], false, false, 'xalq-banki'],
        ['uzum', 'Uzum', 'Uzum Bank', 'uzumbank.png', '#7000ff', ['uzumbank', 'узумбанк'], false, false, 'uzum-bank'],
        ['tbc', 'TBC', 'TBC Bank', 'tbcbank.png', '#00a3e0', ['tbc'], false, false, 'tbc-bank'],
        ['anor', 'Anor', 'Anorbank', 'anorbank.png', '#9a2043', ['anor', 'анор'], false, false, 'anorbank'],
        ['aab', 'AAB', 'Asia Alliance Bank', 'aab.png', '#1c3f8f', ['asiaalliance', 'aab', 'азияальянс'], false, false, 'asia-alliance-bank'],
        ['aloqa', 'Aloqa', 'Aloqabank', 'aloqabank.png', '#1d9bf0', ['aloqa', 'алока'], true, false, 'aloqabank'],
        ['davr', 'Davr', 'Davr Bank', 'davrbank.png', '#1a8a6e', ['davr', 'давр'], false, false, 'davr-bank'],
        ['ofb', 'Orient', 'Orient Finans Bank', 'ofb.png', '#c9a14a', ['orientfinans', 'ofb', 'ориентфинанс'], false, false, 'orient-finans-bank'],
        ['trast', 'Trastbank', 'Trastbank', 'trastbank.png', '#0b6fb8', ['trast', 'траст'], false, false, 'trastbank'],
        ['universal', 'Universal', 'Universalbank', 'universalbank.png', '#e3202a', ['universalbank', 'универсалбанк'], true, false, 'universalbank'],
        ['avo', 'AVO', 'AVO Bank', 'avo.png', '#3b1f5e', ['avo'], false, false, 'avo-bank'],
        ['mk', 'MKBank', 'Mikrokreditbank', 'mkbank.png', '#3aa935', ['mikrokredit', 'mkbank', 'микрокредит'], true, false, 'mikrokreditbank'],
        ['brb', 'BRB', 'Biznesni rivojlantirish banki', 'brb.png', '#e3202a', ['biznesnirivojlantirish', 'brb', 'развитиябизнеса'], false, false, 'brb'],
        ['poytaxt', 'Poytaxt', 'Poytaxt Bank', 'poytaxtbank.png', '#e3202a', ['poytaxt', 'пойтахт'], true, false, 'poytaxt-bank'],
        ['garant', 'Garant', 'Garant Bank', 'garantbank.png', '#3a3a3a', ['garant', 'savdogar', 'гарант'], false, false, 'garant-bank'],
        ['infin', 'InfinBank', 'InfinBank', 'infinbank.png', '#2b3d8f', ['infinbank', 'инфинбанк'], false, false, 'infinbank'],
        ['tenge', 'Tenge', 'Tenge Bank', 'tengebank.png', '#0e8a4b', ['tengebank', 'tenge', 'тенге'], false, false, 'tenge-bank'],
        ['turon', 'Turonbank', 'Turonbank', 'turonbank.png', '#1c3f7a', ['turonbank', 'туронбанк', 'turon'], false, false, 'turonbank'],
        ['ipakyuli', 'Ipak Yo‘li', 'Ipak Yo‘li Bank', 'ipakyuli.png', '#0b6a1e', ['ipakyuli', 'ipakyoli', 'ипакйули', 'ипакйўли'], false, false, 'ipak-yuli-bank'],
        ['octo', 'Octobank', 'Octobank', 'octobank.png', '#223556', ['octobank', 'oktobank', 'октобанк', 'ravnaq'], false, false, 'octobank'],
        ['hayot', 'Hayot', 'Hayot Bank', 'hayotbank.png', '#0e6e6e', ['hayotbank', 'хаётбанк', 'hayot'], false, false, 'hayot-bank'],
        ['open', 'Openbank', 'Openbank', 'openbank.png', '#2f7cf6', ['openbank', 'опенбанк'], false, false, 'openbank'],
        ['apex', 'Apex', 'Apex Bank', 'apexbank.png', '#1f2a44', ['apexbank', 'апексбанк'], false, true, 'apex-bank'],
        ['kdb', 'KDB', 'KDB Bank Uzbekistan', 'kdb.png', '#1c3f8f', ['kdb'], false, false, 'kdb-bank'],
        ['ziraat', 'Ziraat', 'Ziraat Bank Uzbekistan', 'ziraatbank.png', '#e30a17', ['ziraat'], false, false, 'ziraat-bank'],
        ['asiainvest', 'Asia Invest', 'Asia Invest Bank', 'asiainvestbank.png', '#1d4d3a', ['asiainvest', 'азияинвест'], false, false, 'asia-invest-bank'],
        ['cbu', 'ЦБ РУз', 'Центральный банк Узбекистана', 'cbu.png', '#c9a14a', ['markaziybank', 'центральныйбанк', 'cbu'], false, false, 'cbu'],
    ];

    public function run(): void
    {
        $tashkent = DB::table('cities')->where('slug', 'tashkent')->value('id');

        foreach (self::BANKS as $index => [$slug, $name, $fullName, $logo, $color, $keywords, $compact, $placeholder]) {
            DB::table('banks')->upsert([[
                'slug' => $slug,
                'name' => $name,
                'full_name' => $fullName,
                'logo' => $logo,
                'color' => $color,
                'keywords' => json_encode($keywords, JSON_UNESCAPED_UNICODE),
                'compact' => $compact,
                'placeholder' => $placeholder,
                // Головные офисы всех банков — в Ташкенте; остальные реквизиты заполняет администратор
                'hq_city_id' => $tashkent,
                'socials' => '{}',
                'is_active' => true,
                'sort' => $index,
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['slug'], ['name', 'full_name', 'logo', 'color', 'keywords', 'compact', 'placeholder', 'sort', 'updated_at']);
        }
    }
}
