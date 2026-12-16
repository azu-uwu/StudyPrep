<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

class VerifyMockTestCsrfToken extends PreventRequestForgery
{
    /**
     * Bắt buộc kiểm tra CSRF token (_token hoặc X-CSRF-TOKEN) cho các endpoint POST của Thi thử,
     * không bỏ qua dù trình duyệt gửi header Sec-Fetch-Site: same-origin (US07_83).
     */
    protected function hasValidOrigin($request): bool
    {
        return false;
    }
}
