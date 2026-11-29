<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AiToeicController extends Controller
{
    /**
     * Trả về lời giải có sẵn từ CSDL cho danh sách câu hỏi sau khi học viên nộp bài thi.
     * POST /api/ai/explain-attempt
     */
    public function explainAttempt(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'questions' => ['required', 'array', 'min:1', 'max:200'],
            'questions.*.question_id' => ['required'],
            'questions.*.part' => ['nullable'],
            'questions.*.content' => ['required', 'string'],
            'questions.*.options' => ['nullable', 'array'],
            'questions.*.user_answer' => ['nullable', 'string', 'max:20'],
            'questions.*.correct_answer' => ['nullable', 'string', 'max:20'],
        ]);

        $qIds = array_values(array_filter(array_map(
            static fn (array $q): int => (int) ($q['question_id'] ?? 0),
            $validated['questions']
        )));

        $dbExplanations = ! empty($qIds) && Schema::hasTable('question')
            ? DB::table('question')->whereIn('question_id', $qIds)->pluck('explanation', 'question_id')->all()
            : [];

        $explanations = [];
        foreach ($validated['questions'] as $q) {
            $qid = (int) ($q['question_id'] ?? 0);
            $explanations[$qid] = (string) ($dbExplanations[$qid] ?? '');
        }

        return response()->json([
            'success' => true,
            'explanations' => $explanations,
        ]);
    }

    /**
     * Speaking Audio Recording:
     * Lưu file âm thanh ghi âm từ Web Audio API (MediaRecorder).
     * POST /api/speaking/recordings
     */
    public function storeSpeakingRecording(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'audio' => ['nullable', 'file', 'max:25600'],
            'transcript' => ['nullable', 'string', 'max:5000'],
            'prompt' => ['nullable', 'string', 'max:2000'],
            'question_id' => ['nullable', 'integer'],
            'attempt_id' => ['nullable', 'integer'],
        ]);

        $audioUrl = null;
        if ($request->hasFile('audio')) {
            $audioFile = $request->file('audio');
            $rawExt = strtolower($audioFile->getClientOriginalExtension() ?: 'webm');
            $ext = in_array($rawExt, ['webm', 'mp3', 'wav', 'ogg', 'm4a'], true) ? $rawExt : 'webm';
            $filename = 'spk_'.date('Ymd_His').'_'.Str::lower(Str::random(8)).'.'.$ext;

            $targetDir = public_path('storage/speaking/recordings');
            if (! is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }

            $audioFile->move($targetDir, $filename);
            $audioUrl = asset('storage/speaking/recordings/'.$filename);
        }

        $transcript = trim((string) ($validated['transcript'] ?? ''));
        $evaluation = [
            'overall_score' => 0,
            'feedback' => '',
        ];

        if (
            isset($validated['attempt_id'], $validated['question_id'])
            && Schema::hasTable('attempt_response')
        ) {
            DB::table('attempt_response')->updateOrInsert(
                [
                    'attempt_id' => (int) $validated['attempt_id'],
                    'question_id' => (int) $validated['question_id'],
                ],
                [
                    'text_response' => $transcript !== '' ? $transcript : null,
                    'media_url' => $audioUrl,
                    'score' => round($evaluation['overall_score'] / 40, 2),
                    'feedback' => $evaluation['feedback'],
                    'updated_at' => now(),
                ]
            );
        }

        return response()->json([
            'success' => true,
            'audio_url' => $audioUrl,
            'transcript' => $transcript,
            'evaluation' => $evaluation,
        ]);
    }
}
