#!/usr/bin/env python3
"""
Generate StudyPrep QA Test Cases & Test Report Excel Workbook:
    docs/StudyPrep_TestCases_Report.xlsx

Sheets:
    1. TEST REPORT   (Project header + Round 1 dynamic COUNTIFS matrix per Screen)
    2. Test History  (QA/Tester log in Vietnamese)
    3. Test Cases    (Summary I3:K7 + 11-column detailed test cases starting row 9/10)
"""

import os
from typing import Dict, List, Tuple
from openpyxl import Workbook
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.datavalidation import DataValidation


# Tuple format: (Category, Priority, Name, Precondition, Steps, Expected Result)
TestCaseItem = Tuple[str, str, str, str, str, str]

SCREENS_DATA: List[Tuple[str, str, List[TestCaseItem]]] = [
    # ==================== PHÂN HỆ HỌC VIÊN ====================
    (
        "Đăng nhập",
        "Auth",
        [
            (
                "UI",
                "Medium",
                "[Normal] Kiểm tra bố cục, nút ẩn/hiện mật khẩu và responsive màn hình Đăng nhập",
                "Người dùng chưa đăng nhập, truy cập /login trên Desktop (1920x1080) và Mobile (375x812).",
                "1. Mở trình duyệt và truy cập /login.\n2. Quan sát form email, mật khẩu, nút Đăng nhập và link Quên mật khẩu.\n3. Nhấn biểu tượng con mắt để bật/tắt hiển thị mật khẩu.\n4. Thu nhỏ màn hình về 375px.",
                "Form căn giữa rõ ràng, không tràn viền trên Desktop/Mobile; nút ẩn/hiện mật khẩu chuyển đổi đúng giữa type='password' và type='text'.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Đăng nhập thành công với tài khoản Học viên hợp lệ",
                "Đã có tài khoản Học viên hợp lệ (status = ACTIVE) trong hệ thống.",
                "1. Truy cập /login.\n2. Nhập đúng Email và Mật khẩu.\n3. Nhấn nút 'Đăng nhập'.",
                "Đăng nhập thành công, chuyển hướng về trang chủ luyện tập (/luyen-tap), hiển thị tên và avatar người dùng trên header.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Đăng nhập bằng tài khoản Admin và điều hướng vào khu vực quản trị",
                "Đã có tài khoản có role = ADMIN trong database.",
                "1. Truy cập /login (hoặc /admin/login).\n2. Nhập Email và Mật khẩu của Admin.\n3. Nhấn nút 'Đăng nhập'.",
                "Xác thực thành công và điều hướng vào /admin/dashboard.",
            ),
            (
                "Functional",
                "High",
                "[Unhappy] Đăng nhập thất bại khi bỏ trống Email/Mật khẩu hoặc nhập sai mật khẩu",
                "Người dùng đang ở trang /login.",
                "1. Để trống Email và Mật khẩu, nhấn 'Đăng nhập'.\n2. Nhập đúng Email nhưng sai Mật khẩu, nhấn 'Đăng nhập'.",
                "Hiển thị thông báo lỗi validation tiếng Việt rõ ràng, không chuyển trang và không làm mất Email đã nhập.",
            ),
            (
                "Functional",
                "High",
                "[Unhappy] Chặn đăng nhập đối với tài khoản bị khóa (INACTIVE/SUSPENDED)",
                "Có tài khoản Học viên đang ở trạng thái bị khóa.",
                "1. Truy cập /login.\n2. Nhập thông tin của tài khoản bị khóa.\n3. Nhấn 'Đăng nhập'.",
                "Hệ thống từ chối cấp phiên đăng nhập và hiển thị thông báo tài khoản đang bị khóa.",
            ),
            (
                "Non-Functional",
                "High",
                "[Abnormal] Chống brute-force & XSS/SQL Injection tại form Đăng nhập",
                "Người dùng đang ở trang /login.",
                "1. Nhập chuỗi SQLi (' OR 1=1 --) hoặc payload XSS (<script>alert(1)</script>) vào ô Email.\n2. Gửi liên tiếp quá giới hạn cho phép (rate limit).",
                "Input được validate/escape an toàn (không lỗi 500, không thực thi script); hệ thống áp dụng throttle trả về cảnh báo thao tác quá nhanh.",
            ),
        ],
    ),
    (
        "Đăng ký",
        "Auth",
        [
            (
                "UI",
                "Medium",
                "[Normal] Kiểm tra hiển thị form Đăng ký và cảnh báo inline lỗi nhập liệu",
                "Người dùng chưa đăng nhập, truy cập /register.",
                "1. Mở /register trên Desktop và Mobile.\n2. Kiểm tra nhãn trường Họ tên, Email, Mật khẩu, Xác nhận mật khẩu.",
                "Các trường nhập liệu thẳng hàng, nút Đăng ký nổi bật, hiển thị đầy đủ trên mọi kích thước màn hình.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Đăng ký tài khoản Học viên mới thành công",
                "Email mới chưa từng tồn tại trong bảng users.",
                "1. Truy cập /register.\n2. Nhập Họ tên hợp lệ, Email mới, Mật khẩu >= 8 ký tự và Xác nhận mật khẩu khớp.\n3. Nhấn 'Đăng ký'.",
                "Tài khoản được tạo mới với role = STUDENT, tự động đăng nhập hoặc chuyển hướng hợp lệ kèm thông báo chào mừng.",
            ),
            (
                "Functional",
                "High",
                "[Unhappy] Báo lỗi khi Email đã tồn tại hoặc Mật khẩu xác nhận không khớp",
                "Đã có tài khoản sử dụng email student@example.com.",
                "1. Truy cập /register.\n2. Nhập email student@example.com hoặc nhập Mật khẩu xác nhận khác Mật khẩu.\n3. Nhấn 'Đăng ký'.",
                "Không tạo tài khoản mới; hiển thị thông báo lỗi cụ thể tương ứng với từng trường.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Nhập Họ tên chứa emoji/ký tự đặc biệt dài và double-click nút Đăng ký",
                "Người dùng ở trang /register.",
                "1. Nhập Họ tên dài 300 ký tự kèm emoji/ký tự đặc biệt.\n2. Nhấn đúp (double-click) nút 'Đăng ký' liên tiếp.",
                "Hệ thống xử lý an toàn (cắt/validate độ dài), không tạo 2 bản ghi trùng lặp hoặc văng lỗi 500.",
            ),
        ],
    ),
    (
        "Quên mật khẩu",
        "Auth",
        [
            (
                "UI",
                "Low",
                "[Normal] Kiểm tra giao diện Quên mật khẩu và điều hướng quay lại Đăng nhập",
                "Người dùng chưa đăng nhập, truy cập /forgot-password (hoặc /quen-mat-khau).",
                "1. Truy cập /forgot-password.\n2. Kiểm tra nút gửi yêu cầu và liên kết quay lại /login.",
                "Trang hiển thị đúng giao diện, /quen-mat-khau redirect chuẩn về /forgot-password, nút quay lại hoạt động đúng.",
            ),
            (
                "Functional",
                "Medium",
                "[Happy] Gửi yêu cầu khôi phục mật khẩu với Email hợp lệ",
                "Tài khoản tồn tại trong hệ thống.",
                "1. Truy cập /forgot-password.\n2. Nhập Email hợp lệ đã đăng ký.\n3. Nhấn 'Gửi liên kết đặt lại mật khẩu'.",
                "Hiển thị thông báo đã gửi hướng dẫn/liên kết khôi phục mật khẩu thành công.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Nhập Email sai định dạng hoặc bỏ trống ô Email",
                "Người dùng đang ở /forgot-password.",
                "1. Để trống ô Email hoặc nhập 'abc@'.\n2. Nhấn gửi yêu cầu.",
                "Hiển thị thông báo lỗi định dạng Email hợp lệ, không gửi request rác.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Kiểm tra bảo mật không lộ thông tin tài khoản (User Enumeration) & tốc độ phản hồi",
                "Người dùng ở /forgot-password.",
                "1. Nhập một email không tồn tại trong hệ thống.\n2. Nhấn gửi yêu cầu và đo thời gian phản hồi.",
                "Phản hồi trong < 3 giây, không làm lộ lỗi hệ thống hoặc stack trace.",
            ),
        ],
    ),
    (
        "Trang chủ Luyện tập",
        "Dashboard",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra bố cục Sidebar, Header và 4 thẻ kỹ năng TOEIC trên Trang chủ Luyện tập",
                "Truy cập /luyen-tap trên Desktop và Mobile.",
                "1. Mở /luyen-tap.\n2. Kiểm tra hiển thị menu Sidebar, thanh Header và các thẻ Nghe, Đọc, Nói, Viết, Từ vựng.\n3. Thu nhỏ trình duyệt sang chế độ Mobile.",
                "Các thẻ hiển thị cân đối, không bị che chữ, menu responsive đóng/mở mượt mà.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Điều hướng chính xác từ Trang chủ đến từng kỹ năng và Thi thử",
                "Đang ở màn hình /luyen-tap.",
                "1. Nhấn vào thẻ Luyện Nghe, Luyện Đọc, Luyện Nói, Luyện Viết, Thi thử.\n2. Quan sát URL đích.",
                "Điều hướng chính xác đến /luyen-tap/nghe, /luyen-tap/doc, /luyen-tap/noi, /luyen-tap/viet, /thi-thu.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Truy cập các route yêu cầu đăng nhập từ menu khi chưa login",
                "Người dùng ở trạng thái guest.",
                "1. Nhấn vào mục Hồ sơ (/ho-so) hoặc Lịch sử (/lich-su).",
                "Hệ thống tự động chuyển hướng sang /login (hoặc mở modal yêu cầu đăng nhập).",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Đo thời gian tải trang chủ /luyen-tap và tải tài nguyên CSS/JS",
                "Hệ thống đang hoạt động bình thường.",
                "1. Mở DevTools Network, disable cache và tải lại /luyen-tap.",
                "Trang tải hoàn tất < 2 giây, không có lỗi HTTP 404/500 ở bất kỳ asset CSS/JS/ảnh nào.",
            ),
        ],
    ),
    (
        "Luyện tập Nghe (Listening)",
        "Practice",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra hiển thị Audio Player, ảnh minh họa Part 1 và nút điều hướng câu hỏi",
                "Có dữ liệu câu hỏi Part 1–4 trạng thái ACTIVE kèm file audio và ảnh.",
                "1. Truy cập /luyen-tap/nghe và chọn Part 1 -> nhấn Làm bài (/luyen-tap/nghe/lam-bai).\n2. Kiểm tra thanh phát audio (Play/Pause/Tua/Tốc độ) và ảnh minh họa.",
                "Audio player hiển thị đầy đủ nút điều khiển, ảnh Part 1 sắc nét không bị vỡ tỷ lệ (404), các nút đáp án A/B/C/D căn đều.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Chọn Part 1–4, làm bài, nộp bài và xem kết quả kèm transcript/giải thích",
                "Có bộ câu hỏi Listening Part 1–4 hợp lệ.",
                "1. Truy cập /luyen-tap/nghe.\n2. Chọn Part 1 (hoặc Part 2/3/4) và nhấn Bắt đầu.\n3. Nghe audio và chọn đáp án cho các câu.\n4. Nhấn Nộp bài (/luyen-tap/nghe/nop-bai).",
                "Chuyển sang /luyen-tap/nghe/ket-qua, hiển thị chính xác số câu đúng/sai, đáp án đúng, transcript và giải thích chi tiết.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Nộp bài khi chưa chọn đáp án hoặc mở Part chưa có câu hỏi",
                "Người dùng đang làm bài ở /luyen-tap/nghe/lam-bai.",
                "1. Bỏ trống tất cả hoặc một số câu và nhấn Nộp bài.\n2. Truy cập một Part không có câu hỏi ACTIVE.",
                "Hệ thống xử lý an toàn: câu bỏ trống tính 0 điểm/chưa chọn; Part rỗng hiển thị thông báo thân thiện thay vì lỗi 500.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] F5 tải lại trang hoặc mất mạng tạm thời khi đang phát audio Listening",
                "Người dùng đang nghe audio ở /luyen-tap/nghe/lam-bai.",
                "1. Nhấn Play audio rồi nhấn F5 tải lại trang.\n2. Chuyển tab sang Offline trong DevTools và bấm Nộp bài.",
                "Audio dừng sạch khi reload không bị chồng tiếng; khi mất mạng có thông báo lỗi kết nối rõ ràng.",
            ),
        ],
    ),
    (
        "Luyện tập Đọc (Reading)",
        "Practice",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra giao diện Split-View 2 cột (Đoạn văn trái - Câu hỏi phải) cho Part 6 & Part 7",
                "Có dữ liệu Reading Part 5, Part 6, Part 7 trạng thái ACTIVE.",
                "1. Truy cập /luyen-tap/doc và chọn Part 6 hoặc Part 7.\n2. Quan sát khung đoạn văn/bảng biểu bên trái và danh sách câu hỏi bên phải trên Desktop & Mobile.",
                "Cột trái cuộn độc lập mượt mà, giữ nguyên bối cảnh đoạn văn khi chọn đáp án bên phải; trên Mobile xếp dọc không bị cắt chữ.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Kiểm tra từng câu, kiểm tra nhóm câu, lưu tiến độ và nộp bài Reading",
                "Đã đăng nhập Học viên và có câu hỏi Reading.",
                "1. Vào /luyen-tap/doc/hoan-thanh-cau.\n2. Chọn đáp án và bấm 'Kiểm tra câu hỏi' / 'Kiểm tra nhóm'.\n3. Bấm 'Lưu và thoát' rồi quay lại qua /luyen-tap/doc/tiep-tuc.\n4. Hoàn thành và bấm 'Nộp bài'.",
                "Hiển thị đúng phản hồi đúng/sai ngay lập tức; lưu tiến độ khôi phục đúng vị trí câu đang làm; trang /luyen-tap/doc/ket-qua chấm điểm chính xác.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Bấm 'Kiểm tra câu hỏi' khi chưa chọn phương án A/B/C/D",
                "Đang ở màn hình làm bài Reading.",
                "1. Không chọn phương án nào.\n2. Bấm nút 'Kiểm tra câu hỏi'.",
                "Hiển thị cảnh báo nhắc người dùng chọn đáp án trước khi kiểm tra, không gửi request lỗi.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Nhấn liên tiếp nút 'Nộp bài' (Double-Submit) và kiểm tra tốc độ tải đoạn văn dài Part 7",
                "Đang mở bài tập Part 7 Double/Triple Passage dài.",
                "1. Chọn đáp án.\n2. Nhấn đúp nhanh vào nút 'Nộp bài'.",
                "Nút nộp bài được khóa trạng thái loading tránh tạo 2 lượt nộp trùng; trang phản hồi < 3 giây.",
            ),
        ],
    ),
    (
        "Luyện tập Nói (Speaking)",
        "Practice",
        [
            (
                "UI",
                "Medium",
                "[Normal] Kiểm tra giao diện Luyện nói, đồng hồ ghi âm và trình phát lại audio",
                "Truy cập /luyen-tap/noi và /luyen-tap/noi/phat-am.",
                "1. Mở /luyen-tap/noi/phat-am.\n2. Kiểm tra nút Bắt đầu ghi âm, nút Dừng, đồng hồ 00:00 và văn bản mẫu đọc to.",
                "Giao diện trực quan, trạng thái nút Dừng ban đầu disabled, text câu hỏi rõ ràng dễ đọc.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Thực hiện ghi âm câu trả lời Speaking và phát lại kiểm tra",
                "Trình duyệt cấp quyền Microphone.",
                "1. Truy cập /luyen-tap/noi/phat-am.\n2. Nhấn 'Bắt đầu ghi âm', đọc đoạn văn mẫu trong 5 giây.\n3. Nhấn 'Dừng' và nhấn Play ở audio playback.",
                "Đồng hồ đếm thời gian chạy chuẩn, sau khi dừng hiển thị thanh phát lại phát đúng giọng vừa thu.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Từ chối quyền truy cập Microphone trên trình duyệt",
                "Người dùng chặn quyền Microphone cho localhost.",
                "1. Truy cập /luyen-tap/noi/phat-am.\n2. Nhấn 'Bắt đầu ghi âm'.",
                "Hệ thống bắt lỗi quyền micro và hiển thị thông báo hướng dẫn người dùng cấp quyền, không treo trang.",
            ),
            (
                "Non-Functional",
                "Low",
                "[Abnormal] Chuyển trang hoặc F5 khi đang mở ghi âm Speaking",
                "Microphone đang ở trạng thái ghi âm.",
                "1. Nhấn ghi âm.\n2. Bấm chuyển sang trang khác hoặc nhấn F5.",
                "Stream micro được giải phóng sạch sẽ, không rò rỉ bộ nhớ trình duyệt.",
            ),
        ],
    ),
    (
        "Luyện tập Viết (Writing)",
        "Practice",
        [
            (
                "UI",
                "Medium",
                "[Normal] Kiểm tra hiển thị đề bài, khung soạn thảo và bộ đếm số từ/ký tự",
                "Truy cập /luyen-tap/viet, /luyen-tap/viet-cau, /luyen-tap/viet-doan.",
                "1. Mở /luyen-tap/viet-cau và /luyen-tap/viet-doan.\n2. Quan sát khung đề bài, ảnh/email (nếu có), ô textarea và bộ đếm từ.",
                "Bộ đếm số từ và ký tự hiển thị rõ ràng bên dưới textarea, bố cục cân đối trên desktop và mobile.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Nhập bài viết Writing, kiểm tra bộ đếm từ tự động và lưu nháp/nộp bài",
                "Đang ở màn hình /luyen-tap/viet-doan.",
                "1. Nhập đoạn văn tiếng Anh 150 từ vào ô soạn thảo.\n2. Quan sát bộ đếm từ.\n3. Nhấn 'Lưu bản nháp' hoặc hoàn thành bài.",
                "Bộ đếm cập nhật chính xác 150 từ theo thời gian thực; bản nháp được lưu và hiển thị thông báo thành công.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Lưu/nộp bài khi khung soạn thảo đang trống hoàn toàn",
                "Đang ở /luyen-tap/viet-cau.",
                "1. Để trống ô nhập bài.\n2. Nhấn nút Lưu/Nộp bài.",
                "Hiển thị cảnh báo yêu cầu nhập nội dung bài viết trước khi nộp.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Dán chuỗi 5.000 ký tự chứa emoji và thẻ HTML/script vào khung Writing",
                "Đang ở /luyen-tap/viet-doan.",
                "1. Dán văn bản 5.000 ký tự kèm `<script>alert('xss')</script>` và emoji.\n2. Lưu và xem lại.",
                "Không thực thi XSS (được escape an toàn), bộ đếm từ không bị đơ lag.",
            ),
        ],
    ),
    (
        "Danh sách & Giới thiệu Đề thi thử",
        "Mock Test",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra danh sách phân loại đề Listening & Reading và Speaking & Writing",
                "Có ít nhất 1 đề thi trạng thái ACTIVE có câu hỏi trong DB.",
                "1. Truy cập /thi-thu.\n2. Mở/đóng accordion danh mục đề.\n3. Nhấn 'Bắt đầu' vào 1 đề để vào /thi-thu/gioi-thieu-de/{id}.",
                "Hiển thị đúng số lượng bài thi, số câu hỏi, thời gian làm bài; trang giới thiệu hiển thị cấu trúc đề rõ ràng.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Bắt đầu lượt thi thử mới từ trang Giới thiệu đề",
                "Đã đăng nhập Học viên, đề thi có câu hỏi ACTIVE.",
                "1. Truy cập /thi-thu/gioi-thieu-de/{id}.\n2. Nhấn nút 'Bắt đầu làm bài' (POST /thi-thu/bat-dau/{id}).",
                "Tạo bản ghi TestAttempt mới trong DB và điều hướng tới /thi-thu/giao-dien-thi/{attemptId}.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Truy cập /thi-thu/gioi-thieu-de khi hệ thống chưa có đề thi hoặc ID không tồn tại",
                "Nhập ID đề không tồn tại (VD: /thi-thu/gioi-thieu-de/999999).",
                "1. Truy cập URL với ID không tồn tại.",
                "Chuyển hướng an toàn về /thi-thu kèm thông báo lỗi thân thiện (hoặc 404 chuẩn), không lỗi 500.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Khách chưa đăng nhập bấm 'Bắt đầu' thi thử",
                "Người dùng ở trạng thái guest tại /thi-thu.",
                "1. Nhấn nút 'Bắt đầu' trên một đề thi.",
                "Chặn thao tác tạo attempt cho guest, yêu cầu đăng nhập trước khi thi.",
            ),
        ],
    ),
    (
        "Giao diện Làm bài Thi thử",
        "Mock Test",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra thanh Topbar, đồng hồ đếm ngược, bảng Palette câu hỏi và Directions từng Part",
                "Đang trong một TestAttempt hợp lệ tại /thi-thu/giao-dien-thi/{attemptId}.",
                "1. Mở phòng thi.\n2. Kiểm tra đồng hồ đếm ngược, nút mở bảng Palette, nút Bookmark câu hỏi và overlay Directions đầu Part.",
                "Topbar cố định trên cùng, đồng hồ đếm ngược từng giây, Palette hiển thị đúng tổng số câu và đánh dấu câu đã làm/bookmark.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Làm bài xuyên suốt Listening + Reading, chuyển câu, bookmark và nộp bài",
                "Đề thi có đủ câu Listening & Reading.",
                "1. Nhấn 'BẮT ĐẦU' qua Directions.\n2. Chọn đáp án các câu, dùng nút Câu sau / Câu trước / Palette.\n3. Nhấn nút 'Nộp bài' (POST /thi-thu/nop-bai/{attemptId}).",
                "Chấm điểm server-side chính xác, lưu AttemptResponse đầy đủ và chuyển hướng sang /thi-thu/ket-qua/{attemptId}.",
            ),
            (
                "Functional",
                "High",
                "[Normal] Tự động nộp bài khi đồng hồ đếm ngược về 00:00:00",
                "Phòng thi đang chạy gần hết giờ.",
                "1. Đợi đồng hồ đếm ngược về 00:00:00.",
                "Hệ thống tự động submit bài làm hiện tại và chuyển sang màn hình kết quả, không cho làm tiếp.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Bấm nút Thoát giữa chừng khi chưa hoàn thành bài thi",
                "Đang ở trong phòng thi /thi-thu/giao-dien-thi/{attemptId}.",
                "1. Chọn một vài đáp án.\n2. Nhấn nút '×' Thoát.",
                "Hiển thị hộp thoại xác nhận trước khi rời phòng thi để tránh mất dữ liệu ngoài ý muốn.",
            ),
            (
                "Non-Functional",
                "High",
                "[Abnormal] Bảo mật truy cập Attempt của người dùng khác & F5 giữa chừng",
                "User A có attemptId = 10; User B đang đăng nhập.",
                "1. User B truy cập URL /thi-thu/giao-dien-thi/10.\n2. User A nhấn F5 khi đang làm bài.",
                "User B bị chặn (403/redirect); User A khi F5 vẫn giữ đúng thời gian còn lại tính từ server.",
            ),
        ],
    ),
    (
        "Kết quả & Giải thích Thi thử",
        "Mock Test",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra hiển thị tổng điểm TOEIC (Listening/Reading), biểu đồ tỷ lệ đúng và danh sách câu chi tiết",
                "Đã hoàn thành một TestAttempt tại /thi-thu/ket-qua/{attemptId}.",
                "1. Mở trang kết quả.\n2. Quan sát điểm tổng, điểm từng phần, badge Đúng/Sai và phần Giải thích chi tiết từng câu.",
                "Điểm số hiển thị nổi bật, phân biệt rõ đáp án người dùng chọn và đáp án đúng bằng màu xanh/đỏ.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Đối chiếu đúng đáp án, transcript và giải thích sau khi nộp bài",
                "Có lượt thi đã hoàn thành.",
                "1. Kiểm tra 1 câu đúng và 1 câu sai trên /thi-thu/ket-qua/{attemptId}.\n2. Mở xem transcript và giải thích.",
                "Hiển thị chính xác phương án đã chọn, đáp án hệ thống, transcript (với Listening) và giải thích chi tiết.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Truy cập /thi-thu/ket-qua khi chưa có lượt thi nào hoàn thành",
                "Tài khoản mới chưa thi bài nào.",
                "1. Truy cập thẳng /thi-thu/ket-qua.",
                "Điều hướng an toàn về /thi-thu, không phát sinh lỗi null pointer.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Tải trang kết quả của bài thi Full Test 200 câu",
                "Lượt thi có đủ 200 câu trả lời.",
                "1. Mở /thi-thu/ket-qua/{attemptId} với bài 200 câu và đo thời gian tải.",
                "Trang render xong < 3 giây, không bị N+1 query gây timeout.",
            ),
        ],
    ),
    (
        "Từ vựng & Flashcards",
        "Vocabulary",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra hiệu ứng lật thẻ Flashcard (3D flip), phát âm audio và hiển thị danh sách chủ đề",
                "Có chủ đề từ vựng hệ thống tại /tu-vung.",
                "1. Truy cập /tu-vung.\n2. Chọn một chủ đề -> vào /tu-vung/{topicId}/flashcard.\n3. Nhấn vào thẻ Flashcard để lật mặt trước/mặt sau.",
                "Thẻ lật mượt mà hiển thị từ vựng, phiên âm, nghĩa tiếng Việt và ví dụ; nút loa phát âm hoạt động chuẩn.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Tạo chủ đề cá nhân, thêm/sửa/xóa từ vựng và đánh dấu trạng thái đã thuộc",
                "Đã đăng nhập Học viên.",
                "1. Tại /tu-vung, tạo chủ đề cá nhân mới (POST /tu-vung/chu-de).\n2. Thêm từ vựng mới vào chủ đề.\n3. Đánh dấu 'Đã thuộc' (PATCH /tu-vung/tu/{id}/trang-thai) và chọn từ ôn tập (/chon-tu).",
                "Chủ đề và từ vựng lưu thành công vào DB, trạng thái thuộc cập nhật ngay và phản ánh đúng tiến độ.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Tạo chủ đề cá nhân hoặc thêm từ vựng bỏ trống tên/nghĩa",
                "Đã đăng nhập Học viên.",
                "1. Mở form tạo chủ đề, để trống tên chủ đề và bấm Lưu.",
                "Hiển thị thông báo lỗi bắt buộc nhập tên chủ đề, không lưu bản ghi rỗng.",
            ),
            (
                "Non-Functional",
                "High",
                "[Abnormal] Ngăn Học viên A sửa/xóa chủ đề từ vựng cá nhân của Học viên B (IDOR)",
                "Học viên A và B đều có chủ đề riêng.",
                "1. Học viên B gửi request PUT/DELETE tới /tu-vung/chu-de/{topic_cua_A}.",
                "Hệ thống từ chối với mã 403/404, dữ liệu của Học viên A được bảo toàn.",
            ),
        ],
    ),
    (
        "Phân tích, Lịch sử & Cải thiện",
        "Dashboard",
        [
            (
                "UI",
                "Medium",
                "[Normal] Kiểm tra hiển thị biểu đồ tiến độ (/phan-tich), bảng lịch sử thi (/lich-su) và gợi ý cải thiện (/cai-thien)",
                "Đã đăng nhập Học viên có lịch sử làm bài.",
                "1. Truy cập lần lượt /phan-tich, /phan-tich/chi-tiet, /lich-su và /cai-thien.\n2. Kiểm tra hiển thị trên Desktop và Mobile.",
                "Các bảng và thẻ thống kê hiển thị rõ ràng, không vỡ layout khi dữ liệu dài.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Xem chi tiết một lượt thi cũ trong Lịch sử và bấm 'Ôn lại'",
                "Học viên có ít nhất 1 lượt thi đã hoàn thành trong /lich-su.",
                "1. Truy cập /lich-su.\n2. Nhấn xem chi tiết (/lich-su/{attemptId}).\n3. Nhấn nút 'Ôn lại' (/lich-su/{attemptId}/on-lai).",
                "Hiển thị chính xác chi tiết bài làm cũ; nút Ôn lại khởi tạo phiên ôn tập đúng với đề/câu hỏi tương ứng.",
            ),
            (
                "Functional",
                "Low",
                "[Unhappy] Truy cập /lich-su/{attemptId} với ID không tồn tại hoặc của người dùng khác",
                "Đã đăng nhập Học viên.",
                "1. Truy cập /lich-su/999999 hoặc attemptId của user khác.",
                "Trả về 403/404 hoặc thông báo không tìm thấy, tuyệt đối không lộ bài làm của người khác.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Hiệu năng tải trang /lich-su khi học viên có hơn 100 lượt thi",
                "Học viên có nhiều bản ghi lịch sử.",
                "1. Truy cập /lich-su và kiểm tra phân trang/tốc độ phản hồi.",
                "Trang tải < 2 giây nhờ phân trang và query tối ưu.",
            ),
        ],
    ),
    (
        "Hồ sơ, Mục tiêu & Cài đặt",
        "Profile",
        [
            (
                "UI",
                "Medium",
                "[Normal] Kiểm tra giao diện Hồ sơ cá nhân, Thiết lập mục tiêu và Cài đặt học tập",
                "Đã đăng nhập Học viên.",
                "1. Mở /ho-so, /ho-so/muc-tieu-thiet-lap, /muc-tieu-trang-chu và /cai-dat.\n2. Kiểm tra avatar mặc định, các tab và form nhập liệu.",
                "Avatar hiển thị tròn gọn, các input và nút Lưu đồng bộ style hệ thống.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Cập nhật thông tin cá nhân, upload avatar, đổi mật khẩu và lưu mục tiêu điểm TOEIC",
                "Đã đăng nhập Học viên.",
                "1. Cập nhật Họ tên tại /ho-so (POST /ho-so).\n2. Upload ảnh avatar JPG/PNG hợp lệ (POST /ho-so/anh-dai-dien).\n3. Đổi mật khẩu đúng mật khẩu cũ (POST /ho-so/doi-mat-khau).\n4. Lưu mục tiêu điểm 750+ tại /ho-so/muc-tieu-thiet-lap và lưu cài đặt tại /cai-dat.",
                "Tất cả thông tin, ảnh đại diện, mật khẩu mới và mục tiêu được lưu vào DB; hiển thị flash message thành công.",
            ),
            (
                "Functional",
                "High",
                "[Unhappy] Đổi mật khẩu sai mật khẩu hiện tại hoặc upload avatar sai định dạng (.exe/.pdf)",
                "Đã đăng nhập Học viên tại /ho-so.",
                "1. Nhập sai mật khẩu hiện tại và bấm Đổi mật khẩu.\n2. Chọn file .pdf hoặc ảnh > 5MB upload làm avatar.",
                "Từ chối cập nhật và hiển thị thông báo lỗi validation tiếng Việt chính xác.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Rate limit đổi mật khẩu (throttle:5,1) khi gửi sai liên tiếp",
                "Đang ở /ho-so.",
                "1. Gửi request đổi mật khẩu sai liên tiếp 6 lần trong vòng 1 phút.",
                "Lần thứ 6 bị chặn bởi middleware throttle:5,1 (HTTP 429), bảo vệ tài khoản an toàn.",
            ),
        ],
    ),

    # ==================== PHÂN HỆ QUẢN TRỊ (ADMIN) ====================
    (
        "Admin Dashboard",
        "Admin - Questions",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra hiển thị thẻ KPI, biểu đồ thống kê và Sidebar Admin",
                "Đã đăng nhập bằng tài khoản ADMIN, truy cập /admin/dashboard.",
                "1. Mở /admin/dashboard.\n2. Kiểm tra các thẻ số liệu tổng người dùng, đề thi, câu hỏi, từ vựng và menu Sidebar Admin.",
                "Các thẻ KPI hiển thị đúng số liệu từ DB, menu Sidebar đầy đủ liên kết tới Đề thi, Ngân hàng câu hỏi, Từ vựng, Người dùng.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Điều hướng nhanh từ Admin Dashboard đến các phân hệ quản trị và Đăng xuất",
                "Đang ở /admin/dashboard.",
                "1. Nhấn các link điều hướng trên Sidebar (Đề thi, Câu hỏi, Bulk Import, Từ vựng, Người dùng).\n2. Nhấn Đăng xuất Admin (POST /admin/logout).",
                "Mở đúng từng phân hệ tương ứng; đăng xuất hủy session và quay về /login.",
            ),
            (
                "Non-Functional",
                "High",
                "[Unhappy] Học viên (role = STUDENT) cố tình truy cập URL /admin/dashboard",
                "Đang đăng nhập bằng tài khoản STUDENT.",
                "1. Nhập trực tiếp URL /admin/dashboard trên thanh địa chỉ.",
                "Middleware EnsureUserIsAdmin chặn truy cập, trả về HTTP 403 'Bạn không có quyền truy cập khu vực quản trị.'",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Đo hiệu năng tải /admin/dashboard khi dữ liệu câu hỏi và lượt thi lớn",
                "Hệ thống có hàng nghìn câu hỏi và lượt thi.",
                "1. Truy cập /admin/dashboard và đo thời gian phản hồi.",
                "Trang phản hồi < 3 giây, không bị chậm do query thống kê chưa tối ưu.",
            ),
        ],
    ),
    (
        "Quản lý Đề thi (Danh sách)",
        "Admin - Exams",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra bảng danh sách Đề thi, modal Tạo mới/Chỉnh sửa và bộ lọc",
                "Đã đăng nhập Admin tại /admin/tests.",
                "1. Mở /admin/tests.\n2. Kiểm tra cột Tên đề, Mã đề, Loại đề (L&R / S&W), Trạng thái, Số câu hỏi và các nút thao tác.",
                "Bảng hiển thị rõ ràng, modal tạo/sửa mở mượt mà, không bị lệch cột trên màn hình nhỏ.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Tạo mới, chỉnh sửa và xóa Đề thi (TestForm)",
                "Đã đăng nhập Admin tại /admin/tests.",
                "1. Bấm 'Tạo đề mới', nhập Tiêu đề, chọn Blueprint (L&R), trạng thái ACTIVE -> Lưu (POST /admin/tests).\n2. Sửa tiêu đề đề vừa tạo (PUT /admin/tests/{id}).\n3. Xóa đề thử nghiệm (DELETE /admin/tests/{id}).",
                "Đề thi được tạo, cập nhật và xóa thành công trong DB; danh sách cập nhật ngay kèm thông báo.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Tạo Đề thi bỏ trống Tiêu đề hoặc chọn Blueprint không hợp lệ",
                "Đã đăng nhập Admin tại /admin/tests.",
                "1. Mở modal Tạo đề, để trống Tiêu đề và bấm Lưu.",
                "Validation chặn lưu và hiển thị thông báo lỗi bắt buộc nhập Tiêu đề.",
            ),
            (
                "Non-Functional",
                "High",
                "[Unhappy] Chặn tài khoản Học viên gửi request POST/DELETE tới /admin/tests",
                "Đang đăng nhập bằng tài khoản STUDENT.",
                "1. Gửi POST /admin/tests hoặc DELETE /admin/tests/1.",
                "Trả về HTTP 403 Forbidden, dữ liệu đề thi không bị thay đổi.",
            ),
        ],
    ),
    (
        "Chi tiết Đề thi & Xem trước phòng thi",
        "Admin - Exams",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra hiển thị cấu trúc 7 Part, ảnh minh họa cụm câu hỏi (không lỗi 404), Audio player và modal sinh TTS hàng loạt",
                "Có đề thi đã được import câu hỏi (kèm ảnh Part 1 và directions).",
                "1. Truy cập /admin/tests/{id}.\n2. Cuộn kiểm tra ảnh 'Minh họa nhóm câu hỏi', audio player và nút 'Xem trước phòng thi'.",
                "Ảnh hiển thị đúng đường dẫn /storage/questions/images/... (HTTP 200), không bị vỡ ảnh 404; modal Batch TTS hiển thị thanh tiến trình rõ ràng.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Gắn thêm câu hỏi, sửa câu hỏi, gỡ câu hỏi, dọn lỗi và sinh Audio TTS theo lô",
                "Đã đăng nhập Admin tại /admin/tests/{id}.",
                "1. Gắn câu hỏi từ ngân hàng vào đề (POST /admin/tests/{id}/questions).\n2. Sửa nhanh nội dung 1 câu (PUT /admin/tests/{id}/questions/{qId}).\n3. Chạy sinh Audio TTS hàng loạt (batch 5 câu).\n4. Nhấn 'Xem trước phòng thi' (/thi-thu/giao-dien-thi?test_id={id}).",
                "Các thao tác cập nhật DB chính xác; Batch TTS chạy tiến trình AJAX không treo trình duyệt; trang Xem trước phòng thi hiển thị đúng đề và Directions Audio.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Gỡ câu hỏi hoặc chạy cleanup-issues khi đề đang trống",
                "Đang ở /admin/tests/{id} của một đề chưa có câu hỏi.",
                "1. Nhấn nút dọn lỗi (POST /admin/tests/{id}/cleanup-issues).",
                "Hệ thống xử lý an toàn và thông báo trạng thái rõ ràng, không văng exception.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Tự động kích hoạt Batch TTS sau khi Commit từ Staging (?auto_start_tts=1) trên đề 100 câu",
                "Vừa commit 100 câu hỏi kèm tùy chọn tự sinh TTS.",
                "1. Chuyển hướng sang /admin/tests/{id}?auto_start_tts=1.\n2. Quan sát modal Batch TTS tự chạy.",
                "Trang tải ngay < 2 giây (không block HTTP request), modal Batch TTS tự mở và xử lý từng lô 5 câu ổn định.",
            ),
        ],
    ),
    (
        "Ngân hàng câu hỏi (Danh sách & CRUD)",
        "Admin - Questions",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra bảng Ngân hàng câu hỏi, thanh tìm kiếm/lọc theo Part/Trạng thái, modal Xem trước câu hỏi và form Tạo câu đơn/Nhóm câu",
                "Đã đăng nhập Admin tại /admin/questions.",
                "1. Mở /admin/questions, /admin/questions/create và /admin/questions/group/create.\n2. Nhấn nút Xem trước trên một câu hỏi.",
                "Bảng dữ liệu căn chỉnh gọn gàng, modal preview hiển thị đúng nội dung, ảnh, audio và 4 đáp án.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Tạo mới câu hỏi đơn, tạo cụm câu hỏi (Part 3/4/6/7), sửa, đổi trạng thái, bulk-action và export",
                "Đã đăng nhập Admin.",
                "1. Tạo câu hỏi Part 5 tại /admin/questions/create (POST /admin/questions).\n2. Tạo cụm 3 câu Part 7 tại /admin/questions/group/create (POST /admin/questions/group).\n3. Sửa câu hỏi (PUT), bật/tắt trạng thái (PATCH) và thực hiện Bulk Action xóa/kích hoạt.",
                "Câu hỏi đơn và QuestionSet được lưu đúng schema, độ khó tự động đánh giá hợp lý, Export tải file thành công.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Tạo câu hỏi thiếu nội dung hoặc thiếu phương án/đáp án đúng",
                "Đang ở /admin/questions/create.",
                "1. Để trống nội dung câu hỏi hoặc bỏ trống đáp án B.\n2. Nhấn Lưu.",
                "Validation báo lỗi chi tiết theo từng trường, không tạo bản ghi lỗi trong DB.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Tìm kiếm với chuỗi ký tự đặc biệt/XSS và Bulk Action trên 100 câu cùng lúc",
                "Ngân hàng có >= 100 câu hỏi.",
                "1. Nhập `<script>alert(1)</script>` vào ô tìm kiếm.\n2. Chọn 100 câu và thực hiện Bulk Action đổi trạng thái.",
                "Không thực thi XSS; thao tác hàng loạt hoàn tất < 3 giây trong transaction an toàn.",
            ),
        ],
    ),
    (
        "Nhập câu hỏi hàng loạt (Bulk Import)",
        "Admin - Bulk Import",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra giao diện chọn luồng Upload Word (.docx) và Upload 1–2 file PDF (Đề + Đáp án/Script), chọn Import Scope và Đề thi mục tiêu",
                "Đã đăng nhập Admin tại /admin/questions/bulk-import.",
                "1. Mở /admin/questions/bulk-import.\n2. Chuyển đổi giữa tab/khối Word và PDF.\n3. Kiểm tra các tùy chọn Scope (FULL_LR, LISTENING, READING, SPEAKING, WRITING) và nút tải file mẫu.",
                "Các tùy chọn hiển thị rõ ràng, nút Tải file mẫu (.docx) hoạt động, có hướng dẫn định dạng cho Admin.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Upload cặp PDF Reading (de10.pdf + RC 10.pdf) hoặc Listening/Word (.docx) sang màn hình Đối chiếu",
                "Đã đăng nhập Admin tại /admin/questions/bulk-import; có file .docx hoặc cặp PDF hợp lệ.",
                "1. Chọn file PDF Đề (de10.pdf) và file PDF Lời giải (RC 10.pdf) (hoặc file .docx).\n2. Chọn Scope và Đề thi mục tiêu.\n3. Bấm 'Phân tích & Đối chiếu'.",
                "Tự động dọn staging > 24h, trích xuất đủ 100/100 câu (Part 5: 30, Part 6: 16, Part 7: 54; hoặc Listening bỏ qua trang Directions/Example) và chuyển hướng sang /admin/questions/import/review/{batchId} trong < 3–5 giây.",
            ),
            (
                "Functional",
                "High",
                "[Unhappy] Upload file sai định dạng (.txt/.jpg làm PDF) hoặc file PDF được bảo vệ bằng mật khẩu",
                "Đang ở /admin/questions/bulk-import.",
                "1. Upload file ảnh .jpg vào ô PDF.\n2. Upload file PDF có đặt mật khẩu (needs_pass).",
                "Không bao giờ văng HTTP 500; trả về thông báo validation thân thiện tiếng Việt trên giao diện Upload.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Upload file PDF/Word dung lượng lớn gần ngưỡng giới hạn hoặc chứa ký tự &, <, >, control chars",
                "Đang ở /admin/questions/bulk-import.",
                "1. Upload file đề chứa ký tự `AT&T`, `R&D`, `<=`, `>=`.\n2. Theo dõi quá trình phân tích.",
                "Parser hoàn tất mượt mà, dữ liệu staging và XML xuất ra hợp lệ 100%.",
            ),
        ],
    ),
    (
        "Đối chiếu & Duyệt lưu (Staging Review)",
        "Admin - Bulk Import",
        [
            (
                "UI",
                "High",
                "[Normal] Kiểm tra màn hình Đối chiếu 2 cột, bộ đếm Tổng / Hợp lệ / Lỗi / Có ảnh / Transcript TTS, nút Thay ảnh / Xóa ảnh và hiệu năng DOM 100 câu",
                "Đang ở màn hình /admin/questions/import/review/{batchId}.",
                "1. Mở trang Review với batch 100 câu.\n2. Kiểm tra hiển thị badge lỗi màu đỏ (nếu có), nút radio đáp án A/B/C/D, nút '+ Chọn ảnh tải lên' / 'Thay ảnh' / 'Xóa ảnh'.",
                "Trang cuộn mượt (nhờ content-visibility: auto & lazy images), bộ đếm 'Có ảnh' đếm đúng số câu/cụm có media_url hợp lệ, tất cả radio đáp án đều click được.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Chỉnh sửa đáp án, dán ảnh Ctrl+V / upload ảnh thủ công, tải XML chuẩn và Duyệt & Lưu vào DB",
                "Đang ở /admin/questions/import/review/{batchId}.",
                "1. Click chọn lại đáp án đúng trên câu Part 2/Reading, quan sát badge lỗi biến mất.\n2. Chọn ảnh thay thế từ máy tính hoặc dán ảnh Ctrl+V vào khung ảnh Part 1.\n3. Nhấn tải XML chuẩn (/xml) kiểm tra valid XML.\n4. Tích chọn 'Tự động sinh Audio TTS' và bấm 'Duyệt & Lưu vào Ngân hàng đề'.",
                "Bộ đếm Hợp lệ/Lỗi/Có ảnh cập nhật ngay lập tức; file XML parse hợp lệ với simplexml_load_string(); Commit lưu đủ 100% câu hỏi vào DB, di chuyển ảnh sang /storage/questions/images/ và chuyển hướng ngay về /admin/tests/{id}?auto_start_tts=1.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Xóa cụm câu hỏi rác hoặc truy cập batchId đã hết hạn/không tồn tại",
                "Đang ở màn hình Review hoặc truy cập /admin/questions/import/review/invalid_batch.",
                "1. Bấm nút Xóa cụm trên 1 cụm câu hỏi -> xác nhận bộ đếm Tổng và Có ảnh giảm tương ứng.\n2. Truy cập batchId không tồn tại.",
                "Xóa cụm cập nhật stats ngay lập tức; batchId không tồn tại redirect an toàn về /admin/questions/bulk-import kèm thông báo lỗi.",
            ),
            (
                "Non-Functional",
                "High",
                "[Abnormal] Bấm Commit nhiều lần liên tiếp hoặc upload ảnh không hợp lệ/quá lớn trên Review",
                "Đang ở /admin/questions/import/review/{batchId}.",
                "1. Thử chọn file không phải ảnh (.exe/.pdf) vào nút Thay ảnh.\n2. Nhấn đúp nút 'Duyệt & Lưu vào Ngân hàng đề'.",
                "Từ chối file không phải ảnh; nút Commit khóa sau lần bấm đầu và chỉ lưu 1 lần duy nhất trong DB::transaction() không trùng lặp dữ liệu.",
            ),
        ],
    ),
    (
        "Quản lý Từ vựng & Import Excel",
        "Admin - Vocabularies",
        [
            (
                "UI",
                "Medium",
                "[Normal] Kiểm tra danh sách Từ vựng, quản lý Chủ đề, form Tạo từ vựng và màn hình Import Excel/CSV",
                "Đã đăng nhập Admin tại /admin/vocabularies và /admin/vocabularies/import.",
                "1. Mở /admin/vocabularies, /admin/vocabularies/create và /admin/vocabularies/import.\n2. Kiểm tra nút tải CSV mẫu, bảng từ vựng và modal sửa từ/chủ đề.",
                "Giao diện hiển thị rõ cột Từ vựng, Phiên âm, Nghĩa, Chủ đề, Trạng thái; các nút thao tác hoạt động đúng.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Tạo/Sửa/Xóa Chủ đề và Từ vựng, Import file Excel/CSV từ vựng và xác nhận lưu",
                "Đã đăng nhập Admin; có file CSV/Excel từ vựng theo đúng mẫu.",
                "1. Tạo chủ đề mới (POST /admin/vocabularies/topics).\n2. Thêm từ vựng mới (POST /admin/vocabularies).\n3. Tải lên file từ vựng tại /admin/vocabularies/import -> xác nhận lưu (POST /admin/vocabularies/import-confirm).",
                "Chủ đề và toàn bộ danh sách từ vựng được import chính xác vào DB, hiển thị ngay trên trang danh sách.",
            ),
            (
                "Functional",
                "Medium",
                "[Unhappy] Import file Excel/CSV sai cấu trúc cột hoặc bỏ trống trường Từ vựng/Nghĩa",
                "Đang ở /admin/vocabularies/import.",
                "1. Upload file CSV thiếu cột bắt buộc hoặc chứa dòng rỗng.\n2. Bấm Import.",
                "Hiển thị thông báo lỗi cấu trúc file rõ ràng, không chèn dữ liệu rác vào DB.",
            ),
            (
                "Non-Functional",
                "Medium",
                "[Abnormal] Export danh sách từ vựng khi có ký tự Unicode tiếng Việt & ký tự đặc biệt CSV injection",
                "Có từ vựng chứa tiếng Việt có dấu và dấu phẩy/ngoặc kép.",
                "1. Nhấn Export (/admin/vocabularies/export).\n2. Mở file tải về bằng Excel.",
                "File CSV/Excel hiển thị đúng font UTF-8 tiếng Việt, không lỗi cột.",
            ),
        ],
    ),
    (
        "Quản lý Người dùng",
        "Admin - Users",
        [
            (
                "UI",
                "Medium",
                "[Normal] Kiểm tra bảng danh sách Người dùng, bộ lọc Vai trò/Trạng thái và modal Thêm/Sửa người dùng",
                "Đã đăng nhập Admin tại /admin/users.",
                "1. Mở /admin/users.\n2. Kiểm tra thanh tìm kiếm, các nút Khóa/Mở khóa, Đặt lại mật khẩu, Import/Export CSV.",
                "Bảng người dùng hiển thị gọn gàng, phân biệt rõ badge role (ADMIN/STUDENT) và trạng thái ACTIVE/LOCKED.",
            ),
            (
                "Functional",
                "High",
                "[Happy] Tạo người dùng, cập nhật thông tin, khóa/mở khóa, reset mật khẩu và import/export CSV",
                "Đã đăng nhập Admin tại /admin/users.",
                "1. Tạo 1 user mới (POST /admin/users).\n2. Sửa thông tin user (PUT /admin/users/{user}).\n3. Bấm Khóa rồi Mở khóa (PATCH toggle-status) và Reset Password (PATCH reset-password).\n4. Export CSV (/admin/users/export).",
                "Các thao tác cập nhật đúng trong DB, hiển thị thông báo thành công tương ứng.",
            ),
            (
                "Functional",
                "High",
                "[Unhappy] Tạo người dùng với Email đã tồn tại hoặc Admin tự khóa/tự xóa chính mình",
                "Đang đăng nhập Admin tại /admin/users.",
                "1. Tạo user dùng email đã có trong DB.\n2. Thử thực hiện khóa hoặc xóa chính tài khoản Admin đang đăng nhập.",
                "Báo lỗi trùng email; ngăn không cho Admin tự khóa hoặc tự xóa chính tài khoản đang thao tác.",
            ),
            (
                "Non-Functional",
                "High",
                "[Abnormal] Chặn Học viên truy cập /admin/users và kiểm tra Bulk Action trên nhiều tài khoản",
                "Đăng nhập bằng tài khoản STUDENT và tài khoản ADMIN.",
                "1. Dùng tài khoản STUDENT truy cập GET /admin/users hoặc GET /admin/users/export.\n2. Dùng Admin chạy Bulk Action trên danh sách user.",
                "STUDENT nhận HTTP 403; Admin thực hiện Bulk Action hoàn tất < 3 giây.",
            ),
        ],
    ),
]


def build_workbook(output_path: str) -> Tuple[int, int]:
    wb = Workbook()

    # Palette & shared styles
    header_fill = PatternFill(start_color="1E3A8A", end_color="1E3A8A", fill_type="solid")
    sub_header_fill = PatternFill(start_color="1D4ED8", end_color="1D4ED8", fill_type="solid")
    meta_label_fill = PatternFill(start_color="EFF6FF", end_color="EFF6FF", fill_type="solid")
    zebra_fill = PatternFill(start_color="F8FAFC", end_color="F8FAFC", fill_type="solid")
    summary_total_fill = PatternFill(start_color="DBEAFE", end_color="DBEAFE", fill_type="solid")
    pass_fill = PatternFill(start_color="DCFCE7", end_color="DCFCE7", fill_type="solid")
    fail_fill = PatternFill(start_color="FEE2E2", end_color="FEE2E2", fill_type="solid")
    untested_fill = PatternFill(start_color="FEF9C3", end_color="FEF9C3", fill_type="solid")
    na_fill = PatternFill(start_color="F1F5F9", end_color="F1F5F9", fill_type="solid")

    white_bold_font = Font(name="Calibri", size=11, bold=True, color="FFFFFF")
    title_font = Font(name="Calibri", size=14, bold=True, color="1E3A8A")
    bold_font = Font(name="Calibri", size=10, bold=True, color="0F172A")
    regular_font = Font(name="Calibri", size=10, color="0F172A")

    thin_side = Side(style="thin", color="CBD5E1")
    border_all = Border(left=thin_side, right=thin_side, top=thin_side, bottom=thin_side)

    align_center = Alignment(horizontal="center", vertical="center", wrap_text=True)
    align_left_top = Alignment(horizontal="left", vertical="top", wrap_text=True)
    align_left_mid = Alignment(horizontal="left", vertical="center", wrap_text=True)

    # =========================================================================
    # SHEET 1: TEST REPORT
    # =========================================================================
    ws_report = wb.active
    ws_report.title = "TEST REPORT"
    ws_report.views.sheetView[0].showGridLines = True

    ws_report["A1"] = "Project Name"
    ws_report["B1"] = "StudyPrep - Hệ thống Luyện thi TOEIC"
    ws_report["A2"] = "Creator"
    ws_report["B2"] = "Admin / QA Team"
    ws_report["A3"] = "Project Code"
    ws_report["B3"] = "STUDYPREP-2026"
    ws_report["A4"] = "Document Code"
    ws_report["B4"] = "TC-STUDYPREP-01"
    ws_report["A5"] = "Issue Date"
    ws_report["B5"] = "30/11/2026"

    for r in range(1, 6):
        ws_report[f"A{r}"].font = bold_font
        ws_report[f"A{r}"].fill = meta_label_fill
        ws_report[f"A{r}"].alignment = align_left_mid
        ws_report[f"A{r}"].border = border_all
        ws_report[f"B{r}"].font = title_font if r == 1 else regular_font
        ws_report[f"B{r}"].alignment = align_left_mid
        ws_report[f"B{r}"].border = border_all
        ws_report.row_dimensions[r].height = 22

    ws_report["A7"] = "Round 1 - Test Execution Summary"
    ws_report["A7"].font = title_font
    ws_report["A8"] = "Environment"
    ws_report["B8"] = "Windows 11 - Chrome / Edge Desktop & Mobile Responsive"
    ws_report["A8"].font = bold_font
    ws_report["A8"].fill = meta_label_fill
    ws_report["A8"].border = border_all
    ws_report["B8"].font = regular_font
    ws_report["B8"].border = border_all

    # Table starts at row 10: Col A = Status / Screen, Cols B..W = Screens, Col X = Total
    screen_names = [s[0] for s in SCREENS_DATA]
    ws_report.cell(row=10, column=1, value="Result \\ Screen")
    for idx, s_name in enumerate(screen_names, start=2):
        ws_report.cell(row=10, column=idx, value=s_name)
    total_col_idx = len(screen_names) + 2
    ws_report.cell(row=10, column=total_col_idx, value="Total")

    ws_report.row_dimensions[10].height = 38
    for c_idx in range(1, total_col_idx + 1):
        cell = ws_report.cell(row=10, column=c_idx)
        cell.font = white_bold_font
        cell.fill = header_fill
        cell.alignment = align_center
        cell.border = border_all

    statuses: List[Tuple[str, PatternFill]] = [
        ("Pass", pass_fill),
        ("Fail", fail_fill),
        ("Untested", untested_fill),
        ("N/A", na_fill),
        ("Total", summary_total_fill),
    ]

    for r_offset, (status_label, row_fill) in enumerate(statuses):
        row_num = 11 + r_offset
        ws_report.row_dimensions[row_num].height = 22
        lbl_cell = ws_report.cell(row=row_num, column=1, value=status_label)
        lbl_cell.font = bold_font
        lbl_cell.fill = row_fill
        lbl_cell.alignment = align_left_mid
        lbl_cell.border = border_all

        for idx in range(len(screen_names)):
            col_idx = idx + 2
            col_letter = get_column_letter(col_idx)
            cell = ws_report.cell(row=row_num, column=col_idx)
            if status_label == "Total":
                cell.value = f"=SUM({col_letter}11:{col_letter}14)"
                cell.font = bold_font
                cell.fill = summary_total_fill
            else:
                cell.value = (
                    f'=COUNTIFS(\'Test Cases\'!$B$10:$B$2000, {col_letter}$10, '
                    f'\'Test Cases\'!$J$10:$J$2000, $A{row_num})'
                )
                cell.font = regular_font
            cell.alignment = align_center
            cell.border = border_all

        # Grand Total column
        last_screen_col = get_column_letter(total_col_idx - 1)
        tot_cell = ws_report.cell(row=row_num, column=total_col_idx)
        tot_cell.value = f"=SUM(B{row_num}:{last_screen_col}{row_num})"
        tot_cell.font = bold_font
        tot_cell.fill = summary_total_fill if status_label == "Total" else row_fill
        tot_cell.alignment = align_center
        tot_cell.border = border_all

    ws_report.column_dimensions["A"].width = 22
    for c_idx in range(2, total_col_idx + 1):
        ws_report.column_dimensions[get_column_letter(c_idx)].width = 20

    # =========================================================================
    # SHEET 2: Test History
    # =========================================================================
    ws_history = wb.create_sheet(title="Test History")
    ws_history["A1"] = "NHẬT KÝ VIẾT & CHẠY TEST - HỆ THỐNG STUDYPREP"
    ws_history["A1"].font = title_font

    hist_headers = ["Tester", "Date", "Complete status", "History", "Note"]
    ws_history.row_dimensions[3].height = 26
    for c_idx, h_text in enumerate(hist_headers, start=1):
        cell = ws_history.cell(row=3, column=c_idx, value=h_text)
        cell.font = white_bold_font
        cell.fill = header_fill
        cell.alignment = align_center
        cell.border = border_all

    hist_rows = [
        (
            "Admin / QA Team",
            "30/11/2026",
            "In Progress (Created)",
            f"Khởi tạo bộ Test Case chuẩn hóa phủ kín {len(screen_names)} màn hình thực tế của cả phân hệ Học viên và Quản trị (Admin).",
            "Bao phủ 3 nhóm Category (UI, Functional, Non-Functional) và 4 kịch bản [Happy], [Unhappy], [Normal], [Abnormal].",
        ),
        (
            "Admin / QA Team",
            "30/11/2026",
            "Pending Execution",
            "Cấu hình công thức tổng hợp động COUNTIFS trên sheet TEST REPORT và Data Validation dropdown trên cột Test Result.",
            "Sẵn sàng cho Round 1 trên Windows 11 - Chrome / Edge Desktop & Mobile Responsive.",
        ),
    ]

    for r_idx, row_vals in enumerate(hist_rows, start=4):
        ws_history.row_dimensions[r_idx].height = 36
        for c_idx, val in enumerate(row_vals, start=1):
            cell = ws_history.cell(row=r_idx, column=c_idx, value=val)
            cell.font = regular_font
            cell.alignment = align_left_mid if c_idx >= 4 else align_center
            cell.border = border_all

    hist_widths = [20, 14, 22, 58, 52]
    for c_idx, w in enumerate(hist_widths, start=1):
        ws_history.column_dimensions[get_column_letter(c_idx)].width = w

    # =========================================================================
    # SHEET 3: Test Cases
    # =========================================================================
    ws_tc = wb.create_sheet(title="Test Cases")
    ws_tc["A1"] = "STUDYPREP - DANH SÁCH TEST CASE CHI TIẾT"
    ws_tc["A1"].font = title_font
    ws_tc["A2"] = "Project Code: STUDYPREP-2026 | Document Code: TC-STUDYPREP-01 | Issue Date: 30/11/2026"
    ws_tc["A2"].font = regular_font

    # Summary block I3:K7 (I = label, J = formula, K = % ratio)
    ws_tc["I2"] = "REPORT"
    ws_tc["J2"] = "Count"
    ws_tc["K2"] = "Rate"
    for col_l in ("I", "J", "K"):
        c = ws_tc[f"{col_l}2"]
        c.font = white_bold_font
        c.fill = sub_header_fill
        c.alignment = align_center
        c.border = border_all

    summary_rows = [
        (3, "Pass", '=COUNTIF(J10:J2000, "Pass")', pass_fill),
        (4, "Fail", '=COUNTIF(J10:J2000, "Fail")', fail_fill),
        (5, "Untested", '=COUNTIF(J10:J2000, "Untested")', untested_fill),
        (6, "N/A", '=COUNTIF(J10:J2000, "N/A")', na_fill),
        (7, "Total", "=COUNTA(F10:F2000)", summary_total_fill),
    ]
    for r_num, lbl, formula, fill in summary_rows:
        c_lbl = ws_tc[f"I{r_num}"]
        c_lbl.value = lbl
        c_lbl.font = bold_font
        c_lbl.fill = fill
        c_lbl.alignment = align_left_mid
        c_lbl.border = border_all

        c_val = ws_tc[f"J{r_num}"]
        c_val.value = formula
        c_val.font = bold_font if lbl == "Total" else regular_font
        c_val.fill = fill
        c_val.alignment = align_center
        c_val.border = border_all

        c_rate = ws_tc[f"K{r_num}"]
        c_rate.value = f"=IF($J$7=0, 0, J{r_num}/$J$7)"
        c_rate.number_format = "0.0%"
        c_rate.font = bold_font if lbl == "Total" else regular_font
        c_rate.fill = fill
        c_rate.alignment = align_center
        c_rate.border = border_all

    # Row 9 Header (exact 11 columns)
    tc_headers = [
        "ID",
        "Screen",
        "Module",
        "Category",
        "Priority",
        "Name",
        "Precondition",
        "Steps",
        "Expected Result",
        "Test Result",
        "Actual Result",
    ]
    ws_tc.row_dimensions[9].height = 28
    for c_idx, h_text in enumerate(tc_headers, start=1):
        cell = ws_tc.cell(row=9, column=c_idx, value=h_text)
        cell.font = white_bold_font
        cell.fill = header_fill
        cell.alignment = align_center
        cell.border = border_all

    # Populate Test Cases starting at Row 10
    tc_id = 1
    current_row = 10
    category_counts: Dict[str, int] = {"UI": 0, "Functional": 0, "Non-Functional": 0}

    for screen_name, module_name, cases in SCREENS_DATA:
        for category, priority, name, precondition, steps, expected in cases:
            category_counts[category] = category_counts.get(category, 0) + 1
            row_values = [
                tc_id,
                screen_name,
                module_name,
                category,
                priority,
                name,
                precondition,
                steps,
                expected,
                "Untested",
                "",
            ]
            row_fill = zebra_fill if tc_id % 2 == 0 else PatternFill(fill_type=None)

            for c_idx, val in enumerate(row_values, start=1):
                cell = ws_tc.cell(row=current_row, column=c_idx, value=val)
                cell.font = bold_font if c_idx == 1 else regular_font
                cell.border = border_all
                if c_idx in (1, 4, 5, 10):
                    cell.alignment = align_center
                elif c_idx in (2, 3):
                    cell.alignment = align_left_mid
                else:
                    cell.alignment = align_left_top

                if c_idx == 10:
                    cell.fill = untested_fill
                elif row_fill.fill_type is not None:
                    cell.fill = row_fill

            # Estimate row height cleanly based on line count in Steps / Expected Result
            line_count = max(
                steps.count("\n") + 1,
                len(expected) // 48 + 1,
                len(name) // 42 + 1,
                2,
            )
            ws_tc.row_dimensions[current_row].height = min(130, max(28, line_count * 15))

            tc_id += 1
            current_row += 1

    last_data_row = current_row - 1

    # Data Validation dropdown on Test Result (J10:J{last_data_row})
    dv = DataValidation(
        type="list",
        formula1='"Pass,Fail,Untested,N/A"',
        allow_blank=False,
        showDropDown=False,
    )
    dv.error = "Giá trị không hợp lệ. Vui lòng chọn Pass, Fail, Untested hoặc N/A."
    dv.errorTitle = "Invalid Test Result"
    ws_tc.add_data_validation(dv)
    dv.add(f"J10:J{last_data_row}")

    # Freeze panes & AutoFilter
    ws_tc.freeze_panes = "A10"
    ws_tc.auto_filter.ref = f"A9:K{last_data_row}"

    # Column widths for Test Cases
    tc_widths = [7, 28, 22, 16, 11, 44, 34, 50, 48, 14, 28]
    for c_idx, w in enumerate(tc_widths, start=1):
        ws_tc.column_dimensions[get_column_letter(c_idx)].width = w

    os.makedirs(os.path.dirname(output_path), exist_ok=True)
    wb.save(output_path)

    return len(SCREENS_DATA), tc_id - 1


if __name__ == "__main__":
    out_file = os.path.join("docs", "StudyPrep_TestCases_Report.xlsx")
    total_screens, total_cases = build_workbook(out_file)
    print(f"Generated: {out_file}")
    print(f"Total Screens: {total_screens}")
    print(f"Total Test Cases: {total_cases}")
