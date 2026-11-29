<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class GoalController extends Controller
{
    // Hiển thị trang thiết lập mục tiêu
    public function edit(Request $request): View
    {
        $goal = Goal::where(
            'user_id',
            $request->user()->getKey()
        )
            ->orderByDesc('goal_id')
            ->first();

        return view(
            'pages.muc-tieu-thiet-lap',
            compact('goal')
        );
    }

    // Lưu hoặc cập nhật mục tiêu
    public function store(Request $request): RedirectResponse
    {
        // 1. Xác định nhóm kỹ năng đang cập nhật
        $examType = $request->input('examType');

        $hasLR = in_array($examType, ['lr', 'all'], true);
        $hasSW = in_array($examType, ['sw', 'all'], true);

        // 2. Validate dữ liệu
        $rules = [
            'examType' => [
                'required',
                Rule::in(['lr', 'sw', 'all']),
            ],
        ];

        if ($hasLR) {
            $rules['listening'] = [
                'required',
                'integer',
                'between:5,495',
                'multiple_of:5',
            ];

            $rules['reading'] = [
                'required',
                'integer',
                'between:5,495',
                'multiple_of:5',
            ];

            $rules['examDateLR'] = [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ];
        }

        if ($hasSW) {
            $rules['speaking'] = [
                'required',
                'integer',
                'between:0,200',
                'multiple_of:10',
            ];

            $rules['writing'] = [
                'required',
                'integer',
                'between:0,200',
                'multiple_of:10',
            ];

            $rules['examDateSW'] = [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ];
        }

        $validated = $request->validate($rules, [
            'required' =>
                'Vui lòng nhập đầy đủ thông tin.',

            'integer' =>
                'Điểm phải là số nguyên.',

            'between' =>
                'Điểm nằm ngoài phạm vi cho phép.',

            'multiple_of' =>
                'Điểm không hợp lệ theo thang TOEIC.',

            'date_format' =>
                'Định dạng ngày thi không hợp lệ.',

            'after_or_equal' =>
                'Ngày thi không được trong quá khứ.',
        ]);

        // 3. Lấy mục tiêu hiện tại của người dùng
        $userId = $request->user()->getKey();

        $goal = Goal::where('user_id', $userId)
            ->orderByDesc('goal_id')
            ->first();

        if (!$goal) {
            $goal = new Goal();
            $goal->user_id = $userId;
        }

        // 4. Cập nhật Listening & Reading nếu được chọn
        if ($hasLR) {
            $goal->target_listening =
                (int) $validated['listening'];

            $goal->target_reading =
                (int) $validated['reading'];

            $goal->target_date_lr =
                $validated['examDateLR'];
        }

        // 5. Cập nhật Speaking & Writing nếu được chọn
        if ($hasSW) {
            $goal->target_speaking =
                (int) $validated['speaking'];

            $goal->target_writing =
                (int) $validated['writing'];

            $goal->target_date_sw =
                $validated['examDateSW'];
        }

        // Không đặt các kỹ năng không được chọn thành NULL.
        // Như vậy khi sửa L&R sẽ không làm mất S&W và ngược lại.

        // 6. Kiểm tra dữ liệu thực sự đã lưu
        $savedLR =
            $goal->target_listening !== null &&
            $goal->target_reading !== null;

        $savedSW =
            $goal->target_speaking !== null &&
            $goal->target_writing !== null;

        // 7. Đồng bộ loại mục tiêu với dữ liệu thực tế
        if ($savedLR && $savedSW) {
            $goal->exam_type = 'all';
        } elseif ($savedLR) {
            $goal->exam_type = 'lr';
        } else {
            $goal->exam_type = 'sw';
        }

        // 8. Lưu vào MySQL
        $goal->save();

        return redirect()
            ->route('muc-tieu-trang-chu')
            ->with(
                'success',
                'Thiết lập mục tiêu thành công!'
            );
    }

    // Hiển thị trang tổng quan mục tiêu
    public function index(Request $request): View
    {
        // 1. Lấy mục tiêu mới nhất của người dùng
        $goal = Goal::where(
            'user_id',
            $request->user()->getKey()
        )
            ->orderByDesc('goal_id')
            ->first();

        // 2. Kiểm tra dữ liệu từng nhóm kỹ năng
        // Không phụ thuộc hoàn toàn vào exam_type
        $showLR = $goal !== null
            && $goal->target_listening !== null
            && $goal->target_reading !== null;

        $showSW = $goal !== null
            && $goal->target_speaking !== null
            && $goal->target_writing !== null;

        // 3. Tính tổng điểm mục tiêu
        $totalLR = $showLR
            ? (int) $goal->target_listening
                + (int) $goal->target_reading
            : null;

        $totalSW = $showSW
            ? (int) $goal->target_speaking
                + (int) $goal->target_writing
            : null;

        // 4. Tính số ngày đến kỳ thi
        $calculateDays = function ($date): ?int {
            if (!$date) {
                return null;
            }

            return (int) round(
                Carbon::today()->diffInDays(
                    Carbon::parse($date)->startOfDay(),
                    false
                )
            );
        };

        $daysLR = $showLR
            ? $calculateDays($goal->target_date_lr)
            : null;

        $daysSW = $showSW
            ? $calculateDays($goal->target_date_sw)
            : null;

        // 5. Dữ liệu tổng quan mục tiêu
        $overview = [];

        if ($showLR) {
            $overview[] = [
                'name' => 'Listening & Reading',
                'total' => $totalLR,
                'max' => 990,
                'date' => $goal->target_date_lr,
                'days' => $daysLR,
            ];
        }

        if ($showSW) {
            $overview[] = [
                'name' => 'Speaking & Writing',
                'total' => $totalSW,
                'max' => 400,
                'date' => $goal->target_date_sw,
                'days' => $daysSW,
            ];
        }

        // 6. Dữ liệu mục tiêu theo từng kỹ năng
        $skills = [];

        if ($showLR) {
            $skills[] = [
                'name' => 'Listening',
                'score' => (int) $goal->target_listening,
                'max' => 495,
                'class' => 'listening',
            ];

            $skills[] = [
                'name' => 'Reading',
                'score' => (int) $goal->target_reading,
                'max' => 495,
                'class' => 'reading',
            ];
        }

        if ($showSW) {
            $skills[] = [
                'name' => 'Speaking',
                'score' => (int) $goal->target_speaking,
                'max' => 200,
                'class' => 'speaking',
            ];

            $skills[] = [
                'name' => 'Writing',
                'score' => (int) $goal->target_writing,
                'max' => 200,
                'class' => 'writing',
            ];
        }

        // 7. Truyền dữ liệu sang giao diện Blade
        return view(
            'pages.muc-tieu-trang-chu',
            compact(
                'goal',
                'overview',
                'skills',
                'showLR',
                'showSW'
            )
        );
    }
}
