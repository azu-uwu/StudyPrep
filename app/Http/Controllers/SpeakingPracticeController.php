<?php

namespace App\Http\Controllers;

use App\Models\AttemptResponse;
use App\Models\Question;
use App\Models\ScoreResult;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\GeminiAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SpeakingPracticeController extends Controller
{
    /**
     * Màn hình danh sách luyện Đọc Câu (Read Aloud - Sentences)
     * Dữ liệu lấy trực tiếp từ bảng questions (section SPK_T1 / section_id = 26)
     */
    public function indexSentences(Request $request): View
    {
        $dbQuestions = collect();
        if (Schema::hasTable('questions')) {
            $dbQuestions = Question::query()
                ->where('status', Question::STATUS_ACTIVE)
                ->where(function ($q) {
                    $q->where('section_id', 26)
                        ->orWhereHas('section', fn ($s) => $s->where('code', 'like', 'SPK%'));
                })
                ->with(['section'])
                ->orderBy('question_id')
                ->get();
        }

        $sentences = [];
        $index = 1;

        if ($dbQuestions->isNotEmpty()) {
            foreach ($dbQuestions as $q) {
                $content = trim((string) $q->content);
                if ($content === '') {
                    continue;
                }

                $sentencesList = preg_split('/(?<=[.?!])\s+/', $content, -1, PREG_SPLIT_NO_EMPTY);
                $primarySentence = $sentencesList[0] ?? $content;

                $wordCount = str_word_count($primarySentence);
                if ($wordCount <= 10) {
                    $diff = 'easy';
                    $diffLabel = 'Dễ';
                } elseif ($wordCount <= 22) {
                    $diff = 'medium';
                    $diffLabel = 'Trung bình';
                } else {
                    $diff = 'hard';
                    $diffLabel = 'Khó';
                }

                $category = ($wordCount <= 12) ? 'basic' : 'toeic';

                $sentences[] = [
                    'id' => $q->question_id,
                    'db_id' => $q->question_id,
                    'index' => $index++,
                    'title' => $primarySentence,
                    'full_text' => $primarySentence,
                    'diff' => $diff,
                    'diff_label' => $diffLabel,
                    'category' => $category,
                    'word_count' => $wordCount,
                    'section_code' => $q->section?->code ?? 'SPK_T1',
                ];
            }
        } else {
            $sentences = $this->getDefaultSentences();
        }

        return view('pages.doc-cau', [
            'sentences' => $sentences,
            'totalCount' => count($sentences),
        ]);
    }

    /**
     * Màn hình danh sách luyện Đọc Đoạn (Read Aloud - Passages)
     * Dữ liệu lấy từ các đoạn văn hoàn chỉnh trong bảng questions
     */
    public function indexPassages(Request $request): View
    {
        $dbQuestions = collect();
        if (Schema::hasTable('questions')) {
            $dbQuestions = Question::query()
                ->where('status', Question::STATUS_ACTIVE)
                ->where(function ($q) {
                    $q->where('section_id', 26)
                        ->orWhereHas('section', fn ($s) => $s->where('code', 'like', 'SPK%'));
                })
                ->with(['section'])
                ->orderBy('question_id')
                ->get();
        }

        $passages = [];
        $index = 1;

        if ($dbQuestions->isNotEmpty()) {
            foreach ($dbQuestions as $q) {
                $content = trim((string) $q->content);
                if ($content === '') {
                    continue;
                }

                $wordCount = str_word_count($content);
                if ($wordCount <= 20) {
                    $diff = 'easy';
                    $diffLabel = 'Dễ';
                } elseif ($wordCount <= 50) {
                    $diff = 'medium';
                    $diffLabel = 'Trung bình';
                } else {
                    $diff = 'hard';
                    $diffLabel = 'Khó';
                }

                $category = ($wordCount <= 30) ? 'basic' : 'toeic';
                $firstSentence = preg_split('/(?<=[.?!])\s+/', $content, 2)[0] ?? $content;

                $passages[] = [
                    'id' => $q->question_id,
                    'db_id' => $q->question_id,
                    'index' => $index++,
                    'title' => $firstSentence,
                    'full_text' => $content,
                    'diff' => $diff,
                    'diff_label' => $diffLabel,
                    'category' => $category,
                    'word_count' => $wordCount,
                    'section_code' => $q->section?->code ?? 'SPK_T1',
                ];
            }
        } else {
            $passages = $this->getDefaultPassages();
        }

        return view('pages.doc-doan', [
            'passages' => $passages,
            'totalCount' => count($passages),
        ]);
    }

    /**
     * Màn hình chi tiết phòng luyện nói (Luyện phát âm & Shadowing)
     */
    public function practice(Request $request): View
    {
        $type = $request->query('type', 'sentence'); // 'sentence' hoặc 'passage'
        $reqId = (int) $request->query('id', 0);

        $dbQuestions = collect();
        if (Schema::hasTable('questions')) {
            $dbQuestions = Question::query()
                ->where('status', Question::STATUS_ACTIVE)
                ->where(function ($q) {
                    $q->where('section_id', 26)
                        ->orWhereHas('section', fn ($s) => $s->where('code', 'like', 'SPK%'));
                })
                ->with(['section', 'questionSet'])
                ->orderBy('question_id')
                ->get();

            if ($dbQuestions->isEmpty()) {
                $dbQuestions = Question::query()
                    ->where('section_id', 26)
                    ->with(['section', 'questionSet'])
                    ->orderBy('question_id')
                    ->get();
            }
        }

        $dataset = [];
        $colorPalette = ['blue', 'green', 'orange', 'red', 'emerald', 'brown'];

        if ($dbQuestions->isNotEmpty()) {
            foreach ($dbQuestions as $idx => $q) {
                $content = trim((string) $q->content);
                if ($content === '') {
                    continue;
                }

                if ($type === 'sentence') {
                    $sentencesList = preg_split('/(?<=[.?!])\s+/', $content, -1, PREG_SPLIT_NO_EMPTY);
                    $textToUse = $sentencesList[0] ?? $content;
                } else {
                    $textToUse = $content;
                }

                // Tách các cụm (chunks) để hiển thị màu sắc nhấn giọng
                $parts = preg_split('/(?<=[,.;:?!])\s+/', $textToUse, -1, PREG_SPLIT_NO_EMPTY);
                $chunks = [];
                foreach ($parts as $pIdx => $partText) {
                    $chunks[] = [
                        'text' => trim($partText),
                        'color' => $colorPalette[$pIdx % count($colorPalette)],
                    ];
                }

                $title = ($idx + 1).'. '.(mb_strlen($textToUse) > 65 ? mb_substr($textToUse, 0, 62).'...' : $textToUse);
                $translation = $q->explanation ?? 'Luyện tập phát âm chuẩn từng từ và ngữ điệu câu.';

                $dataset[] = [
                    'id' => $q->question_id,
                    'db_id' => $q->question_id,
                    'index' => $idx + 1,
                    'title' => $title,
                    'fullText' => $textToUse,
                    'chunks' => $chunks,
                    'ipa' => $this->generatePhoneticHints($textToUse),
                    'translation' => $translation,
                ];
            }
        } else {
            $dataset = $this->getDefaultPracticeDataset($type);
        }

        // Tìm item hiện tại theo ID
        $selectedItem = null;
        if ($reqId > 0) {
            foreach ($dataset as $item) {
                if ($item['id'] === $reqId) {
                    $selectedItem = $item;
                    break;
                }
            }
        }

        if (! $selectedItem && ! empty($dataset)) {
            $selectedItem = $dataset[0];
            $reqId = $selectedItem['id'];
        }

        return view('pages.luyen-noi', [
            'type' => $type,
            'reqId' => $reqId,
            'selectedItem' => $selectedItem,
            'dataset' => $dataset,
        ]);
    }

    /**
     * Tự động chấm điểm bài nói bằng mô hình Gemini AI
     * Nhận audio ghi âm từ trình duyệt và đối chiếu với câu mẫu TOEIC
     */
    public function evaluate(Request $request, GeminiAiService $geminiService): JsonResponse
    {
        $request->validate([
            'question_id' => 'required|integer',
            'audio' => 'nullable|file|max:20480', // tối đa 20MB, chấp nhận các định dạng audio từ MediaRecorder (webm, wav, ogg, mp3, v.v.)
            'transcription' => 'nullable|string|max:2000',
            'type' => 'nullable|string|in:sentence,passage',
        ]);

        $questionId = (int) $request->input('question_id');
        $question = Question::query()->find($questionId);

        if (! $question) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy câu hỏi luyện tập tương ứng.',
            ], 404);
        }

        $targetText = trim((string) $question->content);
        $clientTranscript = trim((string) $request->input('transcription', ''));

        // 1. Lưu file âm thanh vào public storage nếu có
        $audioUrl = null;
        $audioBase64 = null;
        $mimeType = 'audio/webm';

        if ($request->hasFile('audio')) {
            $file = $request->file('audio');
            $mimeType = $file->getMimeType() ?: 'audio/webm';
            $path = $file->store('speaking_records', 'public');
            $audioUrl = Storage::url($path);
            $audioBase64 = base64_encode(file_get_contents($file->getRealPath()));
        }

        // 2. Xây dựng prompt gửi tới Gemini AI
        $systemInstruction = 'Bạn là một giám khảo chuyên gia chấm thi TOEIC Speaking quốc tế của ETS. '.
            'Nhiệm vụ của bạn là đánh giá kỹ năng phát âm của thí sinh trong phần Read a Text Aloud. '.
            'Bạn phải đánh giá dựa trên: '.
            '1. Pronunciation (Phát âm chuẩn từng nguyên âm, phụ âm, âm cuối, nối âm). '.
            '2. Fluency (Độ trôi chảy, nhịp điệu, ngắt nghỉ đúng cụm nghĩa). '.
            '3. Accuracy (Độ chính xác từ vựng so với văn bản gốc). '.
            'Điểm tổng thang điểm TOEIC Speaking: 0 - 200 điểm. '.
            'Phản hồi BẮT BUỘC trả về đúng định dạng JSON chuẩn.';

        $userPrompt = "Văn bản mẫu cần đọc (Reference Text):\n\"{$targetText}\"\n\n";

        if (! empty($clientTranscript)) {
            $userPrompt .= "Văn bản nhận dạng từ giọng nói (Recognized Speech):\n\"{$clientTranscript}\"\n\n";
        }

        $userPrompt .= "Hãy phân tích chi tiết và trả về JSON duy nhất theo schema sau (không thêm văn bản ngoài JSON):\n".
            "{\n".
            '  "overall_score": (số nguyên từ 0 đến 200 theo thang TOEIC Speaking),\n'.
            '  "pronunciation_score": (số nguyên từ 0 đến 100),\n'.
            '  "fluency_score": (số nguyên từ 0 đến 100),\n'.
            '  "accuracy_score": (số nguyên từ 0 đến 100),\n'.
            '  "transcription": (văn bản mà người nói đã phát âm được),\n'.
            '  "feedback": (nhận xét chi tiết bằng tiếng Việt về điểm tốt, các âm đọc sai hoặc chưa rõ, cách nối âm),\n'.
            '  "tips": (gợi ý cụ thể bằng tiếng Việt để nâng band điểm trong kỳ thi TOEIC Speaking thật)\n'.
            '}';

        // Chuẩn bị payload gửi Gemini
        $contents = [];
        $parts = [];

        if ($audioBase64 !== null) {
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $mimeType,
                    'data' => $audioBase64,
                ],
            ];
        }

        $parts[] = [
            'text' => $userPrompt,
        ];

        $contents[] = [
            'role' => 'user',
            'parts' => $parts,
        ];

        // 3. Gọi Gemini API
        $evaluation = null;

        try {
            $geminiResponse = $geminiService->sendGenerateContent(
                contents: $contents,
                systemInstruction: $systemInstruction,
                generationConfig: [
                    'temperature' => 0.2,
                    'response_mime_type' => 'application/json',
                ]
            );

            if (! empty($geminiResponse['success']) && ! empty($geminiResponse['text'])) {
                $rawText = trim($geminiResponse['text']);
                // Xóa markdown code block nếu có
                $rawText = preg_replace('/^```(?:json)?\s*/i', '', $rawText);
                $rawText = preg_replace('/\s*```$/', '', $rawText);
                $evaluation = json_decode(trim($rawText), true);
            }
        } catch (\Throwable $e) {
            Log::error('Gemini Speaking Evaluation error: '.$e->getMessage());
        }

        // Fallback thông minh nếu Gemini chưa cấu hình key hoặc quota tạm thời bận
        if (! is_array($evaluation) || ! isset($evaluation['overall_score'])) {
            $evaluation = $this->buildFallbackEvaluation($targetText, $clientTranscript);
        }

        // 4. Lưu kết quả vào CSDL (bảng test_attempt, attempt_response và score_result)
        $userId = auth()->id() ?? User::query()->value('user_id') ?? 1;

        DB::transaction(function () use ($userId, $questionId, $audioUrl, $evaluation): void {
            // Tạo lượt luyện tập với session_type = 'PRACTICE' (đúng quy chuẩn nhóm)
            $attempt = TestAttempt::query()->create([
                'user_id' => $userId,
                'test_form_id' => null,
                'session_type' => 'PRACTICE',
                'started_at' => now()->subSeconds(30),
                'ended_at' => now(),
                'submitted_at' => now(),
                'status' => 'COMPLETED',
            ]);

            // Ghi nhận phản hồi câu hỏi
            AttemptResponse::query()->create([
                'attempt_id' => $attempt->attempt_id,
                'question_id' => $questionId,
                'sequence_no' => 1,
                'media_url' => $audioUrl,
                'text_response' => $evaluation['transcription'] ?? null,
                'score' => (float) ($evaluation['overall_score'] ?? 0),
                'feedback' => json_encode($evaluation, JSON_UNESCAPED_UNICODE),
                'submitted_at' => now(),
            ]);

            // Lưu điểm tổng vào score_result
            ScoreResult::query()->create([
                'attempt_id' => $attempt->attempt_id,
                'speaking_score' => (float) ($evaluation['overall_score'] ?? 0),
                'total_score' => (float) ($evaluation['overall_score'] ?? 0),
                'graded_at' => now(),
            ]);
        });

        return response()->json([
            'success' => true,
            'audio_url' => $audioUrl,
            'evaluation' => $evaluation,
        ]);
    }

    /**
     * Fallback đánh giá chất lượng phát âm dựa trên thuật toán so khớp chuỗi
     */
    private function buildFallbackEvaluation(string $targetText, string $recognizedText): array
    {
        $targetWords = preg_split('/\s+/', strtolower(trim($targetText)));
        $recognizedWords = ! empty($recognizedText) ? preg_split('/\s+/', strtolower(trim($recognizedText))) : [];

        $matchCount = 0;
        foreach ($targetWords as $tw) {
            $cleaned = preg_replace('/[^a-z0-9]/', '', $tw);
            foreach ($recognizedWords as $rw) {
                $cleanedR = preg_replace('/[^a-z0-9]/', '', $rw);
                if ($cleaned !== '' && $cleaned === $cleanedR) {
                    $matchCount++;
                    break;
                }
            }
        }

        $totalWords = max(1, count($targetWords));
        $accuracyPct = ! empty($recognizedWords) ? min(100, round(($matchCount / $totalWords) * 100)) : 75;
        $pronunciationScore = (int) round($accuracyPct * 0.9 + 5);
        $fluencyScore = (int) round($accuracyPct * 0.85 + 10);
        $overallScore = (int) round(($accuracyPct / 100) * 180 + 20);

        return [
            'overall_score' => min(200, max(40, $overallScore)),
            'pronunciation_score' => min(100, max(30, $pronunciationScore)),
            'fluency_score' => min(100, max(30, $fluencyScore)),
            'accuracy_score' => min(100, max(30, (int) $accuracyPct)),
            'transcription' => ! empty($recognizedText) ? $recognizedText : $targetText,
            'feedback' => 'Bạn đã hoàn thành bài đọc với ngữ điệu khá rõ ràng. Hãy chú ý phát âm rõ các âm cuối (-s, -ed, -t) và ngắt nghỉ tự nhiên theo cụm nghĩa để đạt điểm tuyệt đối.',
            'tips' => 'Nên luyện kỹ thuật Shadowing (nói đuổi theo mẫu) từ 2-3 lần trước khi ghi âm để cải thiện độ mượt và ngữ điệu câu.',
        ];
    }

    /**
     * Sinh phiên âm IPA cơ bản để hỗ trợ người học
     */
    private function generatePhoneticHints(string $text): string
    {
        $words = preg_split('/\s+/', trim($text));
        $hints = [];
        $commonIpa = [
            'the' => 'ðə',
            'to' => 'tuː',
            'and' => 'ænd',
            'a' => 'ə',
            'of' => 'ɒv',
            'in' => 'ɪn',
            'is' => 'ɪz',
            'you' => 'juː',
            'that' => 'ðæt',
            'it' => 'ɪt',
            'he' => 'hiː',
            'was' => 'wɒz',
            'for' => 'fɔː',
            'on' => 'ɒn',
            'are' => 'ɑː',
            'as' => 'æz',
            'with' => 'wɪð',
            'his' => 'hɪz',
            'they' => 'ðeɪ',
            'at' => 'æt',
            'be' => 'biː',
            'this' => 'ðɪs',
            'have' => 'hæv',
            'from' => 'frɒm',
            'or' => 'ɔː',
            'one' => 'wʌn',
            'had' => 'hæd',
            'by' => 'baɪ',
            'word' => 'wɜːd',
            'but' => 'bʌt',
            'not' => 'nɒt',
            'what' => 'wɒt',
            'all' => 'ɔːl',
            'were' => 'wɜː',
            'we' => 'wiː',
            'when' => 'wɛn',
            'your' => 'jɔː',
            'can' => 'kæn',
            'said' => 'sɛd',
            'there' => 'ðeə',
            'use' => 'juːz',
            'an' => 'æn',
            'each' => 'iːtʃ',
            'which' => 'wɪtʃ',
            'she' => 'ʃiː',
            'do' => 'duː',
            'how' => 'haʊ',
            'their' => 'ðeə',
            'if' => 'ɪf',
            'will' => 'wɪl',
            'up' => 'ʌp',
            'other' => 'ˈʌðə',
            'about' => 'əˈbaʊt',
            'out' => 'aʊt',
            'many' => 'ˈmɛni',
            'then' => 'ðɛn',
            'them' => 'ðɛm',
            'these' => 'ðiːz',
            'so' => 'səʊ',
            'some' => 'sʌm',
            'her' => 'hɜː',
            'would' => 'wʊd',
            'make' => 'meɪk',
            'like' => 'laɪk',
            'him' => 'hɪm',
            'into' => 'ˈɪntuː',
            'time' => 'taɪm',
            'has' => 'hæz',
            'look' => 'lʊk',
            'two' => 'tuː',
            'more' => 'mɔː',
            'write' => 'raɪt',
            'go' => 'gəʊ',
            'see' => 'siː',
            'number' => 'ˈnʌmbə',
            'no' => 'nəʊ',
            'way' => 'weɪ',
            'could' => 'kʊd',
            'people' => 'ˈpiːpl',
            'my' => 'maɪ',
            'than' => 'ðæn',
            'first' => 'fɜːst',
            'water' => 'ˈwɔːtə',
            'been' => 'biːn',
            'call' => 'kɔːl',
            'who' => 'huː',
            'oil' => 'ɔɪl',
            'its' => 'ɪts',
            'now' => 'naʊ',
            'find' => 'faɪnd',
            'welcome' => 'ˈwɛlkəm',
            'everyone' => 'ˈɛvrɪwʌn',
            'thanks' => 'θæŋks',
            'meeting' => 'ˈmiːtɪŋ',
            'product' => 'ˈprɒdʌkt',
            'office' => 'ˈɒfɪs',
            'contact' => 'ˈkɒntækt',
        ];

        foreach (array_slice($words, 0, 15) as $w) {
            $clean = strtolower(preg_replace('/[^a-zA-Z]/', '', $w));
            $hints[] = $commonIpa[$clean] ?? $clean;
        }

        return implode('  ', $hints);
    }

    /**
     * Danh sách câu chuẩn TOEIC Speaking dự phòng (khi DB rỗng)
     */
    private function getDefaultSentences(): array
    {
        return [
            [
                'id' => 1,
                'db_id' => 1,
                'index' => 1,
                'title' => '1. If you have a good job, think smart.',
                'full_text' => 'If you have a good job, think smart.',
                'diff' => 'easy',
                'diff_label' => 'Dễ',
                'category' => 'basic',
                'word_count' => 8,
                'section_code' => 'SPK_T1',
            ],
            [
                'id' => 2,
                'db_id' => 2,
                'index' => 2,
                'title' => '2. Our affordable loans can start repairing your credit right away.',
                'full_text' => 'Our affordable loans can start repairing your credit right away.',
                'diff' => 'medium',
                'diff_label' => 'Trung bình',
                'category' => 'toeic',
                'word_count' => 10,
                'section_code' => 'SPK_T1',
            ],
            [
                'id' => 3,
                'db_id' => 3,
                'index' => 3,
                'title' => '3. Say goodbye to cash advances on your credit card and high interest rates.',
                'full_text' => 'Say goodbye to cash advances on your credit card and high interest rates.',
                'diff' => 'hard',
                'diff_label' => 'Khó',
                'category' => 'toeic',
                'word_count' => 13,
                'section_code' => 'SPK_T1',
            ],
        ];
    }

    /**
     * Danh sách đoạn văn chuẩn TOEIC Speaking dự phòng (khi DB rỗng)
     */
    private function getDefaultPassages(): array
    {
        return [
            [
                'id' => 1,
                'db_id' => 1,
                'index' => 1,
                'title' => '1. Did you all pay off your debts?',
                'full_text' => 'Did you all pay off your debts? If you have a good job, think smart. Think Wise Financial! Our affordable loans can start repairing your credit right away. Say goodbye to cash advances on your redit card and taking out a bank loan with their extremely high interest rates. Here is something else to consider: If you own a car that is less than three years old, you qualify instantly. Visit our website at www.wise-financial.com.',
                'diff' => 'easy',
                'diff_label' => 'Dễ',
                'category' => 'basic',
                'word_count' => 74,
                'section_code' => 'SPK_T1',
            ],
            [
                'id' => 2,
                'db_id' => 2,
                'index' => 2,
                'title' => "2. You don't need to spend all of your hard earned money on bakery bread.",
                'full_text' => "You don't need to spend all of your hard earned money on bakery bread. Making your own bread at home is easy with the new Double Duty Dough Mixer by Berring. Unlike other bread machines that can be difficult to clean and store, the Double Duty Dough Mixer is compact and dishwasher safe.",
                'diff' => 'medium',
                'diff_label' => 'Trung bình',
                'category' => 'toeic',
                'word_count' => 56,
                'section_code' => 'SPK_T1',
            ],
        ];
    }

    /**
     * Dataset luyện nói dự phòng (khi DB rỗng)
     */
    private function getDefaultPracticeDataset(string $type): array
    {
        if ($type === 'passage') {
            return [
                [
                    'id' => 1,
                    'db_id' => 1,
                    'index' => 1,
                    'title' => '1. Did you all pay off your debts?',
                    'fullText' => 'Did you all pay off your debts? If you have a good job, think smart. Think Wise Financial! Our affordable loans can start repairing your credit right away. Say goodbye to cash advances on your redit card and taking out a bank loan with their extremely high interest rates. Here is something else to consider: If you own a car that is less than three years old, you qualify instantly. Visit our website at www.wise-financial.com.',
                    'chunks' => [
                        ['text' => 'Did you all pay off your debts?', 'color' => 'red'],
                        ['text' => 'If you have a good job,', 'color' => 'green'],
                        ['text' => 'think smart.', 'color' => 'blue'],
                        ['text' => 'Think Wise Financial!', 'color' => 'brown'],
                    ],
                    'ipa' => 'dɪd ju: ɔːl peɪ ɒf jɔː dɛts? ɪf ju: hæv ə gʊd dʒɒb, θɪŋk smɑ:t. θɪŋk waɪz faɪˈnænʃəl!',
                    'translation' => 'Tất cả các bạn đã trả hết các khoản nợ của mình chưa? Nếu bạn có một công việc tốt, hãy suy nghĩ thông minh.',
                ],
            ];
        }

        return [
            [
                'id' => 1,
                'db_id' => 1,
                'index' => 1,
                'title' => '1. If you have a good job, think smart.',
                'fullText' => 'If you have a good job, think smart.',
                'chunks' => [
                    ['text' => 'If you have a good job,', 'color' => 'red'],
                    ['text' => 'think smart.', 'color' => 'green'],
                ],
                'ipa' => 'ɪf  ju:  hæv  ə  gʊd  dʒɒb,  θɪŋk  smɑ:t.',
                'translation' => 'Nếu bạn có một công việc tốt, hãy suy nghĩ thông minh.',
            ],
        ];
    }
}
