<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Справочники: валюты, стартовые курсы, регионы и города, категории, навыки, типы занятости, тарифы.
 * Повторный запуск безопасен (upsert по ключам).
 */
class DictionarySeeder extends Seeder
{
    public function run(): void
    {
        DB::table('currencies')->upsert([
            ['code' => 'UZS', 'symbol' => "so'm", 'sort' => 1],
            ['code' => 'USD', 'symbol' => '$', 'sort' => 2],
            ['code' => 'EUR', 'symbol' => '€', 'sort' => 3],
        ], ['code'], ['symbol', 'sort']);

        // Стартовые курсы, чтобы фильтр по зарплате работал сразу. Актуальные — php artisan rates:fetch
        DB::table('exchange_rates')->insertOrIgnore([
            ['currency_code' => 'USD', 'rate_date' => now()->toDateString(), 'rate_to_uzs' => 12650, 'source' => 'seed'],
            ['currency_code' => 'EUR', 'rate_date' => now()->toDateString(), 'rate_to_uzs' => 14800, 'source' => 'seed'],
        ]);

        DB::table('employment_types')->upsert(array_map(fn ($row, $i) => [
            'code' => $row[0], 'name' => $this->name($row[1], $row[2], $row[3]), 'sort' => $i,
        ], [
            ['permanent', "Doimiy shartnoma", 'Трудовой договор', 'Permanent'],
            ['b2b', 'B2B', 'B2B', 'B2B'],
            ['contract', "Fuqarolik-huquqiy shartnoma", 'ГПХ', 'Contract'],
            ['internship', 'Amaliyot', 'Стажировка', 'Internship'],
        ], array_keys(array_fill(0, 4, 0))), ['code'], ['name', 'sort']);

        $this->regionsAndCities();
        $this->categoriesAndSkills();

        DB::table('pricing_plans')->upsert([
            ['code' => 'basic', 'name' => $this->name('Basic', 'Базовый', 'Basic'), 'price_uzs' => 490000,
                'duration_days' => 30, 'features' => json_encode(['featured_days' => 0]), 'is_active' => true],
            ['code' => 'pro', 'name' => $this->name('Pro', 'Pro', 'Pro'), 'price_uzs' => 990000,
                'duration_days' => 30, 'features' => json_encode(['featured_days' => 7]), 'is_active' => true],
            ['code' => 'premium', 'name' => $this->name('Premium', 'Премиум', 'Premium'), 'price_uzs' => 1990000,
                'duration_days' => 45, 'features' => json_encode(['featured_days' => 21, 'social_boost' => true]), 'is_active' => true],
        ], ['code'], ['name', 'price_uzs', 'duration_days', 'features', 'is_active']);
    }

    private function regionsAndCities(): void
    {
        // code, uz, ru, en, lat, lng, [cities: slug, uz, ru, en, lat, lng, popular]
        $regions = [
            ['UZ-TK', 'Toshkent shahri', 'Ташкент', 'Tashkent City', 41.3111, 69.2797, [
                ['tashkent', 'Toshkent', 'Ташкент', 'Tashkent', 41.3111, 69.2797, true]]],
            ['UZ-TO', 'Toshkent viloyati', 'Ташкентская область', 'Tashkent Region', 41.2, 69.6, [
                ['nurafshon', 'Nurafshon', 'Нурафшан', 'Nurafshon', 41.0431, 69.3574, false],
                ['chirchiq', 'Chirchiq', 'Чирчик', 'Chirchiq', 41.4689, 69.5822, false],
                ['angren', 'Angren', 'Ангрен', 'Angren', 41.0167, 70.1436, false]]],
            ['UZ-SA', 'Samarqand viloyati', 'Самаркандская область', 'Samarkand Region', 39.65, 66.96, [
                ['samarkand', 'Samarqand', 'Самарканд', 'Samarkand', 39.6542, 66.9597, true]]],
            ['UZ-BU', 'Buxoro viloyati', 'Бухарская область', 'Bukhara Region', 39.77, 64.42, [
                ['bukhara', 'Buxoro', 'Бухара', 'Bukhara', 39.7747, 64.4286, true]]],
            ['UZ-AN', 'Andijon viloyati', 'Андижанская область', 'Andijan Region', 40.78, 72.34, [
                ['andijan', 'Andijon', 'Андижан', 'Andijan', 40.7821, 72.3442, false]]],
            ['UZ-FA', "Farg'ona viloyati", 'Ферганская область', 'Fergana Region', 40.39, 71.78, [
                ['fergana', "Farg'ona", 'Фергана', 'Fergana', 40.3864, 71.7864, false],
                ['kokand', "Qo'qon", 'Коканд', 'Kokand', 40.5286, 70.9425, false]]],
            ['UZ-NG', 'Namangan viloyati', 'Наманганская область', 'Namangan Region', 41.0, 71.67, [
                ['namangan', 'Namangan', 'Наманган', 'Namangan', 40.9983, 71.6726, false]]],
            ['UZ-QR', "Qoraqalpog'iston Respublikasi", 'Республика Каракалпакстан', 'Karakalpakstan', 42.46, 59.6, [
                ['nukus', 'Nukus', 'Нукус', 'Nukus', 42.4531, 59.6103, false]]],
            ['UZ-QA', 'Qashqadaryo viloyati', 'Кашкадарьинская область', 'Kashkadarya Region', 38.86, 65.79, [
                ['karshi', 'Qarshi', 'Карши', 'Karshi', 38.8606, 65.7891, false]]],
            ['UZ-XO', 'Xorazm viloyati', 'Хорезмская область', 'Khorezm Region', 41.55, 60.63, [
                ['urgench', 'Urganch', 'Ургенч', 'Urgench', 41.5500, 60.6333, false],
                ['khiva', 'Xiva', 'Хива', 'Khiva', 41.3783, 60.3639, false]]],
            ['UZ-NW', 'Navoiy viloyati', 'Навоийская область', 'Navoi Region', 40.1, 65.38, [
                ['navoi', 'Navoiy', 'Навои', 'Navoi', 40.0844, 65.3792, false]]],
            ['UZ-SU', 'Surxondaryo viloyati', 'Сурхандарьинская область', 'Surkhandarya Region', 37.22, 67.28, [
                ['termez', 'Termiz', 'Термез', 'Termez', 37.2242, 67.2783, false]]],
            ['UZ-JI', 'Jizzax viloyati', 'Джизакская область', 'Jizzakh Region', 40.12, 67.84, [
                ['jizzakh', 'Jizzax', 'Джизак', 'Jizzakh', 40.1158, 67.8422, false]]],
            ['UZ-SI', 'Sirdaryo viloyati', 'Сырдарьинская область', 'Syrdarya Region', 40.49, 68.78, [
                ['gulistan', 'Guliston', 'Гулистан', 'Gulistan', 40.4897, 68.7842, false]]],
        ];

        foreach ($regions as $i => [$code, $uz, $ru, $en, $lat, $lng, $cities]) {
            DB::table('regions')->upsert([[
                'code' => $code, 'name' => $this->name($uz, $ru, $en), 'lat' => $lat, 'lng' => $lng, 'sort' => $i,
            ]], ['code'], ['name', 'lat', 'lng', 'sort']);
            $regionId = DB::table('regions')->where('code', $code)->value('id');

            foreach ($cities as $j => [$slug, $cuz, $cru, $cen, $clat, $clng, $popular]) {
                DB::table('cities')->upsert([[
                    'region_id' => $regionId, 'slug' => $slug, 'name' => $this->name($cuz, $cru, $cen),
                    'lat' => $clat, 'lng' => $clng, 'is_popular' => $popular, 'sort' => $j,
                ]], ['slug'], ['region_id', 'name', 'lat', 'lng', 'is_popular', 'sort']);
            }
        }
    }

    private function categoriesAndSkills(): void
    {
        // slug, name, lucide-иконка, градиент, is_new, навыки
        $categories = [
            ['javascript', 'JavaScript', 'braces', '#f7df1e', '#f0a500', false, ['JavaScript', 'TypeScript', 'React', 'Vue.js', 'Angular', 'Node.js', 'Next.js', 'Nest.js']],
            ['html', 'HTML', 'code-xml', '#e44d26', '#f16529', false, ['HTML', 'CSS', 'SASS', 'Tailwind CSS', 'Figma']],
            ['php', 'PHP', 'file-code', '#8892bf', '#4f5b93', false, ['PHP', 'Laravel', 'Symfony', 'Yii2', 'WordPress']],
            ['ruby', 'Ruby', 'gem', '#e0115f', '#9b111e', false, ['Ruby', 'Ruby on Rails']],
            ['python', 'Python', 'terminal', '#3776ab', '#ffd43b', false, ['Python', 'Django', 'FastAPI', 'Flask', 'Celery']],
            ['java', 'Java', 'coffee', '#f89820', '#5382a1', false, ['Java', 'Spring', 'Kotlin', 'Hibernate']],
            ['dotnet', '.NET', 'hash', '#512bd4', '#7a5cf0', false, ['C#', '.NET', 'ASP.NET Core', 'Entity Framework']],
            ['go', 'Go', 'zap', '#00add8', '#5dc9e2', false, ['Go', 'gRPC']],
            ['c', 'C/C++', 'cpu', '#00599c', '#659ad2', false, ['C', 'C++', 'Qt']],
            ['mobile', 'Mobile', 'smartphone', '#34c759', '#0a84ff', false, ['Swift', 'Flutter', 'Dart', 'React Native', 'Android']],
            ['testing', 'Testing', 'bug', '#9b59b6', '#6c3483', false, ['QA', 'Selenium', 'Playwright', 'Postman', 'JMeter']],
            ['devops', 'DevOps', 'infinity', '#2496ed', '#326ce5', false, ['Docker', 'Kubernetes', 'Terraform', 'Ansible', 'GitLab CI', 'Linux']],
            ['admin', 'Admin', 'server', '#607d8b', '#37474f', false, ['Windows Server', 'Active Directory', 'Networking', 'VMware']],
            ['ux-ui', 'UX/UI', 'pen-tool', '#ff7262', '#a259ff', false, ['UX Research', 'Prototyping', 'Design Systems']],
            ['pm', 'PM', 'kanban', '#00b894', '#00796b', false, ['Scrum', 'Jira', 'Agile']],
            ['game', 'Game', 'gamepad-2', '#ff5722', '#bf360c', false, ['Unity', 'Unreal Engine']],
            ['analytics', 'Analytics', 'chart-line', '#00bcd4', '#0097a7', false, ['SQL', 'Power BI', 'Tableau', 'Excel']],
            ['data', 'Data', 'database', '#4caf50', '#1b5e20', false, ['PostgreSQL', 'ClickHouse', 'Kafka', 'Spark', 'Airflow', 'Redis', 'MongoDB']],
            ['ai', 'AI/ML', 'sparkles', '#ff4081', '#7c4dff', false, ['Machine Learning', 'PyTorch', 'LLM', 'Computer Vision']],
            ['security', 'Security', 'shield', '#f44336', '#b71c1c', false, ['Pentest', 'SIEM', 'OWASP']],
            ['erp', 'ERP', 'boxes', '#795548', '#4e342e', false, ['1C', 'SAP']],
            ['architecture', 'Architecture', 'layers', '#3f51b5', '#1a237e', false, ['Microservices', 'System Design']],
            ['support', 'Support', 'headphones', '#8bc34a', '#558b2f', false, ['Helpdesk', 'ITIL']],
            ['banking', 'Banking', 'landmark', '#0d7c66', '#41b3a2', true, ['ABS', 'Core Banking', 'SWIFT', 'Payments', 'AML', 'Oracle PL/SQL']],
            ['other', 'Other', 'shapes', '#9e9e9e', '#616161', false, ['Git', 'REST API', 'GraphQL']],
        ];

        foreach ($categories as $i => [$slug, $title, $icon, $from, $to, $isNew, $skills]) {
            DB::table('categories')->upsert([[
                'slug' => $slug, 'name' => $this->name($title, $title, $title), 'icon' => $icon,
                'color_from' => $from, 'color_to' => $to, 'is_new' => $isNew, 'sort' => $i, 'is_active' => true,
            ]], ['slug'], ['name', 'icon', 'color_from', 'color_to', 'is_new', 'sort']);
            $categoryId = DB::table('categories')->where('slug', $slug)->value('id');

            foreach ($skills as $skill) {
                DB::table('skills')->upsert([[
                    'name' => $skill, 'slug' => $this->skillSlug($skill), 'category_id' => $categoryId, 'aliases' => '[]',
                ]], ['slug'], ['name', 'category_id']);
            }
        }
    }

    /** C# → csharp, C++ → cpp, .NET → dotnet */
    public static function skillSlug(string $name): string
    {
        return ['C#' => 'csharp', 'C++' => 'cpp', '.NET' => 'dotnet', 'C' => 'c-lang'][$name] ?? Str::slug($name);
    }

    private function name(string $uz, string $ru, string $en): string
    {
        return json_encode(['uz' => $uz, 'ru' => $ru, 'en' => $en], JSON_UNESCAPED_UNICODE);
    }
}
