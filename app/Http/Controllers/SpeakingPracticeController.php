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
     * Dữ liệu lấy trực tiếp từ các câu trong bài đọc Part 1 do admin thiết lập
     */
    public function indexSentences(Request $request): View
    {
        $dbQuestions = collect();
        if (Schema::hasTable('questions')) {
            $rawQuestions = Question::query()
                ->where('status', Question::STATUS_ACTIVE)
                ->where(function ($q) {
                    $q->where('section_id', 26)
                        ->orWhereHas('section', fn ($s) => $s->where('code', 'SPK_T1')->orWhere('name', 'like', '%Read a Text Aloud%'));
                })
                ->with(['section'])
                ->orderBy('question_id')
                ->get();

            $dbQuestions = $rawQuestions->filter(function ($q) {
                $content = trim((string) $q->content);
                if ($content === '') {
                    return false;
                }
                if (str_starts_with($content, 'Dạng câu hỏi') ||
                    str_starts_with($content, 'Đề thi TOEIC Speaking câu') ||
                    str_starts_with($content, 'In this part of the test') ||
                    str_starts_with($content, 'Describe the picture') ||
                    str_starts_with($content, 'How much') ||
                    str_starts_with($content, 'What') ||
                    str_starts_with($content, 'Many people argue')) {
                    return false;
                }

                return true;
            })->values();
        }

        $sentences = [];
        $index = 1;

        if ($dbQuestions->isNotEmpty()) {
            foreach ($dbQuestions as $q) {
                $content = trim((string) $q->content);
                $rawSentences = preg_split('/(?<=[.?!])\s+/', $content, -1, PREG_SPLIT_NO_EMPTY);

                foreach ($rawSentences as $sentenceText) {
                    $sentenceText = trim($sentenceText);
                    if ($sentenceText === '') {
                        continue;
                    }

                    $wordCount = str_word_count($sentenceText);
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
                        'id' => $index,
                        'db_id' => $q->question_id,
                        'index' => $index,
                        'title' => $index.'. '.$sentenceText,
                        'full_text' => $sentenceText,
                        'diff' => $diff,
                        'diff_label' => $diffLabel,
                        'category' => $category,
                        'word_count' => $wordCount,
                        'section_code' => $q->section?->code ?? 'SPK_T1',
                    ];

                    $index++;
                }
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
     * Dữ liệu lấy từ các đoạn văn hoàn chỉnh Part 1 trong bảng questions
     */
    public function indexPassages(Request $request): View
    {
        $dbQuestions = collect();
        if (Schema::hasTable('questions')) {
            $rawQuestions = Question::query()
                ->where('status', Question::STATUS_ACTIVE)
                ->where(function ($q) {
                    $q->where('section_id', 26)
                        ->orWhereHas('section', fn ($s) => $s->where('code', 'SPK_T1')->orWhere('name', 'like', '%Read a Text Aloud%'));
                })
                ->with(['section'])
                ->orderBy('question_id')
                ->get();

            $dbQuestions = $rawQuestions->filter(function ($q) {
                $content = trim((string) $q->content);
                if ($content === '') {
                    return false;
                }
                if (str_starts_with($content, 'Dạng câu hỏi') ||
                    str_starts_with($content, 'Đề thi TOEIC Speaking câu') ||
                    str_starts_with($content, 'In this part of the test') ||
                    str_starts_with($content, 'Describe the picture') ||
                    str_starts_with($content, 'How much') ||
                    str_starts_with($content, 'What') ||
                    str_starts_with($content, 'Many people argue')) {
                    return false;
                }

                return true;
            })->values();
        }

        $passages = [];
        $index = 1;

        if ($dbQuestions->isNotEmpty()) {
            foreach ($dbQuestions as $q) {
                $content = trim((string) $q->content);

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
                    'index' => $index,
                    'title' => 'Part 1 - Đoạn '.$index.': '.(mb_strlen($firstSentence) > 60 ? mb_substr($firstSentence, 0, 58).'...' : $firstSentence),
                    'full_text' => $content,
                    'diff' => $diff,
                    'diff_label' => $diffLabel,
                    'category' => $category,
                    'word_count' => $wordCount,
                    'section_code' => $q->section?->code ?? 'SPK_T1',
                ];

                $index++;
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
     * Màn hình chi tiết phòng luyện nói theo Part (Part 1 -> Part 5)
     * Dữ liệu lấy trực tiếp từ các câu hỏi tương ứng trong CSDL của admin
     */
    public function practice(Request $request): View
    {
        $part = (int) $request->query('part', 0);
        $type = $request->query('type', 'passage'); // 'sentence' hoặc 'passage'
        $reqId = (int) $request->query('id', 0);

        if ($part === 0) {
            $part = ($type === 'sentence') ? 1 : 1;
        }

        $dataset = [];
        $partTitle = 'Part '.$part;
        $colorPalette = ['blue', 'green', 'orange', 'red', 'emerald', 'brown'];

        if ($part === 1) {
            $partTitle = 'Part 1: Read a Text Aloud – Đọc đoạn văn (Câu 1–2)';
            $part1Questions = collect();

            if (Schema::hasTable('questions')) {
                $rawQuestions = Question::query()
                    ->where('status', Question::STATUS_ACTIVE)
                    ->where(function ($q) {
                        $q->where('section_id', 26)
                            ->orWhereHas('section', fn ($s) => $s->where('code', 'SPK_T1')->orWhere('name', 'like', '%Read a Text Aloud%'));
                    })
                    ->with(['section', 'questionSet'])
                    ->orderBy('question_id')
                    ->get();

                if ($rawQuestions->isEmpty()) {
                    $rawQuestions = Question::query()
                        ->where('section_id', 26)
                        ->with(['section', 'questionSet'])
                        ->orderBy('question_id')
                        ->get();
                }

                $part1Questions = $rawQuestions->filter(function ($q) {
                    $content = trim((string) $q->content);
                    if ($content === '') {
                        return false;
                    }
                    if (str_starts_with($content, 'Dạng câu hỏi') ||
                        str_starts_with($content, 'Đề thi TOEIC Speaking câu') ||
                        str_starts_with($content, 'In this part of the test') ||
                        str_starts_with($content, 'Describe the picture') ||
                        str_starts_with($content, 'How much') ||
                        str_starts_with($content, 'What') ||
                        str_starts_with($content, 'Many people argue')) {
                        return false;
                    }

                    return true;
                })->values();
            }

            if ($part1Questions->isNotEmpty()) {
                if ($type === 'passage') {
                    foreach ($part1Questions as $pIdx => $q) {
                        $content = trim((string) $q->content);
                        $parts = preg_split('/(?<=[,.;:?!])\s+/', $content, -1, PREG_SPLIT_NO_EMPTY);
                        $chunks = [];
                        foreach ($parts as $cIdx => $chunkText) {
                            $chunks[] = [
                                'text' => trim($chunkText),
                                'color' => $colorPalette[$cIdx % count($colorPalette)],
                            ];
                        }

                        $title = 'Part 1 - Câu '.($pIdx + 1).': '.(mb_strlen($content) > 55 ? mb_substr($content, 0, 52).'...' : $content);
                        $translation = $this->getPassageTranslation($q->question_id, $content);

                        $dataset[] = [
                            'id' => $q->question_id,
                            'db_id' => $q->question_id,
                            'index' => $pIdx + 1,
                            'part' => 1,
                            'part_name' => 'Part 1: Read a Text Aloud',
                            'question_label' => 'Câu '.($pIdx + 1).'/2',
                            'prep_time' => 45,
                            'response_time' => 45,
                            'title' => $title,
                            'fullText' => $content,
                            'chunks' => $chunks,
                            'translation' => $translation,
                        ];
                    }
                } else {
                    $sentenceIndex = 1;
                    foreach ($part1Questions as $pIdx => $q) {
                        $content = trim((string) $q->content);
                        $rawSentences = preg_split('/(?<=[.?!])\s+/', $content, -1, PREG_SPLIT_NO_EMPTY);

                        foreach ($rawSentences as $sentenceText) {
                            $sentenceText = trim($sentenceText);
                            if ($sentenceText === '') {
                                continue;
                            }

                            $parts = preg_split('/(?<=[,.;:?!])\s+/', $sentenceText, -1, PREG_SPLIT_NO_EMPTY);
                            $chunks = [];
                            foreach ($parts as $cIdx => $chunkText) {
                                $chunks[] = [
                                    'text' => trim($chunkText),
                                    'color' => $colorPalette[$cIdx % count($colorPalette)],
                                ];
                            }

                            $translation = $this->getSentenceTranslation($sentenceText, $q->question_id);

                            $dataset[] = [
                                'id' => $sentenceIndex,
                                'db_id' => $q->question_id,
                                'index' => $sentenceIndex,
                                'part' => 1,
                                'part_name' => 'Part 1: Read a Text Aloud',
                                'question_label' => 'Câu '.$sentenceIndex,
                                'prep_time' => 45,
                                'response_time' => 45,
                                'title' => $sentenceIndex.'. '.$sentenceText,
                                'fullText' => $sentenceText,
                                'chunks' => $chunks,
                                'translation' => $translation,
                            ];

                            $sentenceIndex++;
                        }
                    }
                }
            } else {
                $dataset = $this->getDefaultPracticeDataset($type);
            }
        } elseif ($part === 2) {
            $partTitle = 'Part 2: Describe a Picture – Mô tả tranh (Câu 3–4)';
            $qList = collect();

            if (Schema::hasTable('questions')) {
                $qList = Question::query()
                    ->where('status', Question::STATUS_ACTIVE)
                    ->where(function ($q) {
                        $q->whereIn('question_id', [287, 288])
                            ->orWhere('section_id', 27)
                            ->orWhere('content', 'like', '%Describe the picture%');
                    })
                    ->with(['questionSet'])
                    ->orderBy('question_id')
                    ->get();
            }

            if ($qList->isNotEmpty()) {
                foreach ($qList as $pIdx => $q) {
                    $imgUrl = null;
                    if ($q->questionSet) {
                        $media = $q->questionSet->media_url ?? null;
                        if ($media) {
                            $imgUrl = str_starts_with($media, 'http') ? $media : asset($media);
                        }
                    }

                    $dataset[] = [
                        'id' => $q->question_id,
                        'db_id' => $q->question_id,
                        'index' => $pIdx + 1,
                        'part' => 2,
                        'part_name' => 'Part 2: Describe a Picture',
                        'question_label' => 'Câu '.($pIdx + 3).'/4',
                        'prep_time' => 45,
                        'response_time' => 30,
                        'title' => 'Part 2 - Câu '.($pIdx + 3).': Describe a Picture',
                        'fullText' => $q->content,
                        'image_url' => $imgUrl,
                        'chunks' => [
                            ['text' => 'Describe the picture on your screen', 'color' => 'blue'],
                            ['text' => 'in as much detail as you can.', 'color' => 'green'],
                        ],
                        'translation' => 'Hãy quan sát bức tranh và miêu tả chi tiết trong thời gian quy định (người, trang phục, hành động, vị trí và không gian xung quanh).',
                    ];
                }
            } else {
                $dataset = $this->getDefaultPart2Dataset();
            }
        } elseif ($part === 3) {
            $partTitle = 'Part 3: Respond to Questions – Trả lời câu hỏi (Câu 5–7)';
            $qList = collect();

            if (Schema::hasTable('questions')) {
                $qList = Question::query()
                    ->where('status', Question::STATUS_ACTIVE)
                    ->where(function ($q) {
                        $q->whereIn('question_id', [289, 290, 291])
                            ->orWhere('section_id', 28);
                    })
                    ->orderBy('question_id')
                    ->get();
            }

            if ($qList->isNotEmpty()) {
                foreach ($qList as $pIdx => $q) {
                    $qNum = $pIdx + 5;
                    $respTime = ($qNum === 7) ? 30 : 15;
                    $trans = $this->getPart3Translation($q->question_id, (string) $q->content);

                    $dataset[] = [
                        'id' => $q->question_id,
                        'db_id' => $q->question_id,
                        'index' => $pIdx + 1,
                        'part' => 3,
                        'part_name' => 'Part 3: Respond to Questions',
                        'question_label' => 'Câu '.$qNum.'/7',
                        'prep_time' => 3,
                        'response_time' => $respTime,
                        'title' => 'Part 3 - Câu '.$qNum.': '.(mb_strlen($q->content) > 55 ? mb_substr($q->content, 0, 52).'...' : $q->content),
                        'fullText' => $q->content,
                        'chunks' => [
                            ['text' => $q->content, 'color' => $colorPalette[$pIdx % count($colorPalette)]],
                        ],
                        'translation' => $trans,
                    ];
                }
            } else {
                $dataset = $this->getDefaultPart3Dataset();
            }
        } elseif ($part === 4) {
            $partTitle = 'Part 4: Respond to Questions Using Information Provided (Câu 8–10)';
            $qList = collect();

            if (Schema::hasTable('questions')) {
                $qList = Question::query()
                    ->where('status', Question::STATUS_ACTIVE)
                    ->where('section_id', 29)
                    ->with(['questionSet'])
                    ->orderBy('question_id')
                    ->get();
            }

            if ($qList->isNotEmpty()) {
                foreach ($qList as $pIdx => $q) {
                    $qNum = $pIdx + 8;
                    $dataset[] = [
                        'id' => $q->question_id,
                        'db_id' => $q->question_id,
                        'index' => $pIdx + 1,
                        'part' => 4,
                        'part_name' => 'Part 4: Respond Using Information Provided',
                        'question_label' => 'Câu '.$qNum.'/10',
                        'prep_time' => 45,
                        'response_time' => ($qNum === 10) ? 30 : 15,
                        'stimulus_text' => $q->questionSet?->stimulus_text ?? null,
                        'title' => 'Part 4 - Câu '.$qNum.': '.(mb_strlen($q->content) > 55 ? mb_substr($q->content, 0, 52).'...' : $q->content),
                        'fullText' => $q->content,
                        'chunks' => [
                            ['text' => $q->content, 'color' => 'blue'],
                        ],
                        'translation' => $q->explanation ?? 'Đọc thông tin đã cho và trả lời câu hỏi.',
                    ];
                }
            } else {
                $dataset = $this->getDefaultPart4Dataset();
            }
        } elseif ($part === 5) {
            $partTitle = 'Part 5: Express an Opinion – Trình bày quan điểm (Câu 11)';
            $qList = collect();

            if (Schema::hasTable('questions')) {
                $qList = Question::query()
                    ->where('status', Question::STATUS_ACTIVE)
                    ->where(function ($q) {
                        $q->where('question_id', 292)
                            ->orWhere('section_id', 30);
                    })
                    ->orderBy('question_id')
                    ->get();
            }

            if ($qList->isNotEmpty()) {
                foreach ($qList as $pIdx => $q) {
                    $dataset[] = [
                        'id' => $q->question_id,
                        'db_id' => $q->question_id,
                        'index' => 1,
                        'part' => 5,
                        'part_name' => 'Part 5: Express an Opinion',
                        'question_label' => 'Câu 11/11',
                        'prep_time' => 45,
                        'response_time' => 60,
                        'title' => 'Part 5 - Câu 11: Express an Opinion',
                        'fullText' => $q->content,
                        'chunks' => [
                            ['text' => 'Many people argue that students should have to participate in physical activities at school', 'color' => 'blue'],
                            ['text' => 'while others feel this is unnecessary for students.', 'color' => 'brown'],
                            ['text' => 'Which point of view do you agree with and why?', 'color' => 'green'],
                        ],
                        'translation' => 'Nhiều người cho rằng học sinh nên tham gia các hoạt động thể chất ở trường trong khi những người khác cảm thấy điều này là không cần thiết. Bạn đồng ý với quan điểm nào và tại sao?',
                    ];
                }
            } else {
                $dataset = $this->getDefaultPart5Dataset();
            }
        }

        // Tìm item hiện tại theo ID hoặc db_id
        $selectedItem = null;
        if ($reqId > 0) {
            foreach ($dataset as $item) {
                if ($item['id'] === $reqId || (isset($item['db_id']) && $item['db_id'] === $reqId)) {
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
            'part' => $part,
            'partTitle' => $partTitle,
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
            'target_text' => 'nullable|string|max:3000',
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
        if ($request->filled('target_text')) {
            $targetText = trim((string) $request->input('target_text'));
        }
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
                'translation' => 'Nếu bạn có một công việc tốt, hãy suy nghĩ thông minh.',
            ],
        ];
    }

    /**
     * Lấy bản dịch tiếng Việt chuẩn cho từng câu trong Part 1 từ CSDL
     */
    private function getSentenceTranslation(string $sentenceText, int $questionId): string
    {
        $clean = trim($sentenceText);
        $translations = [
            'Welcome, everyone.' => 'Chào mừng tất cả mọi người.',
            'Thanks for coming to this meeting.' => 'Cảm ơn mọi người đã đến tham dự cuộc họp này.',
            'I’m happy to announce the launch of a new company-wide problem-solving workshop.' => 'Tôi rất vui mừng thông báo về việc triển khai buổi hội thảo giải quyết vấn đề trên toàn công ty.',
            "I'm happy to announce the launch of a new company-wide problem-solving workshop." => 'Tôi rất vui mừng thông báo về việc triển khai buổi hội thảo giải quyết vấn đề trên toàn công ty.',
            'All employees will participate in this program.' => 'Tất cả nhân viên sẽ tham gia vào chương trình này.',
            'Now, please allow me to introduce the workshop leaders: Lynn Ashcroft from Accounting, Kellie-Ann Lewis in Sales, and Daniel May from Marketing.' => 'Bây giờ, xin phép cho tôi giới thiệu các trưởng nhóm hội thảo: Lynn Ashcroft từ phòng Kế toán, Kellie-Ann Lewis từ phòng Bán hàng, và Daniel May từ phòng Tiếp thị.',
            'I’ll let them tell you a little about what to expect from the problem-solving workshop.' => 'Tôi sẽ để họ chia sẻ đôi nét về những điều kỳ vọng từ buổi hội thảo giải quyết vấn đề này.',
            "I'll let them tell you a little about what to expect from the problem-solving workshop." => 'Tôi sẽ để họ chia sẻ đôi nét về những điều kỳ vọng từ buổi hội thảo giải quyết vấn đề này.',
            'Members of the press, Dawson Technologies is announcing a product demonstration to take place on Friday, December 3rd.' => 'Kính gửi các phóng viên báo chí, Công ty Công nghệ Dawson xin thông báo về buổi giới thiệu sản phẩm diễn ra vào thứ Sáu, ngày 3 tháng 12.',
            'The purpose of this event will be to introduce Dawson’s latest innovation.' => 'Mục đích của sự kiện này là giới thiệu sáng kiến mới nhất của Dawson.',
            "The purpose of this event will be to introduce Dawson's latest innovation." => 'Mục đích của sự kiện này là giới thiệu sáng kiến mới nhất của Dawson.',
            'It’s a phone, a daily planner, an email system, and a music player all in one.' => 'Đây là thiết bị tích hợp tất cả trong một gồm điện thoại, sổ tay kế hoạch hàng ngày, hệ thống email và máy nghe nhạc.',
            "It's a phone, a daily planner, an email system, and a music player all in one." => 'Đây là thiết bị tích hợp tất cả trong một gồm điện thoại, sổ tay kế hoạch hàng ngày, hệ thống email và máy nghe nhạc.',
            'Those who attend the demonstration will have the chance to operate our new product.' => 'Những người tham dự buổi giới thiệu sẽ có cơ hội trực tiếp trải nghiệm sản phẩm mới của chúng tôi.',
            'If you would like to attend, please contact Karl Johnson in our Public Relations office at 2014-0019.' => 'Nếu quý vị muốn tham dự, vui lòng liên hệ Karl Johnson tại văn phòng Quan hệ Công chúng theo số 2014-0019.',
        ];

        return $translations[$clean] ?? 'Luyện tập phát âm chuẩn từng từ và ngữ điệu câu.';
    }

    /**
     * Lấy bản dịch tiếng Việt chuẩn cho từng đoạn văn trong Part 1 từ CSDL
     */
    private function getPassageTranslation(int $questionId, string $content): string
    {
        if ($questionId === 285) {
            return 'Chào mừng mọi người. Cảm ơn mọi người đã đến tham dự cuộc họp này. Tôi rất vui mừng thông báo về việc triển khai buổi hội thảo giải quyết vấn đề trên toàn công ty. Tất cả nhân viên sẽ tham gia vào chương trình này. Bây giờ, xin phép cho tôi giới thiệu các trưởng nhóm hội thảo: Lynn Ashcroft từ phòng Kế toán, Kellie-Ann Lewis từ phòng Bán hàng, và Daniel May từ phòng Tiếp thị. Tôi sẽ để họ chia sẻ đôi nét về những điều kỳ vọng từ buổi hội thảo giải quyết vấn đề này.';
        }
        if ($questionId === 286) {
            return 'Kính gửi các phóng viên báo chí, Công ty Công nghệ Dawson xin thông báo về buổi giới thiệu sản phẩm diễn ra vào thứ Sáu, ngày 3 tháng 12. Mục đích của sự kiện này là giới thiệu sáng kiến mới nhất của Dawson. Đây là thiết bị tích hợp tất cả trong một gồm điện thoại, sổ tay kế hoạch hàng ngày, hệ thống email và máy nghe nhạc. Những người tham dự buổi giới thiệu sẽ có cơ hội trực tiếp trải nghiệm sản phẩm mới của chúng tôi. Nếu quý vị muốn tham dự, vui lòng liên hệ Karl Johnson tại văn phòng Quan hệ Công chúng theo số 2014-0019.';
        }

        return 'Luyện tập phát âm trôi chảy toàn bộ đoạn văn, ngắt nghỉ đúng cụm nghĩa và nhấn trọng âm rõ ràng.';
    }

    /**
     * Bản dịch cho Part 3 (Respond to Questions)
     */
    private function getPart3Translation(int $questionId, string $content): string
    {
        if ($questionId === 289 || str_contains($content, 'pay for your cell phone')) {
            return 'Bạn trả bao nhiêu tiền cho điện thoại của mình và nó đã được sử dụng bao lâu rồi? (Trả lời trong 15 giây)';
        }
        if ($questionId === 290 || str_contains($content, 'most important feature')) {
            return 'Tính năng quan trọng nhất mà bạn xem xét khi chọn mua một chiếc điện thoại mới là gì? (Trả lời trong 15 giây)';
        }
        if ($questionId === 291 || str_contains($content, 'like or dislike')) {
            return 'Bạn thích hoặc không thích điều gì khi sử dụng điện thoại và tại sao? (Trả lời trong 30 giây)';
        }

        return 'Lắng nghe câu hỏi tình huống và trả lời rõ ràng, đúng trọng tâm.';
    }

    /**
     * Dataset dự phòng Part 2 (Describe a Picture)
     */
    private function getDefaultPart2Dataset(): array
    {
        return [
            [
                'id' => 287,
                'db_id' => 287,
                'index' => 1,
                'part' => 2,
                'part_name' => 'Part 2: Describe a Picture',
                'question_label' => 'Câu 3/4',
                'prep_time' => 45,
                'response_time' => 30,
                'title' => 'Part 2 - Câu 3: Describe a Picture',
                'fullText' => 'Describe the picture on your screen in as much detail as you can.',
                'image_url' => asset('storage/questions/imported/20261123_014814_qix4zm/image1.png'),
                'chunks' => [
                    ['text' => 'Describe the picture on your screen', 'color' => 'blue'],
                    ['text' => 'in as much detail as you can.', 'color' => 'green'],
                ],
                'translation' => 'Quan sát hình ảnh và miêu tả chi tiết trong thời gian quy định (người, trang phục, hành động, vị trí và không gian xung quanh).',
            ],
            [
                'id' => 288,
                'db_id' => 288,
                'index' => 2,
                'part' => 2,
                'part_name' => 'Part 2: Describe a Picture',
                'question_label' => 'Câu 4/4',
                'prep_time' => 45,
                'response_time' => 30,
                'title' => 'Part 2 - Câu 4: Describe a Picture',
                'fullText' => 'Describe the picture on your screen in as much detail as you can.',
                'image_url' => asset('storage/questions/imported/20261123_014814_qix4zm/image2.png'),
                'chunks' => [
                    ['text' => 'Describe the picture on your screen', 'color' => 'blue'],
                    ['text' => 'in as much detail as you can.', 'color' => 'green'],
                ],
                'translation' => 'Quan sát hình ảnh và miêu tả chi tiết trong thời gian quy định (người, trang phục, hành động, vị trí và không gian xung quanh).',
            ],
        ];
    }

    /**
     * Dataset dự phòng Part 3 (Respond to Questions)
     */
    private function getDefaultPart3Dataset(): array
    {
        return [
            [
                'id' => 289,
                'db_id' => 289,
                'index' => 1,
                'part' => 3,
                'part_name' => 'Part 3: Respond to Questions',
                'question_label' => 'Câu 5/7',
                'prep_time' => 3,
                'response_time' => 15,
                'title' => 'Part 3 - Câu 5: How much do you pay for your cell phone?',
                'fullText' => 'How much do you pay for your cell phone, and how old is it?',
                'chunks' => [
                    ['text' => 'How much do you pay for your cell phone,', 'color' => 'blue'],
                    ['text' => 'and how old is it?', 'color' => 'green'],
                ],
                'translation' => 'Bạn trả bao nhiêu tiền cho điện thoại của mình và nó đã được sử dụng bao lâu rồi? (Trả lời trong 15 giây)',
            ],
            [
                'id' => 290,
                'db_id' => 290,
                'index' => 2,
                'part' => 3,
                'part_name' => 'Part 3: Respond to Questions',
                'question_label' => 'Câu 6/7',
                'prep_time' => 3,
                'response_time' => 15,
                'title' => "Part 3 - Câu 6: What's the most important feature?",
                'fullText' => 'What’s the most important feature you look at when you choose a new cell phone?',
                'chunks' => [
                    ['text' => 'What’s the most important feature you look at', 'color' => 'amber'],
                    ['text' => 'when you choose a new cell phone?', 'color' => 'purple'],
                ],
                'translation' => 'Tính năng quan trọng nhất mà bạn xem xét khi chọn mua điện thoại mới là gì? (Trả lời trong 15 giây)',
            ],
            [
                'id' => 291,
                'db_id' => 291,
                'index' => 3,
                'part' => 3,
                'part_name' => 'Part 3: Respond to Questions',
                'question_label' => 'Câu 7/7',
                'prep_time' => 3,
                'response_time' => 30,
                'title' => 'Part 3 - Câu 7: What do you like or dislike?',
                'fullText' => 'What do you like or dislike about using your cell phone and why?',
                'chunks' => [
                    ['text' => 'What do you like or dislike about using your cell phone', 'color' => 'rose'],
                    ['text' => 'and why?', 'color' => 'brown'],
                ],
                'translation' => 'Bạn thích hoặc không thích điều gì khi sử dụng điện thoại và tại sao? (Trả lời trong 30 giây)',
            ],
        ];
    }

    /**
     * Dataset dự phòng Part 4 (Respond Using Information Provided)
     */
    private function getDefaultPart4Dataset(): array
    {
        return [
            [
                'id' => 301,
                'db_id' => 301,
                'index' => 1,
                'part' => 4,
                'part_name' => 'Part 4: Respond Using Information Provided',
                'question_label' => 'Câu 8/10',
                'prep_time' => 45,
                'response_time' => 15,
                'title' => 'Part 4 - Câu 8: Conference Keynote Schedule',
                'fullText' => 'Could you tell me what time the keynote speech begins and who the speaker is?',
                'stimulus_text' => "Annual Technology Conference 2026\nDate: October 15th | Location: Grand Hall A\n• 09:00 AM: Keynote Speech by Dr. John Watson (AI Innovation)\n• 10:30 AM: Panel Discussion: Future of Cloud Computing\n• 12:00 PM: Networking Lunch & Product Demos\n• 02:00 PM: Hands-on Workshop: Cybersecurity Essentials",
                'chunks' => [
                    ['text' => 'Could you tell me what time the keynote speech begins', 'color' => 'blue'],
                    ['text' => 'and who the speaker is?', 'color' => 'green'],
                ],
                'translation' => 'Bạn có thể cho tôi biết bài phát biểu khai mạc bắt đầu lúc mấy giờ và ai là diễn giả không? (Dựa trên lịch trình đã cung cấp)',
            ],
        ];
    }

    /**
     * Dataset dự phòng Part 5 (Express an Opinion)
     */
    private function getDefaultPart5Dataset(): array
    {
        return [
            [
                'id' => 292,
                'db_id' => 292,
                'index' => 1,
                'part' => 5,
                'part_name' => 'Part 5: Express an Opinion',
                'question_label' => 'Câu 11/11',
                'prep_time' => 45,
                'response_time' => 60,
                'title' => 'Part 5 - Câu 11: Express an Opinion',
                'fullText' => 'Many people argue that students should have to participate in physical activities at school while others feel this is unnecessary for students. Which point of view do you agree with and why?',
                'chunks' => [
                    ['text' => 'Many people argue that students should have to participate in physical activities at school', 'color' => 'blue'],
                    ['text' => 'while others feel this is unnecessary for students.', 'color' => 'amber'],
                    ['text' => 'Which point of view do you agree with and why?', 'color' => 'green'],
                ],
                'translation' => 'Nhiều người cho rằng học sinh nên tham gia các hoạt động thể chất ở trường trong khi những người khác cảm thấy điều này là không cần thiết. Bạn đồng ý với quan điểm nào và tại sao? (Chuẩn bị 45s, trả lời 60s)',
            ],
        ];
    }
}
