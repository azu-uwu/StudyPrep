<?php

namespace Tests\Concerns;

use App\Models\ExamSection;
use App\Models\QuestionType;
use App\Models\Skill;
use App\Services\PdfImport\Contracts\PdfLayoutExtractorInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

trait BuildsImportFixtures
{
    /**
     * Khởi tạo đầy đủ skills (LC, RC, SPK, WRI), exam_section và question_type cho test import.
     */
    protected function seedToeicSections(): void
    {
        $lc = Skill::firstOrCreate(['code' => 'LC'], ['skill_id' => 1, 'skill_name' => 'Listening']);
        $rc = Skill::firstOrCreate(['code' => 'RC'], ['skill_id' => 2, 'skill_name' => 'Reading']);
        $spk = Skill::firstOrCreate(['code' => 'SPK'], ['skill_id' => 3, 'skill_name' => 'Speaking']);
        $wri = Skill::firstOrCreate(['code' => 'WRI'], ['skill_id' => 4, 'skill_name' => 'Writing']);

        foreach ([
            ['section_id' => 1, 'skill_id' => $lc->skill_id, 'code' => 'PART1', 'name' => 'Photographs', 'sequence_no' => 1],
            ['section_id' => 2, 'skill_id' => $lc->skill_id, 'code' => 'PART2', 'name' => 'Question-Response', 'sequence_no' => 2],
            ['section_id' => 3, 'skill_id' => $lc->skill_id, 'code' => 'PART3', 'name' => 'Conversations', 'sequence_no' => 3],
            ['section_id' => 4, 'skill_id' => $lc->skill_id, 'code' => 'PART4', 'name' => 'Talks', 'sequence_no' => 4],
            ['section_id' => 5, 'skill_id' => $rc->skill_id, 'code' => 'PART5', 'name' => 'Incomplete Sentences', 'sequence_no' => 5],
            ['section_id' => 6, 'skill_id' => $rc->skill_id, 'code' => 'PART6', 'name' => 'Text Completion', 'sequence_no' => 6],
            ['section_id' => 7, 'skill_id' => $rc->skill_id, 'code' => 'PART7', 'name' => 'Reading Comprehension', 'sequence_no' => 7],
            ['section_id' => 8, 'skill_id' => $spk->skill_id, 'code' => 'SPK_T1', 'name' => 'Read a text aloud', 'sequence_no' => 8],
            ['section_id' => 9, 'skill_id' => $spk->skill_id, 'code' => 'SPK_T2', 'name' => 'Describe a picture', 'sequence_no' => 9],
            ['section_id' => 10, 'skill_id' => $spk->skill_id, 'code' => 'SPK_T3', 'name' => 'Respond to questions', 'sequence_no' => 10],
            ['section_id' => 11, 'skill_id' => $spk->skill_id, 'code' => 'SPK_T4', 'name' => 'Respond using information provided', 'sequence_no' => 11],
            ['section_id' => 12, 'skill_id' => $spk->skill_id, 'code' => 'SPK_T5', 'name' => 'Express an opinion', 'sequence_no' => 12],
            ['section_id' => 13, 'skill_id' => $wri->skill_id, 'code' => 'WRITING_T1', 'name' => 'Write a sentence based on a picture', 'sequence_no' => 13],
            ['section_id' => 14, 'skill_id' => $wri->skill_id, 'code' => 'WRITING_T2', 'name' => 'Respond to a written request', 'sequence_no' => 14],
            ['section_id' => 15, 'skill_id' => $wri->skill_id, 'code' => 'WRITING_T3', 'name' => 'Write an opinion essay', 'sequence_no' => 15],
        ] as $sec) {
            ExamSection::firstOrCreate(['code' => $sec['code']], $sec);
        }

        QuestionType::firstOrCreate(['question_type_id' => 1], ['name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);
        QuestionType::firstOrCreate(['question_type_id' => 2], ['name' => 'Audio Response', 'response_mode' => 'AUDIO']);
        QuestionType::firstOrCreate(['question_type_id' => 3], ['name' => 'Written Response', 'response_mode' => 'TEXT']);
    }

    /**
     * Đảm bảo bảng pivot test_form_question tồn tại trong SQLite in-memory.
     */
    protected function ensureTestFormQuestionPivot(): void
    {
        if (! Schema::hasTable('test_form_question')) {
            Schema::create('test_form_question', function (Blueprint $table): void {
                $table->unsignedBigInteger('test_form_id');
                $table->unsignedBigInteger('question_id');
                $table->unsignedInteger('sequence_no')->default(1);
                $table->primary(['test_form_id', 'question_id']);
            });
        }
    }

    /**
     * Bind fake PdfLayoutExtractorInterface vào container theo callback hoặc payload tĩnh.
     *
     * @param  callable(string, string, string, string): array<string, mixed>|array<string, mixed>  $resolver
     */
    protected function bindFakePdfExtractor(callable|array $resolver): void
    {
        $this->app->bind(PdfLayoutExtractorInterface::class, static function () use ($resolver): PdfLayoutExtractorInterface {
            return new class($resolver) implements PdfLayoutExtractorInterface
            {
                /**
                 * @param  callable|array<string, mixed>  $resolver
                 */
                public function __construct(private readonly mixed $resolver) {}

                /**
                 * @return array<string, mixed>
                 */
                public function extract(
                    string $pdfAbsolutePath,
                    string $imageOutputDir,
                    string $relativeImagePrefix,
                    string $importScope = 'AUTO',
                ): array {
                    if (is_callable($this->resolver)) {
                        return ($this->resolver)($pdfAbsolutePath, $imageOutputDir, $relativeImagePrefix, $importScope);
                    }

                    return $this->resolver;
                }
            };
        });
    }

    /**
     * Tạo nhanh file .docx hợp lệ trong thư mục tạm từ XML word/document.xml và media đính kèm.
     *
     * @param  array<string, string>  $mediaFiles  Map ['word/media/image1.png' => binaryContent]
     */
    protected function buildMinimalDocx(string $documentXml, array $mediaFiles = [], ?string $relsXml = null): string
    {
        $docxPath = tempnam(sys_get_temp_dir(), 'studyprep_docx_').'.docx';
        $zip = new ZipArchive;
        $opened = $zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $this->assertTrue($opened === true, 'Cannot create temporary DOCX archive.');

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Default Extension="jpg" ContentType="image/jpeg"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $documentXml);

        if ($relsXml !== null) {
            $zip->addFromString('word/_rels/document.xml.rels', $relsXml);
        }

        foreach ($mediaFiles as $archivePath => $binary) {
            $zip->addFromString($archivePath, $binary);
        }

        $zip->close();

        return $docxPath;
    }
}
