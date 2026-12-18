<?php

namespace Tests\Unit;

use App\Services\Cv\CvTextExtractor;
use App\Services\Cv\CvTextParser;
use App\Services\Cv\PdfText;
use PHPUnit\Framework\TestCase;

/**
 * Импорт резюме без базы: текст из PDF/DOCX/TXT и разбор в черновик CV.
 * Файлы в tests/Fixtures/cv: hh.pdf — выгрузка в стиле hh (Chrome, Identity-H), ru.pdf — из Word/LibreOffice,
 * uz.docx — узбекское резюме, en.txt — «самодельное» английское.
 */
class CvTextParserTest extends TestCase
{
    private function parse(string $file): array
    {
        $path = __DIR__.'/../Fixtures/cv/'.$file;
        $text = (new CvTextExtractor(new PdfText))->fromBytes((string) file_get_contents($path), pathinfo($path, PATHINFO_EXTENSION));

        return (new CvTextParser)->parse($text);
    }

    public function test_hh_pdf_from_chrome(): void
    {
        $result = $this->parse('hh.pdf');
        $cv = $result['cv'];

        $this->assertSame('Юсупов Шерзод Алишерович', $cv['personal']['full_name']);
        $this->assertSame('Руководитель отдела розничного кредитования', $cv['personal']['headline']);
        $this->assertSame('sherzod.yusupov@inbox.uz', $cv['personal']['email']);
        $this->assertSame('+998 97 700 11 22', $cv['personal']['phone']);
        $this->assertSame('Ташкент', $cv['personal']['city']);

        $this->assertCount(2, $cv['experiences']);
        $this->assertSame(['Ипотека-банк', 'Начальник отдела розничного кредитования', '2020-01', null, true],
            [$cv['experiences'][0]['company'], $cv['experiences'][0]['position'], $cv['experiences'][0]['start'], $cv['experiences'][0]['end'], $cv['experiences'][0]['current']]);
        $this->assertSame(['Асака банк', '2016-09', '2019-12'], [$cv['experiences'][1]['company'], $cv['experiences'][1]['start'], $cv['experiences'][1]['end']]);

        $this->assertSame('Ташкентский государственный экономический университет', $cv['education'][0]['institution']);
        $this->assertSame(['Магистр', 'Финансы и кредит'], [$cv['education'][0]['degree'], $cv['education'][0]['field']]);
        $this->assertSame(['Управление командой', 'Кредитный анализ', 'Скоринг', 'Продажи банковских продуктов'], array_column($cv['skills'], 'name'));
        $this->assertSame(['native', 'C1', 'B1'], array_column($cv['languages'], 'level'));
        $this->assertSame([], $result['notes']);
        $this->assertContains('experience:2', $result['found']);
    }

    public function test_word_pdf_in_russian(): void
    {
        $cv = $this->parse('ru.pdf')['cv'];

        $this->assertSame('Алиев Тимур Рустамович', $cv['personal']['full_name']);
        $this->assertSame('Кредитный аналитик', $cv['personal']['headline']);
        $this->assertSame('АКБ «Kapitalbank»', $cv['experiences'][0]['company']);
        $this->assertSame('Старший кредитный аналитик', $cv['experiences'][0]['position']);
        $this->assertStringContainsString('Снизил долю проблемных кредитов', $cv['experiences'][0]['description']);
        $this->assertSame(['2018-08', '2021-05'], [$cv['experiences'][1]['start'], $cv['experiences'][1]['end']]);
        $this->assertSame(['Ташкентский финансовый институт', 'Бакалавр', 'Банковское дело'], [$cv['education'][0]['institution'], $cv['education'][0]['degree'], $cv['education'][0]['field']]);
        $this->assertSame(['Финансовое моделирование', 'Coursera', '2022-01'], [$cv['certifications'][0]['name'], $cv['certifications'][0]['issuer'], $cv['certifications'][0]['date']]);
        $this->assertContains('Power BI', array_column($cv['skills'], 'name'));
        $this->assertStringStartsWith('Ответственный', $cv['summary']);
    }

    public function test_uzbek_docx(): void
    {
        $cv = $this->parse('uz.docx')['cv'];

        $this->assertSame('Karimova Dilnoza Baxtiyorovna', $cv['personal']['full_name']);
        $this->assertSame('Kassir-operator', $cv['personal']['headline']);
        $this->assertSame('Samarqand', $cv['personal']['city']);
        $this->assertSame(['Agrobank ATB', 'Samarqand', '2022-03', true], [$cv['experiences'][0]['company'], $cv['experiences'][0]['city'], $cv['experiences'][0]['start'], $cv['experiences'][0]['current']]);
        $this->assertSame(['Hamkorbank', 'Stajyor', '2021-09', '2022-02'], [$cv['experiences'][1]['company'], $cv['experiences'][1]['position'], $cv['experiences'][1]['start'], $cv['experiences'][1]['end']]);
        $this->assertSame(['Samarqand iqtisodiyot va servis instituti', 'Bakalavr', 'Moliya va moliyaviy texnologiyalar'], [$cv['education'][0]['institution'], $cv['education'][0]['degree'], $cv['education'][0]['field']]);
        $this->assertSame([['name' => "O'zbek", 'level' => 'native'], ['name' => 'Rus', 'level' => 'B2'], ['name' => 'Ingliz', 'level' => 'A2']], $cv['languages']);
    }

    public function test_free_form_english_text(): void
    {
        $cv = $this->parse('en.txt')['cv'];

        $this->assertSame('John Smith', $cv['personal']['full_name']);
        $this->assertSame('Tashkent', $cv['personal']['city']);
        $this->assertSame(['TBC Bank', 'Tashkent', 'Senior Software Engineer', '2021-03', true], [$cv['experiences'][0]['company'], $cv['experiences'][0]['city'], $cv['experiences'][0]['position'], $cv['experiences'][0]['start'], $cv['experiences'][0]['current']]);
        $this->assertSame(['2013-09', '2017-06', 'Bachelor'], [$cv['education'][0]['start'], $cv['education'][0]['end'], $cv['education'][0]['degree']]);
        $this->assertSame(['PHP', 'Laravel', 'PostgreSQL', 'Docker', 'Kubernetes'], array_column($cv['skills'], 'name'));
        $this->assertSame(['C1', 'native', 'B2'], array_column($cv['languages'], 'level'));
    }

    public function test_txt_in_windows_1251_and_empty_text(): void
    {
        $utf8 = (string) file_get_contents(__DIR__.'/../Fixtures/cv/ru.txt');
        $text = (new CvTextExtractor(new PdfText))->fromBytes(mb_convert_encoding($utf8, 'Windows-1251', 'UTF-8'), 'txt');
        $this->assertSame('Алиев Тимур Рустамович', (new CvTextParser)->parse($text)['cv']['personal']['full_name']);

        $empty = (new CvTextParser)->parse('');
        $this->assertContains('missing:full_name', $empty['notes']);
        $this->assertContains('missing:experience', $empty['notes']);
        $this->assertSame([], $empty['cv']['experiences']);
    }
}
