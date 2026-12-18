<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * POST /me/cvs/import: черновик проходит валидацию POST /me/cvs без правок — так его и сохраняет фронтенд.
 * Миграции завязаны на PostgreSQL:  DB_CONNECTION=pgsql DB_DATABASE=<тестовая база> php artisan test --filter=CvImportTest
 */
class CvImportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Нужен PostgreSQL: DB_CONNECTION=pgsql DB_DATABASE=<тестовая база>.');
        }
    }

    private function fixture(string $name, ?string $mime = null): UploadedFile
    {
        return new UploadedFile(__DIR__.'/../Fixtures/cv/'.$name, $name, $mime, null, true);
    }

    private function actingAsCandidate(): User
    {
        $user = User::create(['email' => 'import-'.uniqid().'@gmail.com', 'full_name' => 'Candidate', 'password' => 'Password123', 'locale' => 'ru']);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_requires_auth(): void
    {
        $this->postJson('/api/v1/me/cvs/import', ['text' => 'x'])->assertUnauthorized();
    }

    public function test_pdf_import_and_draft_saves_as_cv(): void
    {
        $user = $this->actingAsCandidate();

        $response = $this->post('/api/v1/me/cvs/import', ['file' => $this->fixture('hh.pdf', 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.cv.personal.full_name', 'Юсупов Шерзод Алишерович')
            ->assertJsonPath('data.cv.experiences.0.company', 'Ипотека-банк')
            ->assertJsonPath('data.notes', []);
        $this->assertDatabaseMissing('cvs', ['user_id' => $user->id]); // импорт ничего не сохраняет

        $this->postJson('/api/v1/me/cvs', $response->json('data.cv'))
            ->assertCreated()
            ->assertJsonPath('data.personal.full_name', 'Юсупов Шерзод Алишерович');
    }

    public function test_docx_and_pasted_text(): void
    {
        $this->actingAsCandidate();

        $this->post('/api/v1/me/cvs/import', ['file' => $this->fixture('uz.docx')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.cv.personal.headline', 'Kassir-operator');

        $draft = $this->postJson('/api/v1/me/cvs/import', ['text' => file_get_contents(__DIR__.'/../Fixtures/cv/en.txt')])
            ->assertOk()
            ->assertJsonPath('data.cv.personal.email', 'john.smith@example.com')
            ->json('data.cv');
        $this->postJson('/api/v1/me/cvs', $draft)->assertCreated();
    }

    public function test_validation_errors(): void
    {
        $this->actingAsCandidate();

        $this->postJson('/api/v1/me/cvs/import', [])->assertUnprocessable()->assertJsonValidationErrors(['file', 'text']);
        $this->post('/api/v1/me/cvs/import', ['file' => UploadedFile::fake()->create('cv.exe', 10)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->post('/api/v1/me/cvs/import', ['file' => UploadedFile::fake()->create('cv.pdf', 6000, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        // PDF без текстового слоя (скан) или пустой
        $this->post('/api/v1/me/cvs/import', ['file' => UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\n%%EOF")], ['Accept' => 'application/json', 'Accept-Language' => 'ru'])
            ->assertUnprocessable()->assertJsonValidationErrors('file')
            ->assertJsonPath('errors.file.0', 'Не удалось прочитать текст из файла. Если это скан — загрузите DOCX или вставьте текст.');
    }
}
