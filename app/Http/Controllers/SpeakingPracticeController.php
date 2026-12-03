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
                    $imgUrl = $q->questionSet?->resolved_media_url;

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
            'part' => 'nullable|integer|min:1|max:5',
            'target_text' => 'nullable|string|max:3000',
            'duration_seconds' => 'nullable|numeric|min:0|max:300',
            'speech_seconds' => 'nullable|numeric|min:0|max:300',
            'peak_volume' => 'nullable|numeric|min:0|max:1',
            'has_speech' => 'nullable|boolean',
        ]);

        $questionId = (int) $request->input('question_id');
        $question = Question::query()->with(['section', 'questionSet'])->find($questionId);

        if (! $question) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy câu hỏi luyện tập tương ứng.',
            ], 404);
        }

        $part = (int) $request->input('part', 0);
        if ($part < 1 || $part > 5) {
            $secCode = strtoupper((string) ($question->section?->code ?? ''));
            $part = match ($secCode) {
                'SPK_T2' => 2,
                'SPK_T3' => 3,
                'SPK_T4' => 4,
                'SPK_T5' => 5,
                default => 1,
            };
        }

        $targetText = trim((string) $question->content);
        if ($request->filled('target_text')) {
            $targetText = trim((string) $request->input('target_text'));
        }
        $clientTranscript = trim((string) $request->input('transcription', ''));
        $durationSeconds = max(0.0, (float) $request->input('duration_seconds', 0));
        $speechSeconds = $request->has('speech_seconds') ? max(0.0, (float) $request->input('speech_seconds', 0)) : null;
        $peakVolume = $request->has('peak_volume') ? max(0.0, (float) $request->input('peak_volume', 0)) : null;
        $hasSpeechInput = $request->has('has_speech') ? filter_var($request->input('has_speech'), FILTER_VALIDATE_BOOLEAN) : null;

        // 1. Lưu file âm thanh vào public storage nếu có
        $audioUrl = null;
        $audioBase64 = null;
        $audioSizeBytes = 0;
        $mimeType = 'audio/webm';

        if ($request->hasFile('audio')) {
            $file = $request->file('audio');
            $mimeType = $file->getMimeType() ?: 'audio/webm';
            $audioSizeBytes = (int) $file->getSize();
            $path = $file->store('speaking_records', 'public');
            $audioUrl = Storage::url($path);
            $audioBase64 = base64_encode(file_get_contents($file->getRealPath()));
        }

        // Chốt chặn chống chấm điểm ảo khi bản ghi âm im lặng / không nói gì
        $isConfirmedSilence = $clientTranscript === '' && (
            $hasSpeechInput === false
            || ($speechSeconds !== null && $speechSeconds < 0.35)
            || ($peakVolume !== null && $peakVolume < 0.012)
            || ($audioBase64 === null && $clientTranscript === '')
        );

        $evaluation = null;

        if ($isConfirmedSilence) {
            $evaluation = $this->buildNoSpeechEvaluation($durationSeconds, $speechSeconds ?? 0.0, $peakVolume ?? 0.0);
        } else {
            // 2. Xây dựng prompt chuẩn ETS và nghiêm khắc theo từng Part gửi tới Gemini AI
            $partRubric = match ($part) {
                2 => 'Part 2 - Describe a Picture (Mô tả tranh): Đánh giá khả năng mô tả bối cảnh, người, hành động, vị trí đồ vật rõ ràng, đúng ngữ pháp và từ vựng phù hợp (KHÔNG yêu cầu đọc lại câu đề bài).',
                3 => 'Part 3 - Respond to Questions (Trả lời câu hỏi): Đánh giá khả năng trả lời trực tiếp, đúng trọng tâm câu hỏi, phát âm rõ và câu hoàn chỉnh.',
                4 => 'Part 4 - Respond to Questions Using Information Provided (Trả lời dựa vào thông tin cho sẵn): Đánh giá độ chính xác thông tin, khả năng diễn đạt rõ ràng và ngữ pháp.',
                5 => 'Part 5 - Express an Opinion (Trình bày quan điểm): Đánh giá lập luận rõ ràng, lý do/ví dụ thuyết phục, mạch lạc, từ vựng và phát âm.',
                default => 'Part 1 - Read a Text Aloud (Đọc to đoạn văn): Đối chiếu sát từng từ trong audio với văn bản gốc (Reference Text), chấm phát âm, trọng âm, âm cuối, ngữ điệu và độ chính xác từ vựng.',
            };

            $systemInstruction = 'Bạn là giám khảo chấm thi TOEIC Speaking quốc tế của ETS có tiêu chuẩn RẤT NGHIÊM KHẮC và KHÁCH QUAN. '.
                "Nhiệm vụ hiện tại: {$partRubric} ".
                'QUY TẮC CHỐNG CHẤM ĐIỂM ẢO (BẮT BUỘC TUÂN THỦ): '.
                '1. Nghe thật kỹ tệp âm thanh đính kèm. Nếu tệp âm thanh im lặng, chỉ có tiếng ồn nền, tiếng thở/tạp âm, không có tiếng người nói tiếng Anh rõ ràng, hoặc thí sinh nói dưới 2 từ có nghĩa -> BẮT BUỘC chấm overall_score = 0, pronunciation_score = 0, fluency_score = 0, accuracy_score = 0 và transcription = "". '.
                '2. TUYỆT ĐỐI KHÔNG tự bịa transcription từ đề mẫu khi thí sinh không đọc. Chỉ ghi đúng những gì thí sinh THỰC SỰ nói ra. '.
                '3. Nếu thí sinh đọc sai nhiều, bỏ sót nhiều từ, ngập ngừng dài hoặc nói tiếng Việt -> trừ điểm mạnh đúng thực tế. '.
                '4. Khung điểm TOEIC Speaking (0-200): 0 (im lặng/không nói tiếng Anh), 10-50 (rất yếu, nói vài từ rời rạc hoặc sai hầu hết), 55-95 (yếu/dưới trung bình), 100-135 (trung bình khá), 140-170 (tốt), 175-200 (rất xuất sắc gần như bản xứ). '.
                'Phản hồi BẮT BUỘC trả về duy nhất JSON hợp lệ theo schema.';

            $userPrompt = "Dạng bài: TOEIC Speaking Part {$part}\n";
            $userPrompt .= "Đề bài / Văn bản mẫu (Reference Prompt):\n\"{$targetText}\"\n\n";

            if ($question->questionSet?->stimulus_text) {
                $userPrompt .= "Thông tin đính kèm (Stimulus):\n\"".trim((string) $question->questionSet->stimulus_text)."\"\n\n";
            }

            if ($clientTranscript !== '') {
                $userPrompt .= "Bản nhận dạng giọng nói sơ bộ từ trình duyệt (tham khảo, hãy ưu tiên nghe trực tiếp file audio):\n\"{$clientTranscript}\"\n\n";
            }

            if ($durationSeconds > 0) {
                $userPrompt .= sprintf('Thời lượng bản ghi âm: %.1f giây', $durationSeconds);
                if ($speechSeconds !== null) {
                    $userPrompt .= sprintf(' (thời gian có tín hiệu giọng nói: %.1f giây)', $speechSeconds);
                }
                $userPrompt .= ".\n\n";
            }

            $userPrompt .= "Hãy phân tích nghiêm khắc dựa trên âm thanh thật và trả về JSON duy nhất (không thêm markdown hay văn bản ngoài JSON):\n".
                "{\n".
                '  "overall_score": (số nguyên từ 0 đến 200 theo thang TOEIC Speaking),\n'.
                '  "pronunciation_score": (số nguyên từ 0 đến 100),\n'.
                '  "fluency_score": (số nguyên từ 0 đến 100),\n'.
                '  "accuracy_score": (số nguyên từ 0 đến 100),\n'.
                '  "transcription": (ghi đúng nguyên văn những gì thí sinh thực sự nói; để chuỗi rỗng "" nếu im lặng hoặc không nghe thấy lời nói tiếng Anh),\n'.
                '  "feedback": (nhận xét chi tiết, thẳng thắn bằng tiếng Việt về điểm mạnh và lỗi sai cụ thể),\n'.
                '  "tips": (gợi ý cụ thể bằng tiếng Việt để cải thiện)\n'.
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

            // 3. Gọi Gemini API (chỉ khi đã cấu hình API key)
            if (! empty($geminiService->getApiKey())) {
                try {
                    $geminiResponse = $geminiService->sendGenerateContent(
                        contents: $contents,
                        systemInstruction: $systemInstruction,
                        generationConfig: [
                            'temperature' => 0.1,
                            'response_mime_type' => 'application/json',
                        ]
                    );

                    if (! empty($geminiResponse['success']) && ! empty($geminiResponse['text'])) {
                        $rawText = trim($geminiResponse['text']);
                        $rawText = preg_replace('/^```(?:json)?\s*/i', '', $rawText);
                        $rawText = preg_replace('/\s*```$/', '', $rawText);
                        $decoded = json_decode(trim($rawText), true);
                        if (is_array($decoded) && isset($decoded['overall_score'])) {
                            $evaluation = $this->sanitizeGeminiEvaluation($decoded);
                        }
                    }
                } catch (\Throwable $e) {
                    Log::error('Gemini Speaking Evaluation error: '.$e->getMessage());
                }
            }

            // Fallback nghiêm ngặt dựa trên dữ liệu giọng nói thực tế nếu Gemini chưa cấu hình key hoặc lỗi kết nối
            if (! is_array($evaluation) || ! isset($evaluation['overall_score'])) {
                $evaluation = $this->buildFallbackEvaluation(
                    targetText: $targetText,
                    recognizedText: $clientTranscript,
                    part: $part,
                    durationSeconds: $durationSeconds,
                    speechSeconds: $speechSeconds,
                    peakVolume: $peakVolume,
                    hasSpeech: $hasSpeechInput,
                    audioSizeBytes: $audioSizeBytes,
                );
            }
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
     * Trả kết quả 0 điểm minh bạch khi phát hiện bản ghi âm im lặng / không có lời nói.
     *
     * @return array<string, mixed>
     */
    private function buildNoSpeechEvaluation(float $durationSeconds, float $speechSeconds, float $peakVolume): array
    {
        return [
            'overall_score' => 0,
            'pronunciation_score' => 0,
            'fluency_score' => 0,
            'accuracy_score' => 0,
            'transcription' => '',
            'grading_mode' => 'silence_detected',
            'grading_mode_label' => 'Phát hiện không có giọng nói',
            'criteria_summary' => sprintf(
                'Thời lượng ghi âm: %.1fs • Thời gian có giọng nói: %.1fs • Không phát hiện từ tiếng Anh nào.',
                $durationSeconds,
                $speechSeconds
            ),
            'feedback' => 'Hệ thống không phát hiện giọng nói trong bản ghi âm (file im lặng hoặc âm lượng micro quá nhỏ). Vì không có nội dung nói để đánh giá, điểm số là 0/200.',
            'tips' => 'Hãy kiểm tra lại micro, cho phép trình duyệt dùng Microphone, đặt micro gần miệng và nói to, rõ ràng bằng tiếng Anh trong suốt quá trình ghi âm.',
        ];
    }

    /**
     * Chuẩn hóa và kiểm soát kết quả chấm điểm từ Gemini AI (chặn chấm ảo nếu transcription rỗng).
     *
     * @param  array<string, mixed>  $decoded
     * @return array<string, mixed>
     */
    private function sanitizeGeminiEvaluation(array $decoded): array
    {
        $transcription = trim((string) ($decoded['transcription'] ?? ''));
        $overall = max(0, min(200, (int) round((float) ($decoded['overall_score'] ?? 0))));
        $pron = max(0, min(100, (int) round((float) ($decoded['pronunciation_score'] ?? 0))));
        $flu = max(0, min(100, (int) round((float) ($decoded['fluency_score'] ?? 0))));
        $acc = max(0, min(100, (int) round((float) ($decoded['accuracy_score'] ?? 0))));

        // Chốt chặn: nếu AI không nghe ra từ nào thì không cho phép chấm điểm ảo
        if ($transcription === '') {
            $overall = 0;
            $pron = 0;
            $flu = 0;
            $acc = 0;
        }

        return [
            'overall_score' => $overall,
            'pronunciation_score' => $pron,
            'fluency_score' => $flu,
            'accuracy_score' => $acc,
            'transcription' => $transcription,
            'grading_mode' => 'gemini_ai',
            'grading_mode_label' => 'Chấm trực tiếp bằng Gemini AI',
            'criteria_summary' => 'Đánh giá trực tiếp từ âm thanh gốc theo 3 tiêu chí ETS: Phát âm (35%), Độ trôi chảy (30%), Độ chính xác nội dung (35%).',
            'feedback' => (string) ($decoded['feedback'] ?? 'Không có nhận xét chi tiết.'),
            'tips' => (string) ($decoded['tips'] ?? 'Hãy tiếp tục luyện phát âm rõ ràng và ngắt nghỉ đúng nhịp.'),
        ];
    }

    /**
     * Chuẩn hóa văn bản tiếng Anh thành danh sách từ sạch (a-z, 0-9).
     *
     * @return list<string>
     */
    private function tokenizeEnglishWords(string $text): array
    {
        $normalized = strtolower(trim($text));
        if ($normalized === '') {
            return [];
        }

        $cleaned = (string) preg_replace("/[^a-z0-9'\s]/", ' ', $normalized);
        $rawWords = preg_split('/\s+/', trim($cleaned), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $tokens = [];
        foreach ($rawWords as $w) {
            $w = trim($w, "'");
            if ($w !== '') {
                $tokens[] = $w;
            }
        }

        return $tokens;
    }

    /**
     * Tính độ dài dãy con chung dài nhất (LCS) giữa 2 mảng từ để đo độ chính xác theo đúng trật tự đọc.
     *
     * @param  list<string>  $targetWords
     * @param  list<string>  $spokenWords
     */
    private function longestCommonSubsequenceLength(array $targetWords, array $spokenWords): int
    {
        $m = count($targetWords);
        $n = count($spokenWords);
        if ($m === 0 || $n === 0) {
            return 0;
        }

        $prev = array_fill(0, $n + 1, 0);
        for ($i = 1; $i <= $m; $i++) {
            $curr = array_fill(0, $n + 1, 0);
            for ($j = 1; $j <= $n; $j++) {
                if ($targetWords[$i - 1] === $spokenWords[$j - 1]) {
                    $curr[$j] = $prev[$j - 1] + 1;
                } else {
                    $curr[$j] = max($prev[$j], $curr[$j - 1]);
                }
            }
            $prev = $curr;
        }

        return $prev[$n];
    }

    /**
     * Đánh giá dự phòng nghiêm ngặt (khi chưa cấu hình GEMINI_API_KEY):
     * - KHÔNG chấm điểm ảo khi không có lời nói / không nhận diện được tiếng Anh.
     * - Part 1: so khớp đúng thứ tự từ (LCS + Precision/Recall) và tốc độ nói (WPM).
     * - Part 2-5: đánh giá theo lượng từ vựng tiếng Anh thực nói, độ đa dạng từ, thời lượng nói và WPM.
     *
     * @return array<string, mixed>
     */
    private function buildFallbackEvaluation(
        string $targetText,
        string $recognizedText,
        int $part = 1,
        float $durationSeconds = 0.0,
        ?float $speechSeconds = null,
        ?float $peakVolume = null,
        ?bool $hasSpeech = null,
        int $audioSizeBytes = 0
    ): array {
        $targetWords = $this->tokenizeEnglishWords($targetText);
        $spokenWords = $this->tokenizeEnglishWords($recognizedText);

        // Nếu không nhận diện được bất kỳ từ tiếng Anh nào -> KHÔNG BAO GIỜ chấm ảo 75% hay 155 điểm
        if (empty($spokenWords)) {
            $hasRealAudioSignal = ($hasSpeech === true)
                || ($speechSeconds !== null && $speechSeconds >= 0.5)
                || ($peakVolume !== null && $peakVolume >= 0.02);

            if (! $hasRealAudioSignal) {
                return $this->buildNoSpeechEvaluation($durationSeconds, $speechSeconds ?? 0.0, $peakVolume ?? 0.0);
            }

            return [
                'overall_score' => 0,
                'pronunciation_score' => 0,
                'fluency_score' => 0,
                'accuracy_score' => 0,
                'transcription' => '',
                'grading_mode' => 'local_unrecognized',
                'grading_mode_label' => 'Chưa nhận diện được lời nói tiếng Anh (chưa cấu hình GEMINI_API_KEY)',
                'criteria_summary' => sprintf(
                    'Có tín hiệu âm thanh (%.1fs) nhưng không nhận diện được từ tiếng Anh rõ ràng nào (0 từ).',
                    $speechSeconds ?? $durationSeconds
                ),
                'feedback' => 'Hệ thống ghi nhận có âm thanh nhưng không nhận diện được từ tiếng Anh rõ ràng nào (có thể bạn nói chưa rõ, nói tiếng Việt, nhiều tạp âm, hoặc trình duyệt chưa bật nhận diện giọng nói en-US). Điểm số tạm thời là 0/200 để tránh chấm ảo.',
                'tips' => 'Hãy dùng Chrome/Edge, nói to và phát âm rõ từng từ tiếng Anh. Để AI chấm trực tiếp từ file âm thanh chuẩn xác nhất, quản trị viên cần cấu hình GEMINI_API_KEY trong tệp .env.',
            ];
        }

        $spokenCount = count($spokenWords);
        $effectiveDuration = ($speechSeconds !== null && $speechSeconds > 0.5)
            ? $speechSeconds
            : ($durationSeconds > 0.5 ? $durationSeconds : max(1.0, $spokenCount / 2.2));
        $wpm = ($spokenCount / max(0.5, $effectiveDuration)) * 60.0;

        if ($part === 1) {
            // Part 1: Read a Text Aloud -> đối chiếu chính xác với văn bản gốc
            $totalTarget = max(1, count($targetWords));
            $lcsLen = $this->longestCommonSubsequenceLength($targetWords, $spokenWords);

            $recall = $lcsLen / $totalTarget;      // Đọc đủ bao nhiêu % văn bản gốc theo đúng thứ tự
            $precision = $lcsLen / max(1, $spokenCount); // Trong các từ đã đọc có bao nhiêu % khớp đúng
            $f1 = ($recall + $precision) > 0 ? (2 * $recall * $precision) / ($recall + $precision) : 0.0;

            // Tỉ lệ độ dài (phạt nếu đọc thiếu quá nhiều)
            $coverageRatio = min(1.0, $spokenCount / $totalTarget);

            // Accuracy (0-100): bám sát độ chính xác từ khớp đúng thứ tự
            $accuracyScore = (int) round(min(100, $f1 * 100));

            // Pronunciation (0-100): kết hợp precision + recall (phát âm chuẩn thì nhận diện khớp cao)
            $pronunciationScore = (int) round(min(100, ($precision * 0.55 + $recall * 0.45) * 100));

            // Fluency (0-100): kết hợp tỉ lệ hoàn thành bài đọc và tốc độ nói tự nhiên (95 - 165 WPM)
            if ($wpm < 50) {
                $paceFactor = $wpm / 50;
            } elseif ($wpm < 95) {
                $paceFactor = 0.65 + (($wpm - 50) / 45) * 0.35;
            } elseif ($wpm <= 170) {
                $paceFactor = 1.0;
            } else {
                $paceFactor = max(0.65, 1.0 - (($wpm - 170) / 120));
            }
            $fluencyScore = (int) round(min(100, ($coverageRatio * 0.55 + $recall * 0.45) * $paceFactor * 100));

            // Tổng điểm thang 0-200 = trung bình có trọng số 3 tiêu chí x 2 (KHÔNG cộng khống)
            $weightedPct = ($pronunciationScore * 0.35) + ($fluencyScore * 0.30) + ($accuracyScore * 0.35);
            $overallScore = (int) round(min(200, max(0, $weightedPct * 2)));

            $missedWords = [];
            $spokenBag = array_count_values($spokenWords);
            foreach ($targetWords as $tw) {
                if (! empty($spokenBag[$tw])) {
                    $spokenBag[$tw]--;
                } else {
                    $missedWords[] = $tw;
                }
            }
            $missedSample = array_slice(array_values(array_unique($missedWords)), 0, 6);

            if ($overallScore >= 160) {
                $feedback = "Bạn đọc khớp {$lcsLen}/{$totalTarget} từ theo đúng thứ tự với độ chính xác rất cao ({$accuracyScore}%).";
            } elseif ($overallScore >= 110) {
                $feedback = "Bạn đọc khớp {$lcsLen}/{$totalTarget} từ so với văn bản gốc ({$accuracyScore}%). Một số từ còn bị thiếu hoặc phát âm chưa rõ khiến hệ thống chưa nhận diện chính xác.";
            } elseif ($overallScore >= 50) {
                $feedback = "Bài đọc mới khớp {$lcsLen}/{$totalTarget} từ so với văn bản gốc ({$accuracyScore}%). Bạn cần đọc đầy đủ câu, chậm lại và phát âm rõ nguyên âm/phụ âm cuối hơn.";
            } else {
                $feedback = "Bài đọc chỉ khớp {$lcsLen}/{$totalTarget} từ so với văn bản gốc ({$accuracyScore}%). Nội dung nói sai lệch hoặc bỏ sót phần lớn bài đọc.";
            }

            if (! empty($missedSample)) {
                $feedback .= ' Các từ cần luyện lại: "'.implode('", "', $missedSample).'".';
            }

            $tips = $overallScore < 120
                ? 'Hãy nghe mẫu từng cụm ngắn, nhấn vào từng từ bị thiếu để luyện phát âm chuẩn rồi đọc chậm, rõ từng âm cuối (-s, -ed, -t, -d).'
                : 'Duy trì phát âm rõ ràng và rèn thêm ngữ điệu lên xuống tự nhiên ở cuối câu để đạt band 180–200.';

            $criteriaSummary = sprintf(
                'Khớp đúng thứ tự: %d/%d từ • Tốc độ: ~%d từ/phút • Thời lượng: %.1fs (Chế độ phân tích cục bộ — cấu hình GEMINI_API_KEY để AI nghe trực tiếp audio).',
                $lcsLen,
                $totalTarget,
                (int) round($wpm),
                $effectiveDuration
            );
        } else {
            // Part 2, 3, 4, 5: Trả lời mở (mô tả tranh / trả lời câu hỏi / quan điểm)
            $minTargetWords = match ($part) {
                2 => 30,
                3 => 20,
                4 => 22,
                5 => 45,
                default => 25,
            };

            $uniqueWords = array_values(array_unique($spokenWords));
            $uniqueCount = count($uniqueWords);
            $diversityRatio = $uniqueCount / max(1, $spokenCount);

            // Chống copy đọc lại nguyên câu đề bài ở Part 2-5
            $copiedFromPrompt = $this->longestCommonSubsequenceLength($targetWords, $spokenWords);
            $promptOverlap = count($targetWords) > 0 ? ($copiedFromPrompt / count($targetWords)) : 0.0;
            $copyPenalty = ($promptOverlap >= 0.75 && $spokenCount <= count($targetWords) + 3) ? 0.35 : 1.0;

            $lengthScore = min(1.0, $spokenCount / $minTargetWords);
            $accuracyScore = (int) round(min(100, ($lengthScore * 0.65 + min(1.0, $diversityRatio / 0.65) * 0.35) * $copyPenalty * 100));
            $pronunciationScore = (int) round(min(100, ($lengthScore * 0.5 + min(1.0, $diversityRatio / 0.6) * 0.5) * $copyPenalty * 90));

            if ($wpm < 50) {
                $paceFactor = $wpm / 50;
            } elseif ($wpm <= 165) {
                $paceFactor = 0.75 + (min(120, $wpm) - 50) / 70 * 0.25;
            } else {
                $paceFactor = max(0.65, 1.0 - (($wpm - 165) / 120));
            }
            $fluencyScore = (int) round(min(100, $lengthScore * $paceFactor * $copyPenalty * 100));

            $weightedPct = ($pronunciationScore * 0.35) + ($fluencyScore * 0.30) + ($accuracyScore * 0.35);
            $overallScore = (int) round(min(200, max(0, $weightedPct * 2)));

            if ($copyPenalty < 1.0) {
                $feedback = "Bạn đang đọc lại gần giống câu đề bài thay vì tự trả lời bằng câu của mình ({$spokenCount} từ). Phần Part {$part} yêu cầu tự diễn đạt câu trả lời hoàn chỉnh.";
            } elseif ($spokenCount < (int) round($minTargetWords * 0.4)) {
                $feedback = "Câu trả lời quá ngắn (chỉ nhận diện được {$spokenCount} từ tiếng Anh so với mức khuyến nghị ~{$minTargetWords}+ từ cho Part {$part}). Cần mở rộng thêm ý và nói câu đầy đủ chủ ngữ - động từ.";
            } elseif ($overallScore >= 140) {
                $feedback = "Câu trả lời có độ dài tốt ({$spokenCount} từ, {$uniqueCount} từ vựng khác nhau) và tốc độ nói ổn định (~".(int) round($wpm).' từ/phút).';
            } else {
                $feedback = "Hệ thống nhận diện được {$spokenCount} từ tiếng Anh ({$uniqueCount} từ khác nhau). Cần phát triển thêm chi tiết và sử dụng câu ghép/từ nối để tăng điểm Part {$part}.";
            }

            $tips = "Với Part {$part}, hãy nói thành câu hoàn chỉnh tối thiểu {$minTargetWords} từ tiếng Anh, tránh lặp từ và dùng cấu trúc nối ý rõ ràng (First, Moreover, For example...).";
            $criteriaSummary = sprintf(
                'Nhận diện: %d từ (%d từ khác nhau, mục tiêu Part %d: ≥%d từ) • Tốc độ: ~%d từ/phút • Thời lượng: %.1fs.',
                $spokenCount,
                $uniqueCount,
                $part,
                $minTargetWords,
                (int) round($wpm),
                $effectiveDuration
            );
        }

        return [
            'overall_score' => $overallScore,
            'pronunciation_score' => $pronunciationScore,
            'fluency_score' => $fluencyScore,
            'accuracy_score' => $accuracyScore,
            'transcription' => $recognizedText,
            'grading_mode' => 'local_speech_analysis',
            'grading_mode_label' => 'Phân tích giọng nói thực tế (chưa cấu hình GEMINI_API_KEY)',
            'criteria_summary' => $criteriaSummary,
            'feedback' => $feedback,
            'tips' => $tips,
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
