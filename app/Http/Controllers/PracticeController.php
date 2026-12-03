<?php

namespace App\Http\Controllers;

use App\Services\InProgressLearningService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PracticeController extends Controller
{
    public function __construct(public InProgressLearningService $inProgressLearningService) {}

    /**
     * Hiển thị trang chủ Luyện tập.
     * Chỉ truy vấn các mục đang học dang dở khi người dùng đã đăng nhập.
     */
    public function index(Request $request): View
    {
        $inProgressItems = [];
        $user = $request->user();

        if ($user !== null) {
            $inProgressItems = $this->inProgressLearningService->getRecentInProgressItems(
                (int) $user->getAuthIdentifier(),
                3
            );
        }

        return view('pages.luyen-tap', [
            'inProgressItems' => $inProgressItems,
        ]);
    }
}
