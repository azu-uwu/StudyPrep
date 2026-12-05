#!/usr/bin/env python3
"""
Generate StudyPrep QA Test Cases & Test Report Excel workbook
matching the exact 3-sheet template structure (1 sheet per screen):
    docs/StudyPrep_TestCases_Report.xlsx

Sheets:
1. TEST REPORT   - Project header (rows 1-5) + Round 1 summary table (rows 8-14)
2. Test History  - Vietnamese QA authoring & execution log
3. register      - 90 detailed manual test cases for the Register screen (/register)
"""

from __future__ import annotations

import os
from typing import Dict, List, Tuple

import openpyxl
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.datavalidation import DataValidation

OUTPUT_PATH = os.path.join("docs", "StudyPrep_TestCases_Report.xlsx")

# (Category, Priority, Name, Precondition, Steps, Expected Result)
TestCaseRow = Tuple[str, str, str, str, str, str]


def build_register_test_cases() -> List[TestCaseRow]:
    """
    90 manual test cases for screen `register` (resources/views/auth/register.blade.php
    + app/Http/Controllers/AuthController.php), applying ISTQB manual techniques:
    - Equivalence Partitioning
    - Boundary Value Analysis
    - Decision Table & State Transition
    - Error Guessing & Exploratory Testing
    """
    cases: List[TestCaseRow] = [
        # =====================================================================
        # NHÓM 1: UI (22 cases)
        # =====================================================================
        ("UI", "Medium", "[Normal] Kiểm tra tiêu đề trình duyệt (<title>) và favicon trang Đăng ký",
         "Người dùng chưa đăng nhập, mở trình duyệt Chrome/Edge.",
         "1. Truy cập URL /register.\n2. Quan sát tiêu đề tab trình duyệt và biểu tượng favicon.",
         "Tab trình duyệt hiển thị đúng 'Tạo tài khoản mới | StudyPrep' và favicon.svg hiển thị sắc nét."),

        ("UI", "Medium", "[Normal] Kiểm tra hiển thị logo StudyPREP ở cột trái màn hình Đăng ký",
         "Người dùng đang ở màn hình /register trên Desktop (1920x1080).",
         "1. Quan sát góc trên bên trái của card đăng ký (.auth-left).\n2. Kiểm tra ảnh logo (images/logo.svg).",
         "Logo StudyPREP hiển thị rõ nét, kích thước 152px, không bị vỡ ảnh (broken image) hay lệch lề."),

        ("UI", "Medium", "[Normal] Kiểm tra tiêu đề chính (H1) và đoạn mô tả dưới logo",
         "Người dùng đang ở màn hình /register.",
         "1. Quan sát phần chữ bên dưới logo StudyPREP.",
         "Hiển thị đúng tiêu đề H1 'Tạo tài khoản mới!' (font Nunito đậm 30px) và mô tả 'Vui lòng nhập thông tin để bắt đầu hành trình học tập cùng bạn.'."),

        ("UI", "Medium", "[Normal] Kiểm tra hiển thị nút 'Đăng ký bằng Google' kèm SVG logo Google 4 màu",
         "Người dùng đang ở màn hình /register.",
         "1. Quan sát nút Đăng ký bằng Google phía trên đường phân cách.\n2. Kiểm tra màu nền, viền và biểu tượng chữ G 4 màu.",
         "Nút full-width cao 48px, bo góc 14px, icon Google 4 màu căn thẳng hàng với chữ 'Đăng ký bằng Google'."),

        ("UI", "Low", "[Normal] Kiểm tra đường phân cách 'HOẶC ĐĂNG KÝ BẰNG EMAIL'",
         "Người dùng đang ở màn hình /register.",
         "1. Quan sát khu vực giữa nút Google và ô nhập Họ tên.",
         "Hiển thị 2 đường kẻ ngang cân đối hai bên dòng chữ in hoa 'HOẶC ĐĂNG KÝ BẰNG EMAIL'."),

        ("UI", "Medium", "[Normal] Kiểm tra placeholder và icon SVG của trường Họ tên (name)",
         "Người dùng đang ở màn hình /register.",
         "1. Quan sát ô nhập đầu tiên trong form.\n2. Kiểm tra biểu tượng hình người bên trái và chữ gợi ý.",
         "Ô nhập hiển thị icon người bên trái và placeholder 'Họ tên của bạn', khoảng cách chữ không đè lên icon."),

        ("UI", "Medium", "[Normal] Kiểm tra placeholder và icon SVG của trường Email (email)",
         "Người dùng đang ở màn hình /register.",
         "1. Quan sát ô nhập thứ hai trong form.\n2. Kiểm tra biểu tượng @ bên trái và chữ gợi ý.",
         "Ô nhập hiển thị icon @ bên trái và placeholder 'Nhập email của bạn', chữ không bị đè lên icon."),

        ("UI", "Medium", "[Normal] Kiểm tra placeholder, icon khóa và nút mắt ẩn/hiện của trường Mật khẩu (password)",
         "Người dùng đang ở màn hình /register.",
         "1. Quan sát ô nhập thứ ba trong form.\n2. Kiểm tra icon khóa bên trái, placeholder và icon mắt bên phải.",
         "Ô nhập hiển thị icon khóa bên trái, placeholder 'Nhập mật khẩu (tối thiểu 8 ký tự)', ký tự nhập vào mặc định bị che (type='password') và có nút icon mắt bên phải."),

        ("UI", "High", "[Happy] Kiểm tra tương tác bật/tắt icon mắt ẩn/hiện mật khẩu",
         "Người dùng đang ở /register và đã nhập 'MatKhau123' vào ô password.",
         "1. Nhấn vào nút icon mắt ở bên phải ô Mật khẩu.\n2. Quan sát giá trị hiển thị và thuộc tính aria-pressed.\n3. Nhấn lại icon mắt lần nữa.",
         "Lần 1: mật khẩu hiển thị rõ dạng text, icon chuyển sang mắt gạch chéo. Lần 2: mật khẩu bị che lại dạng chấm tròn."),

        ("UI", "Medium", "[Normal] Kiểm tra hiệu ứng focus-within khi click vào từng ô nhập liệu",
         "Người dùng đang ở /register.",
         "1. Click lần lượt vào ô Họ tên, Email và Mật khẩu.",
         "Ô đang focus chuyển nền trắng #FFFFFF, viền sáng xanh #0057BF kèm vòng hào quang nhẹ, không làm giật layout."),

        ("UI", "Medium", "[Normal] Kiểm tra hiệu ứng hover và active của nút 'ĐĂNG KÝ'",
         "Người dùng đang ở /register.",
         "1. Di chuột (hover) lên nút ĐĂNG KÝ.\n2. Nhấn giữ chuột (active) trên nút ĐĂNG KÝ.",
         "Nút ĐĂNG KÝ full-width cao 48px, chữ trắng in đậm, có phản hồi thị giác rõ ràng khi hover/nhấn."),

        ("UI", "Medium", "[Normal] Kiểm tra thứ tự di chuyển bằng phím Tab (Tab Index) trên form Đăng ký",
         "Người dùng đang ở /register, không dùng chuột.",
         "1. Nhấn phím Tab liên tiếp để đi qua: nút Google -> Họ tên -> Email -> Mật khẩu -> icon mắt -> nút ĐĂNG KÝ -> link Trang chủ -> nút Đăng nhập.",
         "Con trỏ focus di chuyển tuần tự hợp lý từ trên xuống dưới, trái sang phải, không bị kẹt hay nhảy cóc."),

        ("UI", "Medium", "[Normal] Kiểm tra hiển thị cột phải màu xanh (.auth-right) trên Desktop",
         "Màn hình Desktop độ phân giải 1920x1080.",
         "1. Quan sát cột bên phải (chiếm 40% chiều rộng card) tại /register.",
         "Nền xanh #0076FE, góc trên phải có link '← Trang chủ', giữa cột hiển thị chữ vàng 'Get Started', dòng 'Đã có tài khoản?' và nút viền vàng 'Đăng nhập'."),

        ("UI", "Medium", "[Normal] Kiểm tra hiệu ứng hover của nút 'Đăng nhập' ở cột phải",
         "Màn hình Desktop tại /register.",
         "1. Di chuột lên nút 'Đăng nhập' viền vàng ở cột phải.",
         "Nền nút chuyển sang màu vàng #FFD700, chữ chuyển sang xanh đậm #0053BF mượt mà."),

        ("UI", "High", "[Unhappy] Kiểm tra hiển thị viền đỏ và thông báo lỗi inline dưới từng trường khi validation thất bại",
         "Người dùng ở /register và nhấn ĐĂNG KÝ khi để trống cả 3 trường.",
         "1. Để trống Họ tên, Email, Mật khẩu.\n2. Nhấn ĐĂNG KÝ.\n3. Quan sát màu viền (.has-error) và dòng chữ lỗi (.sp-caption--error).",
         "Cả 3 ô nhập đều đổi viền sang đỏ #BA1A1A, bên dưới mỗi ô hiển thị đúng thông báo lỗi tiếng Việt màu đỏ rõ ràng."),

        ("UI", "Medium", "[Normal] Kiểm tra giữ lại dữ liệu đã nhập (old input) cho Họ tên và Email khi submit lỗi",
         "Người dùng nhập Họ tên và Email hợp lệ, nhập Mật khẩu chỉ 4 ký tự.",
         "1. Nhập 'Nguyễn Văn A', 'vana@gmail.com', mật khẩu '1234'.\n2. Nhấn ĐĂNG KÝ.",
         "Trang load lại báo lỗi ở ô Mật khẩu, nhưng ô Họ tên và Email vẫn giữ nguyên giá trị đã nhập trước đó; ô Mật khẩu được xóa trắng để bảo mật."),

        ("UI", "High", "[Normal] Kiểm tra Responsive giao diện trên Desktop 1920x1080 và Laptop 1366x768",
         "Mở DevTools chuyển sang độ phân giải 1920x1080 và 1366x768.",
         "1. Mở /register ở 2 độ phân giải trên.\n2. Kiểm tra bố cục 2 cột 60/40 và thanh cuộn ngang.",
         "Card max-width 960px căn giữa đẹp mắt, không xuất hiện thanh cuộn ngang, các phần tử cân đối."),

        ("UI", "High", "[Normal] Kiểm tra Responsive giao diện trên Tablet (768x1024)",
         "Mở DevTools ở kích thước 768x1024.",
         "1. Mở /register và kiểm tra bố cục 2 cột tại mốc 768px.",
         "Các trường nhập liệu và nút bấm không bị cắt chữ hoặc tràn khỏi khung card."),

        ("UI", "High", "[Normal] Kiểm tra Responsive giao diện trên Mobile (375x812)",
         "Mở DevTools ở kích thước 375x812 (iPhone).",
         "1. Mở /register.\n2. Kiểm tra hiển thị card, cột phải và thanh cuộn ngang.",
         "Card chuyển sang 1 cột full-screen (.auth-right ẩn đi theo @media max-width: 767px), padding gọn gàng, không có thanh cuộn ngang."),

        ("UI", "Medium", "[Normal] Kiểm tra Responsive màn hình siêu nhỏ (320x568)",
         "Mở DevTools ở kích thước 320x568.",
         "1. Mở /register.\n2. Kiểm tra tiêu đề, placeholder và nút bấm.",
         "Áp dụng rule max-width: 479px (padding 20px, title 24px), chữ không bị tràn hay chồng chéo."),

        ("UI", "Low", "[Abnormal] Kiểm tra giao diện khi nhập chuỗi tên rất dài vào ô Họ tên (tràn khung)",
         "Người dùng đang ở /register.",
         "1. Nhập chuỗi 200 ký tự liên tục không dấu cách vào ô Họ tên.\n2. Quan sát ô input.",
         "Chữ cuộn ngang bên trong input bình thường, không làm phình rộng cột form hay vỡ card."),

        ("UI", "Low", "[Normal] Kiểm tra khả năng thu phóng trình duyệt (Zoom 125% / 150%) trên Desktop",
         "Trình duyệt Chrome tại /register.",
         "1. Nhấn Ctrl + để phóng to trang lên 125% và 150%.\n2. Kiểm tra khả năng cuộn và thao tác các nút.",
         "Các trường vẫn dễ nhìn, có thể cuộn dọc mượt mà để nhấn nút ĐĂNG KÝ."),

        # =====================================================================
        # NHÓM 2: FUNCTIONAL - TRƯỜNG HỌ TÊN (`name`) (12 cases)
        # =====================================================================
        ("Functional", "High", "[Happy] [Name] Đăng ký thành công với họ tên tiếng Việt có dấu đầy đủ",
         "Chưa đăng nhập; email chưa tồn tại trong DB.",
         "1. Nhập Họ tên: 'Nguyễn Hoàng Mỹ Linh'.\n2. Nhập Email hợp lệ và Mật khẩu >= 8 ký tự.\n3. Nhấn ĐĂNG KÝ.",
         "Đăng ký thành công, trường full_name trong bảng users lưu chính xác chuỗi UTF-8 'Nguyễn Hoàng Mỹ Linh'."),

        ("Functional", "Medium", "[Happy] [Name] Đăng ký thành công với họ tên tiếng Anh",
         "Chưa đăng nhập; email mới.",
         "1. Nhập Họ tên: 'Johnathan Doe'.\n2. Nhập Email hợp lệ và Mật khẩu >= 8 ký tự.\n3. Nhấn ĐĂNG KÝ.",
         "Đăng ký thành công, lưu đúng 'Johnathan Doe' vào CSDL."),

        ("Functional", "Medium", "[Normal] [Name] Đăng ký với họ tên ngắn 2 ký tự (biên dưới hợp lệ)",
         "Chưa đăng nhập; email mới.",
         "1. Nhập Họ tên: 'An'.\n2. Nhập Email và Mật khẩu hợp lệ.\n3. Nhấn ĐĂNG KÝ.",
         "Hệ thống chấp nhận tên ngắn 2 ký tự và tạo tài khoản thành công."),

        ("Functional", "Medium", "[Normal] [Name] Đăng ký với họ tên có khoảng trắng dư ở đầu và cuối",
         "Chưa đăng nhập; email mới.",
         "1. Nhập Họ tên: '   Trần Minh Tuấn   '.\n2. Nhập Email và Mật khẩu hợp lệ.\n3. Nhấn ĐĂNG KÝ.",
         "Middleware TrimStrings tự động cắt khoảng trắng đầu/cuối, lưu 'Trần Minh Tuấn' vào DB."),

        ("Functional", "Medium", "[Normal] [Name] Đăng ký với họ tên dài 50 ký tự",
         "Chưa đăng nhập; email mới.",
         "1. Nhập Họ tên dài đúng 50 ký tự.\n2. Nhập Email và Mật khẩu hợp lệ.\n3. Nhấn ĐĂNG KÝ.",
         "Đăng ký thành công, hiển thị đầy đủ trên hồ sơ cá nhân."),

        ("Functional", "Medium", "[Normal] [Name] Đăng ký với họ tên dài đúng 255 ký tự (biên trên max:255)",
         "Chưa đăng nhập; email mới.",
         "1. Nhập chuỗi hợp lệ dài đúng 255 ký tự vào ô Họ tên.\n2. Nhập Email và Mật khẩu hợp lệ.\n3. Nhấn ĐĂNG KÝ.",
         "Thỏa mãn rule max:255 trong AuthController, tạo tài khoản thành công."),

        ("Functional", "High", "[Unhappy] [Name] Bỏ trống trường Họ tên khi đăng ký",
         "Người dùng đang ở /register.",
         "1. Để trống ô Họ tên.\n2. Nhập Email và Mật khẩu hợp lệ.\n3. Nhấn ĐĂNG KÝ.",
         "Không tạo tài khoản; hiển thị thông báo lỗi 'Vui lòng nhập họ tên.' dưới ô Họ tên."),

        ("Functional", "High", "[Unhappy] [Name] Chỉ nhập toàn dấu cách ('     ') vào trường Họ tên",
         "Người dùng đang ở /register.",
         "1. Nhập 5 dấu cách vào ô Họ tên.\n2. Nhập Email và Mật khẩu hợp lệ.\n3. Nhấn ĐĂNG KÝ.",
         "TrimStrings chuyển thành rỗng, hệ thống báo lỗi 'Vui lòng nhập họ tên.'."),

        ("Functional", "Medium", "[Abnormal] [Name] Nhập Họ tên vượt quá biên 256 ký tự (max:255 + 1)",
         "Người dùng đang ở /register.",
         "1. Nhập chuỗi dài 256 ký tự vào ô Họ tên.\n2. Nhập Email và Mật khẩu hợp lệ.\n3. Nhấn ĐĂNG KÝ.",
         "Validation chặn lại và báo lỗi vượt quá 255 ký tự, không lỗi SQL Truncation 500."),

        ("Functional", "Low", "[Abnormal] [Name] Nhập Họ tên dài 500 ký tự kèm Emoji (🎓🔥)",
         "Người dùng đang ở /register.",
         "1. Dán chuỗi 500 ký tự có chứa emoji vào ô Họ tên.\n2. Nhập Email, Mật khẩu hợp lệ và nhấn ĐĂNG KÝ.",
         "Hệ thống từ chối với lỗi validation giới hạn độ dài, không xảy ra lỗi HTTP 500."),

        ("Functional", "Low", "[Abnormal] [Name] Nhập Họ tên chỉ gồm chữ số và ký tự đặc biệt ('123456 @#$%^&*')",
         "Người dùng đang ở /register.",
         "1. Nhập '123456 @#$%^&*' vào ô Họ tên.\n2. Nhập Email, Mật khẩu hợp lệ và nhấn ĐĂNG KÝ.",
         "Hệ thống xử lý theo rule ['required','string','max:255'] (lưu an toàn hoặc cảnh báo nếu có rule chặt hơn), không lỗi hệ thống."),

        ("Functional", "Medium", "[Abnormal] [Name] Nhập thẻ HTML ('<b>Nguyen Van A</b>') vào trường Họ tên",
         "Chưa đăng nhập; email mới.",
         "1. Nhập '<b>Nguyen Van A</b>' vào ô Họ tên.\n2. Nhập Email, Mật khẩu hợp lệ và nhấn ĐĂNG KÝ.\n3. Kiểm tra hiển thị tên sau khi đăng nhập.",
         "Blade {{ }} tự động escape thẻ HTML thành văn bản thuần, không bị in đậm hay chạy mã HTML."),

        # =====================================================================
        # NHÓM 2: FUNCTIONAL - TRƯỜNG EMAIL (`email`) (16 cases)
        # =====================================================================
        ("Functional", "High", "[Happy] [Email] Đăng ký thành công với định dạng email phổ biến (@gmail.com)",
         "Email hocvien01@gmail.com chưa tồn tại trong bảng users.",
         "1. Nhập Họ tên hợp lệ.\n2. Nhập Email: 'hocvien01@gmail.com'.\n3. Nhập Mật khẩu >= 8 ký tự và nhấn ĐĂNG KÝ.",
         "Đăng ký thành công, lưu đúng email và user_name = 'hocvien01@gmail.com'."),

        ("Functional", "Medium", "[Happy] [Email] Đăng ký thành công với email tên miền phụ giáo dục (.edu.vn)",
         "Email sv01@st.hcmuaf.edu.vn chưa tồn tại.",
         "1. Nhập Họ tên, Email 'sv01@st.hcmuaf.edu.vn', Mật khẩu hợp lệ.\n2. Nhấn ĐĂNG KÝ.",
         "Hệ thống chấp nhận tên miền nhiều cấp và tạo tài khoản thành công."),

        ("Functional", "Medium", "[Happy] [Email] Đăng ký thành công với email chứa dấu chấm, gạch dưới và dấu '+'",
         "Email my.linh_2026+toeic@gmail.com chưa tồn tại.",
         "1. Nhập Họ tên, Email 'my.linh_2026+toeic@gmail.com', Mật khẩu hợp lệ.\n2. Nhấn ĐĂNG KÝ.",
         "Hệ thống chấp nhận ký tự hợp lệ theo chuẩn RFC email và tạo tài khoản thành công."),

        ("Functional", "Medium", "[Normal] [Email] Đăng ký với email có khoảng trắng thừa ở hai đầu",
         "Email testtrim@gmail.com chưa tồn tại.",
         "1. Nhập Email: '  testtrim@gmail.com  '.\n2. Nhập Họ tên, Mật khẩu hợp lệ và nhấn ĐĂNG KÝ.",
         "Hệ thống tự trim khoảng trắng và đăng ký thành công với 'testtrim@gmail.com'."),

        ("Functional", "Medium", "[Normal] [Email] Đăng ký với email viết hoa chữ cái đầu ('HocVien@Gmail.Com')",
         "Email hocvien@gmail.com chưa tồn tại.",
         "1. Nhập Email: 'HocVien@Gmail.Com'.\n2. Nhập Họ tên, Mật khẩu hợp lệ và nhấn ĐĂNG KÝ.",
         "Tạo tài khoản thành công; kiểm tra việc đăng nhập lại bằng chữ thường hoặc chữ hoa hoạt động nhất quán."),

        ("Functional", "High", "[Unhappy] [Email] Bỏ trống trường Email khi đăng ký",
         "Người dùng đang ở /register.",
         "1. Nhập Họ tên và Mật khẩu hợp lệ.\n2. Để trống ô Email.\n3. Nhấn ĐĂNG KÝ.",
         "Không tạo tài khoản; hiển thị thông báo lỗi 'Vui lòng nhập email.'."),

        ("Functional", "High", "[Unhappy] [Email] Nhập Email thiếu ký tự '@' ('nguyenvana.gmail.com')",
         "Người dùng đang ở /register.",
         "1. Nhập Email: 'nguyenvana.gmail.com'.\n2. Nhập Họ tên, Mật khẩu hợp lệ và nhấn ĐĂNG KÝ.",
         "HTML5 type='email' hoặc Laravel validation chặn lại với thông báo 'Email không hợp lệ.'."),

        ("Functional", "High", "[Unhappy] [Email] Nhập Email thiếu phần tên miền sau '@' ('nguyenvana@')",
         "Người dùng đang ở /register.",
         "1. Nhập Email: 'nguyenvana@'.\n2. Nhập Họ tên, Mật khẩu hợp lệ và nhấn ĐĂNG KÝ.",
         "Hệ thống báo lỗi 'Email không hợp lệ.', không lưu vào DB."),

        ("Functional", "Medium", "[Unhappy] [Email] Nhập Email thiếu phần tên trước '@' ('@gmail.com')",
         "Người dùng đang ở /register.",
         "1. Nhập Email: '@gmail.com'.\n2. Nhập Họ tên, Mật khẩu hợp lệ và nhấn ĐĂNG KÝ.",
         "Hệ thống báo lỗi 'Email không hợp lệ.'."),

        ("Functional", "Medium", "[Unhappy] [Email] Nhập Email không có đuôi tên miền cấp 1 ('test@localhost' hoặc 'test@domain')",
         "Người dùng đang ở /register.",
         "1. Nhập Email: 'test@domain'.\n2. Nhấn ĐĂNG KÝ.",
         "Validation kiểm tra định dạng email chuẩn (hoặc DNS/RFC) theo cấu hình và phản hồi phù hợp."),

        ("Functional", "Medium", "[Unhappy] [Email] Nhập Email chứa khoảng trắng ở giữa ('hoc vien@gmail.com')",
         "Người dùng đang ở /register.",
         "1. Nhập Email: 'hoc vien@gmail.com'.\n2. Nhấn ĐĂNG KÝ.",
         "Hệ thống báo lỗi 'Email không hợp lệ.'."),

        ("Functional", "Medium", "[Unhappy] [Email] Nhập Email có 2 ký tự '@' ('hocvien@@gmail.com')",
         "Người dùng đang ở /register.",
         "1. Nhập Email: 'hocvien@@gmail.com'.\n2. Nhấn ĐĂNG KÝ.",
         "Hệ thống báo lỗi 'Email không hợp lệ.'."),

        ("Functional", "High", "[Unhappy] [Email] Đăng ký bằng Email đã tồn tại trong CSDL (unique:users,email)",
         "Trong bảng users đã có email 'student@studyprep.vn'.",
         "1. Nhập Họ tên bất kỳ.\n2. Nhập Email: 'student@studyprep.vn'.\n3. Nhập Mật khẩu hợp lệ và nhấn ĐĂNG KÝ.",
         "Bị từ chối; hiển thị thông báo 'Email đã được đăng ký.' dưới ô Email, không tạo user trùng."),

        ("Functional", "Medium", "[Unhappy] [Email] Đăng ký bằng Email trùng nhưng khác chữ hoa/thường ('STUDENT@StudyPrep.vn')",
         "Trong bảng users đã có 'student@studyprep.vn'.",
         "1. Nhập Email: 'STUDENT@StudyPrep.vn'.\n2. Nhấn ĐĂNG KÝ.",
         "Kiểm tra ràng buộc unique không phân biệt hoa/thường của MySQL/CSDL: báo lỗi 'Email đã được đăng ký.'."),

        ("Functional", "Medium", "[Abnormal] [Email] Nhập Email vượt quá 255 ký tự (biên 256+ ký tự)",
         "Người dùng đang ở /register.",
         "1. Nhập email dài 260 ký tự (ví dụ 250 chữ 'a' + '@gmail.com').\n2. Nhấn ĐĂNG KÝ.",
         "Validation max:255 chặn lại và trả về lỗi hợp lệ, không crash DB."),

        ("Functional", "Low", "[Abnormal] [Email] Nhập Email chứa ký tự tiếng Việt có dấu ('nguyễna@gmail.com')",
         "Người dùng đang ở /register.",
         "1. Nhập 'nguyễna@gmail.com' vào ô Email.\n2. Nhấn ĐĂNG KÝ.",
         "Validation từ chối với thông báo email không hợp lệ."),

        # =====================================================================
        # NHÓM 2: FUNCTIONAL - TRƯỜNG MẬT KHẨU (`password`) (15 cases)
        # =====================================================================
        ("Functional", "High", "[Happy] [Password] Đăng ký thành công với mật khẩu mạnh gồm chữ hoa, thường, số và ký tự đặc biệt",
         "Email mới chưa tồn tại.",
         "1. Nhập Họ tên và Email hợp lệ.\n2. Nhập Mật khẩu: 'StudyPrep@2026'.\n3. Nhấn ĐĂNG KÝ.",
         "Đăng ký thành công, chuyển hướng sang /luyen-tap."),

        ("Functional", "High", "[Normal] [Password] Kiểm tra giá trị biên đúng 8 ký tự (Password::min(8))",
         "Email mới chưa tồn tại.",
         "1. Nhập Họ tên và Email hợp lệ.\n2. Nhập Mật khẩu dài đúng 8 ký tự: '12345678'.\n3. Nhấn ĐĂNG KÝ.",
         "Thỏa mãn điều kiện tối thiểu 8 ký tự, đăng ký thành công."),

        ("Functional", "Medium", "[Normal] [Password] Kiểm tra biên trên hợp lệ 9 ký tự",
         "Email mới chưa tồn tại.",
         "1. Nhập Mật khẩu dài 9 ký tự: 'Abc123456'.\n2. Nhấn ĐĂNG KÝ.",
         "Đăng ký thành công."),

        ("Functional", "Medium", "[Normal] [Password] Kiểm tra mật khẩu dài 32 ký tự và 64 ký tự",
         "Email mới chưa tồn tại.",
         "1. Nhập Mật khẩu dài 64 ký tự hợp lệ.\n2. Nhấn ĐĂNG KÝ.",
         "Đăng ký thành công và đăng nhập lại được bằng đúng mật khẩu 64 ký tự đó."),

        ("Functional", "Low", "[Normal] [Password] Dán (Paste) mật khẩu từ Clipboard vào ô Mật khẩu",
         "Clipboard đang chứa chuỗi 'Pass@12345'.",
         "1. Click vào ô Mật khẩu và nhấn Ctrl+V.\n2. Nhấn icon mắt để kiểm tra giá trị đã dán.\n3. Nhấn ĐĂNG KÝ.",
         "Cho phép dán mật khẩu từ Clipboard, giá trị dán vào chính xác và đăng ký thành công."),

        ("Functional", "High", "[Unhappy] [Password] Bỏ trống trường Mật khẩu khi đăng ký",
         "Người dùng đang ở /register.",
         "1. Nhập Họ tên và Email hợp lệ.\n2. Để trống ô Mật khẩu.\n3. Nhấn ĐĂNG KÝ.",
         "Báo lỗi 'Vui lòng nhập mật khẩu.' dưới ô Mật khẩu."),

        ("Functional", "High", "[Unhappy] [Password] Kiểm tra giá trị biên dưới 7 ký tự (Password::min(8) - 1)",
         "Người dùng đang ở /register.",
         "1. Nhập Họ tên và Email hợp lệ.\n2. Nhập Mật khẩu 7 ký tự: '1234567'.\n3. Nhấn ĐĂNG KÝ.",
         "Validation từ chối và hiển thị thông báo mật khẩu phải có ít nhất 8 ký tự."),

        ("Functional", "Medium", "[Unhappy] [Password] Nhập mật khẩu chỉ có 1 ký tự ('a')",
         "Người dùng đang ở /register.",
         "1. Nhập 'a' vào ô Mật khẩu.\n2. Nhấn ĐĂNG KÝ.",
         "Hiển thị thông báo lỗi độ dài tối thiểu 8 ký tự."),

        ("Functional", "Medium", "[Unhappy] [Password] Nhập mật khẩu gồm 8 dấu cách liên tiếp ('        ')",
         "Người dùng đang ở /register.",
         "1. Nhập 8 dấu cách vào ô Mật khẩu.\n2. Nhập Họ tên, Email hợp lệ và nhấn ĐĂNG KÝ.",
         "Middleware TrimStrings (hoặc validation) xử lý chuỗi rỗng và từ chối với lỗi 'Vui lòng nhập mật khẩu.'."),

        ("Functional", "High", "[Happy] [Password] Kiểm tra mật khẩu được băm (Hash::make) trong CSDL, không lưu plain-text",
         "Đăng ký thành công 1 tài khoản mới với mật khẩu 'MySecret99'.",
         "1. Hoàn tất đăng ký trên /register.\n2. Truy vấn bảng users kiểm tra cột password_hash.",
         "Cột password_hash lưu chuỗi mã hóa Bcrypt/Argon2 ($2y$...), khác hoàn toàn chuỗi gốc 'MySecret99'."),

        ("Functional", "Medium", "[Normal] [Password] Kiểm tra đăng ký xong có thể đăng xuất và đăng nhập lại bằng đúng mật khẩu vừa tạo",
         "Vừa đăng ký thành công tài khoản mới.",
         "1. Nhấn Đăng xuất (/logout).\n2. Mở /login, nhập Email và Mật khẩu vừa đăng ký.\n3. Nhấn Đăng nhập.",
         "Đăng nhập lại thành công với đúng tài khoản vừa tạo."),

        ("Functional", "Low", "[Abnormal] [Password] Nhập mật khẩu quá dài (200 ký tự) kiểm tra giới hạn Bcrypt/Server",
         "Email mới chưa tồn tại.",
         "1. Nhập mật khẩu 200 ký tự.\n2. Nhấn ĐĂNG KÝ.",
         "Hệ thống xử lý an toàn không gây lỗi PHP/Bcrypt crash 500."),

        ("Functional", "Low", "[Abnormal] [Password] Nhập mật khẩu chứa ký tự Unicode tiếng Việt và Emoji ('MậtKhẩu🔑123')",
         "Email mới chưa tồn tại.",
         "1. Nhập 'MậtKhẩu🔑123' vào ô Mật khẩu.\n2. Nhấn ĐĂNG KÝ.",
         "Hệ thống xử lý UTF-8 ổn định, không lỗi encoding khi Hash::make()."),

        ("Functional", "Medium", "[Abnormal] [Password] Kiểm tra mật khẩu có khoảng trắng ở giữa ('mat khau 123')",
         "Email mới chưa tồn tại.",
         "1. Nhập 'mat khau 123' vào ô Mật khẩu.\n2. Nhấn ĐĂNG KÝ.",
         "Hash chuẩn xác theo chuỗi người dùng nhập và đăng nhập lại khớp."),

        ("Functional", "Medium", "[Unhappy] [Password] Nhập sai quy tắc đồng thời cả 3 trường (Name trống, Email sai, Password < 8 ký tự)",
         "Người dùng đang ở /register.",
         "1. Để trống Name, nhập Email 'abc', nhập Password '123'.\n2. Nhấn ĐĂNG KÝ.",
         "Hiển thị đồng thời đầy đủ 3 thông báo lỗi tương ứng dưới cả 3 ô nhập liệu."),

        # =====================================================================
        # NHÓM 2: FUNCTIONAL - LUỒNG NGHIỆP VỤ, GOOGLE OAUTH & ĐIỀU HƯỚNG (10 cases)
        # =====================================================================
        ("Functional", "High", "[Happy] Kiểm tra gán đúng role = 'student' và status = 'ACTIVE' khi tạo mới user",
         "Đăng ký tài khoản mới thành công qua /register.",
         "1. Thực hiện đăng ký qua form /register.\n2. Kiểm tra bản ghi trong bảng users.",
         "User mới có role = 'student', status = 'ACTIVE', user_name = email, full_name = name."),

        ("Functional", "High", "[Happy] Tự động đăng nhập (Auth::login) và chuyển hướng về /luyen-tap sau khi đăng ký",
         "Người dùng chưa đăng nhập, đang ở /register.",
         "1. Điền đầy đủ thông tin hợp lệ.\n2. Nhấn ĐĂNG KÝ.",
         "Tạo session đăng nhập hợp lệ, regenerate session ID và chuyển hướng HTTP 302 tới /luyen-tap kèm flash 'Đăng ký thành công!'."),

        ("Functional", "Medium", "[Happy] Nhấn phím Enter tại ô Mật khẩu để submit form Đăng ký",
         "Đã điền đủ Họ tên, Email, Mật khẩu hợp lệ.",
         "1. Đặt con trỏ ở ô Mật khẩu.\n2. Nhấn phím Enter trên bàn phím.",
         "Form được submit tương đương click nút ĐĂNG KÝ và tạo tài khoản thành công."),

        ("Functional", "Medium", "[Happy] Điều hướng sang trang Đăng nhập khi nhấn nút 'Đăng nhập' ở cột phải",
         "Đang ở màn hình /register trên Desktop.",
         "1. Nhấn nút 'Đăng nhập' ở panel xanh bên phải.",
         "Chuyển hướng chính xác tới đường dẫn /login."),

        ("Functional", "Medium", "[Happy] Điều hướng về trang chủ /luyen-tap khi nhấn link '← Trang chủ'",
         "Đang ở màn hình /register trên Desktop.",
         "1. Nhấn liên kết '← Trang chủ' ở góc trên bên phải.",
         "Chuyển hướng chính xác về /luyen-tap."),

        ("Functional", "Medium", "[Happy] Nhấn nút 'Đăng ký bằng Google' chuyển hướng tới luồng OAuth Google",
         "Đang ở /register, đã cấu hình route google.register.start.",
         "1. Nhấn nút 'Đăng ký bằng Google'.",
         "Điều hướng tới endpoint Google OAuth (accounts.google.com) hoặc xử lý OAuth tương ứng, không lỗi 404/500."),

        ("Functional", "Medium", "[Unhappy] Hiển thị lỗi Google/OTP khi callback Google thất bại hoặc người dùng hủy cấp quyền",
         "Người dùng bấm hủy ở màn hình đồng ý Google OAuth và quay về /register với session error 'google' hoặc 'otp'.",
         "1. Bắt đầu Đăng ký bằng Google.\n2. Chọn Cancel/Hủy trên Google.\n3. Quan sát màn hình /register.",
         "Hiển thị thông báo lỗi tại vùng @error('google') / @error('otp') phía trên nút Google, không crash trang."),

        ("Functional", "Medium", "[Normal] Kiểm tra người dùng mới đăng ký không thể truy cập trang /admin/dashboard",
         "Vừa đăng ký tài khoản mới (role = student).",
         "1. Sau khi đăng ký thành công, gõ URL /admin/dashboard trên thanh địa chỉ.",
         "Hệ thống từ chối truy cập (403 Forbidden), chứng minh user mới không bị cấp nhầm quyền Admin."),

        ("Functional", "Normal", "[Normal] Bảng quyết định: Name hợp lệ + Email trùng + Password hợp lệ -> Từ chối tạo user",
         "Đã có email duplicate@studyprep.vn trong CSDL.",
         "1. Nhập Name hợp lệ, Email 'duplicate@studyprep.vn', Password >= 8 ký tự.\n2. Nhấn ĐĂNG KÝ.",
         "Không tạo bản ghi mới, số lượng user trong bảng users giữ nguyên, báo lỗi Email đã được đăng ký."),

        ("Functional", "Normal", "[Normal] Bảng quyết định: Name hợp lệ + Email hợp lệ + Password 7 ký tự -> Từ chối tạo user",
         "Email mới chưa tồn tại.",
         "1. Nhập Name hợp lệ, Email mới hợp lệ, Password 7 ký tự.\n2. Nhấn ĐĂNG KÝ.",
         "Không tạo bản ghi mới, báo lỗi mật khẩu tối thiểu 8 ký tự."),

        # =====================================================================
        # NHÓM 3: NON-FUNCTIONAL - SECURITY, PERFORMANCE, CONCURRENCY (15 cases)
        # =====================================================================
        ("Non-Functional", "High", "[Unhappy] [RBAC] Người dùng đã đăng nhập (Học viên/Admin) truy cập /register bị chuyển hướng",
         "Đã đăng nhập với tài khoản Học viên hoặc Admin.",
         "1. Truy cập trực tiếp URL GET /register.\n2. Thử gửi POST /register.",
         "Middleware guest chặn lại và chuyển hướng về trang chủ (/luyen-tap hoặc /admin/dashboard)."),

        ("Non-Functional", "High", "[Abnormal] [Security] Kiểm tra chống XSS tại trường Họ tên (<script>alert('xss')</script>)",
         "Người dùng ở /register.",
         "1. Nhập '<script>alert(\"xss\")</script>' vào ô Họ tên, Email hợp lệ, Mật khẩu hợp lệ.\n2. Nhấn ĐĂNG KÝ và kiểm tra các trang hiển thị tên user.",
         "Không có hộp thoại alert nào chạy; payload bị vô hiệu hóa thành text thuần."),

        ("Non-Functional", "High", "[Abnormal] [Security] Kiểm tra chống XSS tại trường Email (<img src=x onerror=alert(1)>)",
         "Người dùng ở /register.",
         "1. Nhập '<img src=x onerror=alert(1)>@gmail.com' vào ô Email và submit.",
         "Validation email từ chối hoặc escape an toàn khi render lại old('email'), tuyệt đối không thực thi JS."),

        ("Non-Functional", "High", "[Abnormal] [Security] Kiểm tra chống SQL Injection ở tất cả 3 trường nhập liệu",
         "Người dùng ở /register.",
         "1. Nhập \"' OR '1'='1' -- \" vào ô Họ tên, Email, Mật khẩu và submit.",
         "Eloquent ORM parameterized query xử lý an toàn, không lộ lỗi SQL syntax hay vượt qua kiểm tra unique."),

        ("Non-Functional", "High", "[Unhappy] [Security] Gửi POST /register thiếu hoặc sai CSRF Token",
         "Dùng Postman/DevTools xóa input hidden _token rồi submit form.",
         "1. Xóa trường _token trong DOM form /register.\n2. Nhấn ĐĂNG KÝ.",
         "Laravel VerifyCsrfToken trả về HTTP 419 Page Expired, không xử lý tạo tài khoản."),

        ("Non-Functional", "High", "[Normal] [Security] Kiểm tra không lộ mật khẩu trên URL Query String và Network GET",
         "Mở DevTools tab Network tại /register.",
         "1. Nhập thông tin đăng ký và nhấn ĐĂNG KÝ.\n2. Kiểm tra URL và phương thức HTTP request.",
         "Request gửi bằng phương thức POST trong body HTTPS/HTTP, URL không chứa ?password=..."),

        ("Non-Functional", "Medium", "[Normal] [Security] Kiểm tra Session Regeneration chống Session Fixation sau khi đăng ký",
         "Ghi nhận giá trị cookie studyprep_session trước khi nhấn ĐĂNG KÝ.",
         "1. Mở /register và lưu lại session ID cũ.\n2. Đăng ký tài khoản mới thành công.\n3. Kiểm tra session ID mới sau redirect.",
         "AuthController gọi $request->session()->regenerate(), session ID mới khác hoàn toàn session ID cũ."),

        ("Non-Functional", "Medium", "[Unhappy] [Security] Kiểm tra không tự gán được role='admin' qua Mass Assignment (Parameter Tampering)",
         "Dùng DevTools/Postman chèn thêm field ẩn role=admin và status=LOCKED vào POST /register.",
         "1. Chèn <input type='hidden' name='role' value='admin'> vào form.\n2. Submit đăng ký hợp lệ.\n3. Kiểm tra cột role trong DB.",
         "AuthController chỉ lấy dữ liệu đã validate và hardcode 'role' => 'student', user mới vẫn là student."),

        ("Non-Functional", "High", "[Normal] [Performance] Thời gian tải trang GET /register đạt chuẩn < 1.5 giây",
         "Mạng chuẩn, mở DevTools tab Network (Disable cache).",
         "1. Tải trang /register.\n2. Đo thời gian TTFB và DOMContentLoaded.",
         "Trang trả về HTTP 200 trong < 1.5 giây, không có resource 404."),

        ("Non-Functional", "High", "[Normal] [Performance] Thời gian xử lý tạo tài khoản POST /register và chuyển hướng < 2 giây",
         "Mạng chuẩn, DB hoạt động bình thường.",
         "1. Điền đầy đủ dữ liệu hợp lệ.\n2. Nhấn ĐĂNG KÝ và đo thời gian tới khi vào /luyen-tap.",
         "Hoàn tất validate, Hash::make, insert DB và redirect trong < 2 giây."),

        ("Non-Functional", "High", "[Abnormal] [Concurrency] Nhấn đúp (Double-click) / Spam click nút ĐĂNG KÝ 5 lần liên tiếp",
         "Giả lập mạng Slow 3G tại /register.",
         "1. Nhập thông tin hợp lệ cho email mới.\n2. Click liên tiếp 5 lần vào nút ĐĂNG KÝ.",
         "Chỉ tạo duy nhất 1 bản ghi user trong DB (nhờ ràng buộc unique hoặc xử lý request), không lỗi SQL Integrity 500."),

        ("Non-Functional", "Medium", "[Abnormal] [Concurrency] Hai người dùng đăng ký cùng một Email tại cùng một thời điểm",
         "Gửi 2 request POST /register song song với cùng email race@gmail.com.",
         "1. Kích hoạt 2 request đồng thời.\n2. Kiểm tra kết quả cả 2 request và DB.",
         "Chỉ có tối đa 1 tài khoản được tạo với email race@gmail.com; bảng users không bị trùng email."),

        ("Non-Functional", "Medium", "[Abnormal] [Network] Mất kết nối mạng (Offline) ngay lúc bấm nút ĐĂNG KÝ",
         "Mở DevTools chuyển sang chế độ Offline trước khi bấm nút.",
         "1. Điền đủ thông tin tại /register.\n2. Chuyển Network sang Offline.\n3. Nhấn ĐĂNG KÝ.",
         "Không tạo tài khoản giả; trình duyệt hiển thị trạng thái mất kết nối và khi bật lại mạng người dùng thử lại bình thường."),

        ("Non-Functional", "Low", "[Abnormal] [Recovery] Nhấn F5 (Reload) trình duyệt ngay sau khi form báo lỗi validation",
         "Đang hiển thị lỗi validation trên /register.",
         "1. Nhấn F5 hoặc nút Refresh trên trình duyệt.\n2. Quan sát cảnh báo resend form hoặc trạng thái trang.",
         "Trang tải lại ổn định, không bị lặp lại lỗi crash 500."),

        ("Non-Functional", "Medium", "[Normal] [Compatibility] Kiểm tra hoạt động đồng nhất trên Chrome, Edge và Firefox bản mới nhất",
         "Cài đặt Chrome, Edge, Firefox trên Windows 11.",
         "1. Mở /register trên cả 3 trình duyệt.\n2. Thực hiện đăng ký mới và kiểm tra icon mắt, font Nunito, bo góc.",
         "Hiển thị và chức năng đăng ký hoạt động đồng nhất 100% trên cả 3 trình duyệt."),
    ]
    return cases


def build_login_test_cases() -> List[TestCaseRow]:
    """
    92 manual test cases for screen `login` (resources/views/auth/login.blade.php
    + app/Http/Controllers/AuthController.php::login), applying ISTQB manual techniques:
    - Equivalence Partitioning
    - Boundary Value Analysis
    - Decision Table & State Transition
    - Error Guessing & Exploratory Testing
    """
    cases: List[TestCaseRow] = [
        # =====================================================================
        # NHÓM 1: UI (24 cases)
        # =====================================================================
        ("UI", "Medium", "[Normal] Kiểm tra tiêu đề trình duyệt (<title>) và favicon trang Đăng nhập",
         "Người dùng chưa đăng nhập, mở trình duyệt Chrome/Edge.",
         "1. Truy cập URL /login.\n2. Quan sát tiêu đề tab trình duyệt và biểu tượng favicon.",
         "Tab trình duyệt hiển thị đúng 'Đăng nhập | StudyPrep' và favicon.svg hiển thị sắc nét."),

        ("UI", "Medium", "[Normal] Kiểm tra hiển thị logo StudyPREP ở cột trái màn hình Đăng nhập",
         "Người dùng đang ở màn hình /login trên Desktop (1920x1080).",
         "1. Quan sát góc trên bên trái của card đăng nhập (.auth-left).\n2. Kiểm tra ảnh logo (images/logo.svg).",
         "Logo StudyPREP hiển thị rõ nét, kích thước 152px, không bị vỡ ảnh (broken image) hay lệch lề."),

        ("UI", "Medium", "[Normal] Kiểm tra tiêu đề chính (H1) và đoạn mô tả dưới logo trang Đăng nhập",
         "Người dùng đang ở màn hình /login.",
         "1. Quan sát phần chữ bên dưới logo StudyPREP.",
         "Hiển thị đúng tiêu đề H1 'Chào mừng trở lại!' (font Nunito đậm 30px) và mô tả 'Vui lòng nhập thông tin để truy cập không gian học tập của bạn.'."),

        ("UI", "Medium", "[Normal] Kiểm tra hiển thị banner thông báo thành công màu xanh (session status/success) trên /login",
         "Người dùng vừa thực hiện Đăng xuất (/logout) hoặc đổi mật khẩu xong chuyển về /login.",
         "1. Đăng xuất khỏi hệ thống để redirect về /login.\n2. Quan sát khung thông báo màu xanh (#ECFDF5) phía trên nút Google.",
         "Hiển thị hộp thông báo nền xanh nhạt, viền #A7F3D0, icon check xanh và nội dung 'Đăng xuất thành công!'."),

        ("UI", "Medium", "[Normal] Kiểm tra hiển thị nút 'Đăng nhập bằng Google' kèm SVG logo Google 4 màu",
         "Người dùng đang ở màn hình /login.",
         "1. Quan sát nút Đăng nhập bằng Google phía trên đường phân cách.\n2. Kiểm tra hiệu ứng hover và nhấn giữ (active).",
         "Nút full-width cao 48px, bo góc 14px, icon Google 4 màu căn giữa thẳng hàng với chữ 'Đăng nhập bằng Google'."),

        ("UI", "Low", "[Normal] Kiểm tra đường phân cách 'HOẶC ĐĂNG NHẬP BẰNG EMAIL'",
         "Người dùng đang ở màn hình /login.",
         "1. Quan sát khu vực giữa nút Google và ô nhập Email.",
         "Hiển thị 2 đường kẻ ngang cân đối hai bên dòng chữ in hoa 'HOẶC ĐĂNG NHẬP BẰNG EMAIL'."),

        ("UI", "Medium", "[Normal] Kiểm tra placeholder và icon SVG của trường Email (email)",
         "Người dùng đang ở màn hình /login.",
         "1. Quan sát ô nhập đầu tiên trong form.\n2. Kiểm tra icon @ bên trái và chữ gợi ý.",
         "Ô nhập hiển thị icon @ bên trái và placeholder 'Nhập email của bạn', khoảng cách chữ không đè lên icon."),

        ("UI", "Medium", "[Normal] Kiểm tra placeholder, icon khóa và nút mắt ẩn/hiện của trường Mật khẩu (password)",
         "Người dùng đang ở màn hình /login.",
         "1. Quan sát ô nhập thứ hai trong form.\n2. Kiểm tra icon khóa bên trái, placeholder và icon mắt bên phải.",
         "Ô nhập hiển thị icon khóa bên trái, placeholder 'Nhập mật khẩu', ký tự nhập vào mặc định bị che (type='password') và có nút icon mắt bên phải."),

        ("UI", "High", "[Happy] Kiểm tra tương tác bật/tắt icon mắt ẩn/hiện mật khẩu tại màn hình Đăng nhập",
         "Người dùng đang ở /login và đã nhập 'Student@123' vào ô password.",
         "1. Nhấn vào nút icon mắt ở bên phải ô Mật khẩu.\n2. Quan sát giá trị hiển thị và thuộc tính aria-pressed.\n3. Nhấn lại icon mắt lần nữa.",
         "Lần 1: mật khẩu hiển thị rõ dạng text, icon đổi sang mắt gạch chéo. Lần 2: mật khẩu được che lại thành chấm tròn."),

        ("UI", "Medium", "[Normal] Kiểm tra hiển thị checkbox 'Ghi nhớ đăng nhập' và link 'Quên mật khẩu?' trên cùng 1 hàng",
         "Người dùng đang ở /login.",
         "1. Quan sát dòng .auth-options nằm giữa ô Mật khẩu và nút ĐĂNG NHẬP.",
         "Checkbox 'Ghi nhớ đăng nhập' nằm bên trái, link xanh 'Quên mật khẩu?' nằm bên phải căn đều hai đầu, hover có gạch chân."),

        ("UI", "Medium", "[Normal] Kiểm tra trạng thái check/uncheck và click label của checkbox 'Ghi nhớ đăng nhập'",
         "Người dùng đang ở /login.",
         "1. Click trực tiếp vào chữ 'Ghi nhớ đăng nhập' (không bấm trúng ô vuông).\n2. Click lại lần nữa.",
         "Nhờ thẻ <label for='remember'>, click vào chữ cũng bật/tắt đúng trạng thái tích chọn của checkbox màu xanh #0076FE."),

        ("UI", "Medium", "[Normal] Kiểm tra hiệu ứng focus-within khi click vào từng ô Email và Mật khẩu",
         "Người dùng đang ở /login.",
         "1. Click lần lượt vào ô Email và Mật khẩu.",
         "Ô đang focus chuyển nền trắng #FFFFFF, viền sáng xanh #0057BF kèm vòng hào quang nhẹ."),

        ("UI", "Medium", "[Normal] Kiểm tra hiệu ứng hover và active của nút 'ĐĂNG NHẬP'",
         "Người dùng đang ở /login.",
         "1. Di chuột (hover) lên nút ĐĂNG NHẬP.\n2. Nhấn giữ chuột trên nút ĐĂNG NHẬP.",
         "Nút ĐĂNG NHẬP full-width cao 48px, chữ trắng in đậm, có phản hồi thị giác rõ ràng."),

        ("UI", "Medium", "[Normal] Kiểm tra thứ tự di chuyển bằng phím Tab (Tab Index) trên form Đăng nhập",
         "Người dùng đang ở /login, không dùng chuột.",
         "1. Nhấn phím Tab liên tiếp qua: nút Google -> Email -> Mật khẩu -> icon mắt -> checkbox Ghi nhớ -> link Quên mật khẩu -> nút ĐĂNG NHẬP -> link Trang chủ -> nút Đăng ký.",
         "Con trỏ focus di chuyển tuần tự hợp lý, có vòng focus-visible rõ ràng cho người dùng bàn phím."),

        ("UI", "Medium", "[Normal] Kiểm tra hiển thị cột phải màu xanh (.auth-right) trên Desktop",
         "Màn hình Desktop độ phân giải 1920x1080.",
         "1. Quan sát cột bên phải (chiếm 40% chiều rộng card) tại /login.",
         "Nền xanh #0076FE, góc trên phải có link '← Trang chủ', giữa cột hiển thị chữ vàng 'Welcome back!', dòng 'Chưa có tài khoản?' và nút viền vàng 'Đăng ký'."),

        ("UI", "Medium", "[Normal] Kiểm tra hiệu ứng hover của nút 'Đăng ký' ở cột phải",
         "Màn hình Desktop tại /login.",
         "1. Di chuột lên nút 'Đăng ký' viền vàng ở cột phải.",
         "Nền nút chuyển sang màu vàng #FFD700, chữ chuyển sang xanh đậm #0053BF mượt mà."),

        ("UI", "High", "[Unhappy] Kiểm tra hiển thị viền đỏ và thông báo lỗi inline dưới ô Email/Password khi đăng nhập sai",
         "Người dùng ở /login và nhập sai thông tin đăng nhập.",
         "1. Nhập email không tồn tại hoặc sai mật khẩu.\n2. Nhấn ĐĂNG NHẬP.",
         "Ô Email đổi viền sang đỏ #BA1A1A kèm thông báo lỗi 'Thông tin đăng nhập không hợp lệ hoặc tài khoản bị khóa.' rõ ràng."),

        ("UI", "Medium", "[Normal] Kiểm tra giữ lại Email (onlyInput('email')) và xóa trắng Mật khẩu khi đăng nhập thất bại",
         "Người dùng nhập 'student@studyprep.vn' và sai mật khẩu 'wrongpass'.",
         "1. Nhập thông tin trên tại /login và nhấn ĐĂNG NHẬP.",
         "Sau khi load lại báo lỗi, ô Email vẫn giữ 'student@studyprep.vn'; ô Mật khẩu trống hoàn toàn để bảo mật."),

        ("UI", "High", "[Normal] Kiểm tra Responsive giao diện trên Desktop 1920x1080 và Laptop 1366x768",
         "Mở DevTools chuyển sang 1920x1080 và 1366x768.",
         "1. Mở /login ở 2 độ phân giải trên.\n2. Kiểm tra bố cục 2 cột 60/40 và thanh cuộn ngang.",
         "Card max-width 960px căn giữa đẹp mắt, không có thanh cuộn ngang."),

        ("UI", "High", "[Normal] Kiểm tra Responsive giao diện trên Tablet (768x1024)",
         "Mở DevTools ở kích thước 768x1024.",
         "1. Mở /login và kiểm tra bố cục 2 cột tại mốc 768px.",
         "Hàng 'Ghi nhớ đăng nhập' & 'Quên mật khẩu?' không bị rớt dòng lệch hàng hay cắt chữ."),

        ("UI", "High", "[Normal] Kiểm tra Responsive giao diện trên Mobile (375x812)",
         "Mở DevTools ở kích thước 375x812.",
         "1. Mở /login.\n2. Kiểm tra hiển thị card, cột phải và thanh cuộn ngang.",
         "Card chuyển sang 1 cột full-screen (.auth-right ẩn đi theo @media max-width: 767px), không có thanh cuộn ngang."),

        ("UI", "Medium", "[Normal] Kiểm tra Responsive màn hình siêu nhỏ (320x568)",
         "Mở DevTools ở kích thước 320x568.",
         "1. Mở /login.\n2. Kiểm tra dòng .auth-options (checkbox + Quên mật khẩu?) và nút bấm.",
         "Padding thu gọn 20px, tiêu đề 24px, các phần tử không đè lên nhau."),

        ("UI", "Low", "[Abnormal] Kiểm tra giao diện khi nhập chuỗi email rất dài (200 ký tự) vào ô Email",
         "Người dùng đang ở /login.",
         "1. Nhập chuỗi 200 ký tự vào ô Email.\n2. Quan sát khung input.",
         "Chữ cuộn ngang trong ô input bình thường, không làm vỡ layout card."),

        ("UI", "Low", "[Normal] Kiểm tra hiển thị khi Zoom trình duyệt lên 125% / 150%",
         "Trình duyệt Chrome tại /login.",
         "1. Nhấn Ctrl + để phóng to trang lên 125% và 150%.",
         "Giao diện vẫn cân đối, cuộn dọc xem đầy đủ nút ĐĂNG NHẬP."),

        # =====================================================================
        # NHÓM 2: FUNCTIONAL - EMAIL, PASSWORD, REMEMBER ME, GOOGLE, NAVIGATION (48 cases)
        # =====================================================================
        ("Functional", "High", "[Happy] [Student] Đăng nhập thành công bằng tài khoản Học viên ACTIVE",
         "Tồn tại tài khoản student@studyprep.vn (role='student', status='ACTIVE').",
         "1. Truy cập /login.\n2. Nhập đúng Email và Mật khẩu.\n3. Nhấn ĐĂNG NHẬP.",
         "Xác thực thành công, tạo session đăng nhập và chuyển hướng về /luyen-tap."),

        ("Functional", "High", "[Happy] [Admin] Đăng nhập thành công bằng tài khoản Quản trị viên (ADMIN)",
         "Tồn tại tài khoản admin@studyprep.vn (role='admin', status='ACTIVE').",
         "1. Truy cập /login hoặc /admin/login.\n2. Nhập đúng Email và Mật khẩu của Admin.\n3. Nhấn ĐĂNG NHẬP.",
         "Xác thực thành công và AuthController chuyển hướng thẳng vào route admin.dashboard (/admin/dashboard)."),

        ("Functional", "High", "[Happy] [Redirect] Đăng nhập thành công sau khi bị chặn từ một URL yêu cầu auth (intended URL)",
         "Chưa đăng nhập; người dùng cố truy cập /ho-so hoặc /lich-su.",
         "1. Truy cập /ho-so (bị redirect sang /login).\n2. Nhập đúng tài khoản Học viên và nhấn ĐĂNG NHẬP.",
         "Nhờ redirect()->intended('/luyen-tap'), hệ thống đưa học viên quay lại đúng trang /ho-so ban đầu muốn vào."),

        ("Functional", "Medium", "[Normal] [Route] Truy cập /admin/login tự động chuyển hướng sang /login",
         "Người dùng chưa đăng nhập.",
         "1. Nhập trực tiếp URL /admin/login trên thanh địa chỉ.",
         "Hệ thống redirect HTTP 302 về /login đúng như cấu hình Route::redirect('/admin/login', '/login')."),

        ("Functional", "Medium", "[Normal] [Email] Đăng nhập với email có khoảng trắng thừa ở hai đầu ('  student@studyprep.vn  ')",
         "Tài khoản student@studyprep.vn tồn tại trong DB.",
         "1. Nhập '  student@studyprep.vn  ' và đúng mật khẩu.\n2. Nhấn ĐĂNG NHẬP.",
         "Middleware TrimStrings tự động cắt khoảng trắng đầu/cuối và đăng nhập thành công."),

        ("Functional", "Medium", "[Normal] [Email] Đăng nhập với email viết hoa khác chữ thường ('STUDENT@StudyPrep.vn')",
         "Tài khoản student@studyprep.vn tồn tại trong DB.",
         "1. Nhập 'STUDENT@StudyPrep.vn' và đúng mật khẩu.\n2. Nhấn ĐĂNG NHẬP.",
         "Truy vấn email không phân biệt hoa/thường thành công và đăng nhập bình thường."),

        ("Functional", "High", "[Unhappy] [Empty] Bỏ trống cả 2 trường Email và Mật khẩu rồi nhấn ĐĂNG NHẬP",
         "Người dùng đang ở /login.",
         "1. Để trống Email và Mật khẩu.\n2. Nhấn ĐĂNG NHẬP.",
         "Không đăng nhập được; hiển thị thông báo lỗi bắt buộc nhập cho cả Email và Mật khẩu."),

        ("Functional", "High", "[Unhappy] [Email] Bỏ trống trường Email, chỉ nhập Mật khẩu",
         "Người dùng đang ở /login.",
         "1. Để trống Email.\n2. Nhập Mật khẩu bất kỳ và nhấn ĐĂNG NHẬP.",
         "Validation báo lỗi thiếu email, không thực hiện xác thực."),

        ("Functional", "High", "[Unhappy] [Password] Nhập Email hợp lệ nhưng bỏ trống trường Mật khẩu",
         "Người dùng đang ở /login.",
         "1. Nhập Email hợp lệ.\n2. Để trống Mật khẩu và nhấn ĐĂNG NHẬP.",
         "Validation báo lỗi thiếu mật khẩu."),

        ("Functional", "High", "[Unhappy] [Email] Nhập Email sai định dạng thiếu '@' ('student.studyprep.vn')",
         "Người dùng đang ở /login.",
         "1. Nhập 'student.studyprep.vn' và Mật khẩu.\n2. Nhấn ĐĂNG NHẬP.",
         "Trình duyệt / validation email báo lỗi định dạng email không hợp lệ."),

        ("Functional", "Medium", "[Unhappy] [Email] Nhập Email thiếu tên miền sau '@' ('student@')",
         "Người dùng đang ở /login.",
         "1. Nhập 'student@' và nhấn ĐĂNG NHẬP.",
         "Báo lỗi định dạng email không hợp lệ."),

        ("Functional", "Medium", "[Unhappy] [Email] Nhập Email thiếu phần tên trước '@' ('@gmail.com')",
         "Người dùng đang ở /login.",
         "1. Nhập '@gmail.com' và nhấn ĐĂNG NHẬP.",
         "Báo lỗi định dạng email không hợp lệ."),

        ("Functional", "Medium", "[Unhappy] [Email] Nhập Email có dấu cách ở giữa ('stu dent@studyprep.vn')",
         "Người dùng đang ở /login.",
         "1. Nhập 'stu dent@studyprep.vn' và nhấn ĐĂNG NHẬP.",
         "Báo lỗi định dạng email không hợp lệ."),

        ("Functional", "Medium", "[Unhappy] [Email] Nhập Email có 2 dấu '@' ('student@@studyprep.vn')",
         "Người dùng đang ở /login.",
         "1. Nhập 'student@@studyprep.vn' và nhấn ĐĂNG NHẬP.",
         "Báo lỗi định dạng email không hợp lệ."),

        ("Functional", "High", "[Unhappy] [Auth] Nhập Email chưa từng đăng ký trong hệ thống",
         "Email notfound999@gmail.com không tồn tại trong DB.",
         "1. Nhập 'notfound999@gmail.com' và Mật khẩu bất kỳ.\n2. Nhấn ĐĂNG NHẬP.",
         "Trả về thông báo chung 'Thông tin đăng nhập không hợp lệ hoặc tài khoản bị khóa.' (không lộ email có tồn tại hay không)."),

        ("Functional", "High", "[Unhappy] [Auth] Nhập đúng Email nhưng sai Mật khẩu",
         "Tài khoản student@studyprep.vn tồn tại.",
         "1. Nhập đúng Email 'student@studyprep.vn', nhập sai Mật khẩu.\n2. Nhấn ĐĂNG NHẬP.",
         "Đăng nhập thất bại với thông báo 'Thông tin đăng nhập không hợp lệ hoặc tài khoản bị khóa.'."),

        ("Functional", "Medium", "[Unhappy] [Password] Nhập đúng mật khẩu nhưng sai chữ hoa/thường (Case-sensitive password)",
         "Mật khẩu đúng là 'StudyPrep@123'.",
         "1. Nhập đúng Email và nhập mật khẩu 'studyprep@123'.\n2. Nhấn ĐĂNG NHẬP.",
         "Xác thực thất bại (mật khẩu có phân biệt chữ hoa/thường)."),

        ("Functional", "Medium", "[Unhappy] [Password] Nhập mật khẩu có khoảng trắng thừa ở đầu/cuối khi đăng nhập",
         "Mật khẩu đúng là 'StudyPrep@123'.",
         "1. Nhập ' StudyPrep@123 ' vào ô Mật khẩu và nhấn ĐĂNG NHẬP.",
         "Kiểm tra hành vi TrimStrings của Laravel với mật khẩu và xác nhận kết quả nhất quán."),

        ("Functional", "High", "[Unhappy] [Status] Đăng nhập bằng tài khoản bị khóa (status = LOCKED / INACTIVE)",
         "Tài khoản locked@studyprep.vn bị Admin khóa ($user->isLocked() == true).",
         "1. Nhập đúng Email và Mật khẩu của locked@studyprep.vn.\n2. Nhấn ĐĂNG NHẬP.",
         "AuthController chặn ngay ở bước kiểm tra $user->isLocked(), trả về lỗi 'Thông tin đăng nhập không hợp lệ hoặc tài khoản bị khóa.' và không tạo session."),

        ("Functional", "Medium", "[Normal] [Password] Dán (Paste) mật khẩu từ Clipboard vào ô Mật khẩu và đăng nhập",
         "Clipboard chứa mật khẩu hợp lệ của tài khoản.",
         "1. Nhập Email.\n2. Click ô Mật khẩu, nhấn Ctrl+V.\n3. Nhấn ĐĂNG NHẬP.",
         "Cho phép dán mật khẩu và đăng nhập thành công."),

        ("Functional", "Medium", "[Normal] [Password] Nhập mật khẩu dài 64 ký tự và đăng nhập",
         "Tài khoản đã đăng ký với mật khẩu 64 ký tự.",
         "1. Nhập Email và đúng mật khẩu 64 ký tự.\n2. Nhấn ĐĂNG NHẬP.",
         "Xác thực Hash::check thành công và chuyển vào hệ thống."),

        ("Functional", "Low", "[Abnormal] [Email] Nhập chuỗi Email dài > 300 ký tự khi đăng nhập",
         "Người dùng đang ở /login.",
         "1. Dán email dài 320 ký tự vào ô Email và submit.",
         "Hệ thống từ chối an toàn, không gây lỗi SQL hay timeout."),

        ("Functional", "Low", "[Abnormal] [Password] Nhập mật khẩu toàn dấu cách ('        ')",
         "Người dùng đang ở /login.",
         "1. Nhập Email hợp lệ và 8 dấu cách vào ô Mật khẩu.\n2. Nhấn ĐĂNG NHẬP.",
         "Validation báo thiếu mật khẩu hoặc sai thông tin đăng nhập, không lỗi 500."),

        ("Functional", "Low", "[Abnormal] [Password] Nhập mật khẩu chứa ký tự Unicode/Emoji ('Pass🔑2026')",
         "Tài khoản có hoặc không có mật khẩu chứa emoji.",
         "1. Nhập 'Pass🔑2026' vào ô Mật khẩu và submit.",
         "Không lỗi encoding UTF-8 trên server."),

        ("Functional", "Medium", "[Abnormal] [Email] Nhập Email chứa tiếng Việt có dấu ('lĩnh@gmail.com')",
         "Người dùng đang ở /login.",
         "1. Nhập 'lĩnh@gmail.com' và mật khẩu.\n2. Nhấn ĐĂNG NHẬP.",
         "Báo lỗi định dạng email hoặc thông tin đăng nhập không hợp lệ."),

        ("Functional", "Medium", "[Normal] [Decision] Bảng quyết định: Tài khoản Admin đang bị khóa -> Từ chối đăng nhập",
         "Tài khoản role='admin' nhưng status='LOCKED'.",
         "1. Nhập đúng Email và Mật khẩu của Admin đang bị khóa.\n2. Nhấn ĐĂNG NHẬP.",
         "Ưu tiên kiểm tra $user->isLocked() trước isAdmin(), từ chối đăng nhập và không vào được /admin/dashboard."),

        ("Functional", "Normal", "[Normal] [Decision] Bảng quyết định: Email hợp lệ + Sai Password + Tích Remember -> Từ chối và giữ checkbox",
         "Tài khoản hợp lệ tồn tại trong DB.",
         "1. Nhập Email đúng, Password sai, tích chọn 'Ghi nhớ đăng nhập'.\n2. Nhấn ĐĂNG NHẬP.",
         "Từ chối đăng nhập, không tạo cookie recaller, giữ lại Email và trạng thái checked của checkbox."),

        ("Functional", "High", "[Happy] [Remember] Đăng nhập với checkbox 'Ghi nhớ đăng nhập' (remember=1)",
         "Tài khoản Học viên hợp lệ.",
         "1. Nhập đúng Email, Mật khẩu.\n2. Tích chọn 'Ghi nhớ đăng nhập'.\n3. Nhấn ĐĂNG NHẬP và kiểm tra Cookie + cột remember_token trong DB.",
         "Đăng nhập thành công; bảng users cập nhật remember_token và trình duyệt nhận cookie recaller dài hạn."),

        ("Functional", "Medium", "[Normal] [Remember] Đăng nhập KHÔNG tích chọn 'Ghi nhớ đăng nhập' (remember=0)",
         "Tài khoản Học viên hợp lệ.",
         "1. Nhập đúng Email, Mật khẩu, bỏ trống checkbox 'Ghi nhớ đăng nhập'.\n2. Nhấn ĐĂNG NHẬP.",
         "Đăng nhập thành công với session thông thường, không tạo cookie recaller vĩnh viễn."),

        ("Functional", "Medium", "[Normal] [Remember] Đóng trình duyệt mở lại vẫn giữ đăng nhập khi đã chọn 'Ghi nhớ đăng nhập'",
         "Đã đăng nhập với checkbox 'Ghi nhớ đăng nhập'.",
         "1. Đăng nhập với 'Ghi nhớ đăng nhập'.\n2. Đóng toàn bộ cửa sổ trình duyệt (không dùng Ẩn danh).\n3. Mở lại trình duyệt và truy cập /luyen-tap.",
         "Vẫn giữ trạng thái đã đăng nhập nhờ cookie recaller."),

        ("Functional", "Medium", "[Normal] [Remember] Đóng trình duyệt mở lại bị mất phiên khi KHÔNG chọn 'Ghi nhớ đăng nhập'",
         "Đã đăng nhập không chọn remember (cấu hình session expire_on_close = true).",
         "1. Đăng nhập không tích Remember.\n2. Đóng hẳn trình duyệt và mở lại /ho-so.",
         "Kiểm tra vòng đời session cookie theo cấu hình của hệ thống."),

        ("Functional", "Medium", "[Happy] [Keyboard] Nhấn phím Enter tại ô Mật khẩu để submit form Đăng nhập",
         "Đã nhập Email và Mật khẩu hợp lệ.",
         "1. Đặt con trỏ ở ô Mật khẩu.\n2. Nhấn phím Enter.",
         "Form được gửi đi và đăng nhập thành công tương đương click nút ĐĂNG NHẬP."),

        ("Functional", "Medium", "[Happy] [Keyboard] Nhấn phím Enter tại ô Email khi đã điền đủ thông tin",
         "Đã nhập Email và Mật khẩu hợp lệ.",
         "1. Đặt con trỏ ở ô Email.\n2. Nhấn phím Enter.",
         "Form submit bình thường và đăng nhập thành công."),

        ("Functional", "Medium", "[Happy] [Navigation] Nhấn link 'Quên mật khẩu?' chuyển đúng sang /forgot-password",
         "Đang ở màn hình /login.",
         "1. Click vào liên kết 'Quên mật khẩu?'.",
         "Chuyển hướng chính xác tới trang /forgot-password."),

        ("Functional", "Medium", "[Happy] [Navigation] Nhấn nút 'Đăng ký' ở cột phải chuyển đúng sang /register",
         "Đang ở màn hình /login trên Desktop.",
         "1. Click nút 'Đăng ký' viền vàng ở panel xanh bên phải.",
         "Chuyển hướng chính xác tới /register."),

        ("Functional", "Medium", "[Happy] [Navigation] Nhấn link '← Trang chủ' chuyển đúng về /luyen-tap",
         "Đang ở màn hình /login trên Desktop.",
         "1. Click link '← Trang chủ' ở góc trên phải.",
         "Chuyển hướng chính xác tới /luyen-tap."),

        ("Functional", "Medium", "[Happy] [Google] Nhấn nút 'Đăng nhập bằng Google' chuyển hướng tới Google OAuth",
         "Đang ở /login, route google.redirect đã cấu hình.",
         "1. Nhấn nút 'Đăng nhập bằng Google'.",
         "Chuyển hướng sang màn hình xác thực Google OAuth, không lỗi 404/500."),

        ("Functional", "Medium", "[Unhappy] [Google] Hiển thị thông báo lỗi OTP/Google khi xác thực Google thất bại",
         "Callback Google trả về lỗi session 'otp'.",
         "1. Thực hiện luồng Google và bấm Hủy.\n2. Quan sát màn hình /login.",
         "Hiển thị thông báo lỗi tại vùng @error('otp') phía trên nút Google."),

        ("Functional", "Medium", "[Normal] [OTP] Kiểm tra hiển thị modal email-otp khi biến $studyOtp được truyền sang view /login",
         "Hệ thống kích hoạt bước xác thực OTP qua email.",
         "1. Kích hoạt trạng thái có $studyOtp trên màn hình /login.",
         "Include auth.email-otp hiển thị đúng modal nhập mã OTP."),

        ("Functional", "High", "[Happy] [Logout] Đăng xuất từ tài khoản đã đăng nhập quay về /login với thông báo thành công",
         "Đã đăng nhập Học viên.",
         "1. Nhấn nút Đăng xuất (POST /logout).\n2. Kiểm tra URL và session.",
         "Hủy session, regenerate CSRF token, redirect về /login kèm banner xanh 'Đăng xuất thành công!'."),

        ("Functional", "Medium", "[Unhappy] [Logout] Nhấn nút Back của trình duyệt sau khi đã Đăng xuất không vào lại được trang cần auth",
         "Vừa bấm Đăng xuất và đang ở /login.",
         "1. Nhấn nút Back (Quay lại) trên trình duyệt.\n2. Thử thao tác hoặc tải lại trang cũ (/ho-so).",
         "Không truy cập được dữ liệu bảo vệ; tải lại trang bị chuyển hướng về /login."),

        ("Functional", "Normal", "[Normal] [Multi-Role] Đăng nhập bằng tài khoản Học viên không truy cập được các route /admin/*",
         "Đăng nhập thành công với role='student'.",
         "1. Truy cập /admin/dashboard hoặc /admin/users.",
         "Bị từ chối 403 Forbidden."),

        ("Functional", "Normal", "[Normal] [Multi-Role] Đăng nhập bằng tài khoản Admin có thể truy cập cả trang Admin và trang Học viên",
         "Đăng nhập thành công với role='admin'.",
         "1. Vào /admin/dashboard.\n2. Mở /luyen-tap hoặc /thi-thu.",
         "Truy cập mượt mà cả 2 phân hệ theo đúng quyền."),

        ("Functional", "Medium", "[Normal] [State] Tài khoản vừa được Admin mở khóa (LOCKED -> ACTIVE) có thể đăng nhập lại ngay",
         "Admin vừa đổi trạng thái tài khoản từ LOCKED sang ACTIVE.",
         "1. Mở /login.\n2. Nhập đúng Email và Mật khẩu của tài khoản vừa mở khóa.",
         "Đăng nhập thành công ngay lập tức."),

        ("Functional", "Medium", "[Normal] [State] Tài khoản vừa đổi mật khẩu thành công phải đăng nhập bằng mật khẩu mới",
         "Học viên vừa đổi mật khẩu từ PassCu@123 sang PassMoi@456.",
         "1. Thử đăng nhập bằng PassCu@123 -> Thất bại.\n2. Đăng nhập bằng PassMoi@456 -> Thành công.",
         "Mật khẩu cũ bị vô hiệu hóa; chỉ mật khẩu mới đăng nhập được."),

        ("Functional", "Medium", "[Normal] [State] Tài khoản vừa được Admin reset mật khẩu phải đăng nhập bằng mật khẩu reset",
         "Admin vừa thực hiện Reset mật khẩu cho tài khoản user.",
         "1. Dùng mật khẩu mới được reset để đăng nhập tại /login.",
         "Đăng nhập thành công."),

        ("Functional", "Low", "[Abnormal] [Input] Copy-paste Email có ký tự xuống dòng ẩn ở cuối",
         "Clipboard chứa 'student@studyprep.vn\\n'.",
         "1. Dán vào ô Email và nhập đúng mật khẩu.\n2. Nhấn ĐĂNG NHẬP.",
         "Trình duyệt loại bỏ ký tự xuống dòng ở input type='email' và đăng nhập bình thường."),

        ("Functional", "Low", "[Normal] [Browser] Kiểm tra tính năng điền tự động (Autofill) của trình duyệt trên form Đăng nhập",
         "Trình duyệt đã lưu mật khẩu StudyPrep trước đó.",
         "1. Mở /login và chọn tài khoản từ gợi ý Autofill của Chrome/Edge.\n2. Nhấn ĐĂNG NHẬP.",
         "Giá trị Email & Password điền đúng, nút ĐĂNG NHẬP hoạt động chuẩn xác."),

        # =====================================================================
        # NHÓM 3: NON-FUNCTIONAL - SECURITY, PERFORMANCE, CONCURRENCY (20 cases)
        # =====================================================================
        ("Non-Functional", "High", "[Unhappy] [RBAC] Học viên đã đăng nhập truy cập GET /login bị redirect khỏi trang đăng nhập",
         "Đã đăng nhập bằng tài khoản Học viên.",
         "1. Gõ trực tiếp URL /login trên thanh địa chỉ.",
         "Middleware guest chặn lại và chuyển hướng về trang chủ /luyen-tap."),

        ("Non-Functional", "High", "[Unhappy] [RBAC] Admin đã đăng nhập truy cập GET /login bị redirect khỏi trang đăng nhập",
         "Đã đăng nhập bằng tài khoản Admin.",
         "1. Gõ trực tiếp URL /login trên thanh địa chỉ.",
         "Middleware guest chuyển hướng hợp lệ, không hiển thị lại form đăng nhập."),

        ("Non-Functional", "High", "[Abnormal] [Security] Kiểm tra chống XSS tại trường Email (<script>alert(1)</script>)",
         "Người dùng đang ở /login.",
         "1. Nhập '<script>alert(1)</script>@gmail.com' vào ô Email và submit.\n2. Quan sát giá trị old('email') render lại trong ô input.",
         "Giá trị được escape an toàn, không chạy script alert(1)."),

        ("Non-Functional", "High", "[Abnormal] [Security] Kiểm tra chống XSS tại trường Mật khẩu (<img src=x onerror=alert(1)>)",
         "Người dùng đang ở /login.",
         "1. Nhập Email bất kỳ và '<img src=x onerror=alert(1)>' vào ô Mật khẩu, nhấn ĐĂNG NHẬP.",
         "Không thực thi mã độc JS, trả về thông báo sai thông tin đăng nhập."),

        ("Non-Functional", "High", "[Abnormal] [Security] Kiểm tra chống SQL Injection tại ô Email (' OR '1'='1' --)",
         "Người dùng đang ở /login.",
         "1. Nhập \"' OR '1'='1' --\" vào ô Email và Mật khẩu bất kỳ.\n2. Nhấn ĐĂNG NHẬP.",
         "Eloquent parameterized query xử lý an toàn, không đăng nhập trái phép và không lộ lỗi SQL."),

        ("Non-Functional", "High", "[Abnormal] [Security] Kiểm tra chống SQL Injection dạng stacked query ('; DROP TABLE users; --)",
         "Người dùng đang ở /login.",
         "1. Nhập \"a@b.com'; DROP TABLE users; --\" vào ô Email và submit.",
         "Bảng users vẫn nguyên vẹn 100%, không lỗi hệ thống."),

        ("Non-Functional", "High", "[Unhappy] [Security] Gửi POST /login thiếu hoặc sai CSRF Token",
         "Dùng DevTools/Postman xóa trường _token trong form /login.",
         "1. Xóa input hidden _token.\n2. Nhấn ĐĂNG NHẬP.",
         "VerifyCsrfToken trả về HTTP 419 Page Expired, không thực hiện đăng nhập."),

        ("Non-Functional", "High", "[Normal] [Security] Kiểm tra không lộ mật khẩu trên URL Query String và browser history",
         "Mở DevTools tab Network tại /login.",
         "1. Nhập Email, Mật khẩu và nhấn ĐĂNG NHẬP.\n2. Kiểm tra thanh địa chỉ và request log.",
         "Request gửi qua POST body, URL tuyệt đối không chứa tham số ?password=..."),

        ("Non-Functional", "High", "[Normal] [Security] Kiểm tra Session Regeneration chống Session Fixation khi đăng nhập",
         "Lưu cookie studyprep_session trước khi bấm ĐĂNG NHẬP.",
         "1. Mở /login và ghi nhận session cookie cũ.\n2. Đăng nhập thành công.\n3. So sánh session cookie mới.",
         "AuthController gọi $request->session()->regenerate(), session ID mới khác hoàn toàn session ID cũ."),

        ("Non-Functional", "Medium", "[Normal] [Security] Thông báo lỗi không tiết lộ Email có tồn tại trong hệ thống hay không (User Enumeration)",
         "So sánh 2 trường hợp: Email không tồn tại vs Email đúng nhưng sai mật khẩu.",
         "1. Thử đăng nhập với email không tồn tại.\n2. Thử đăng nhập với email tồn tại nhưng sai mật khẩu.",
         "Cả 2 trường hợp đều trả về cùng một thông báo 'Thông tin đăng nhập không hợp lệ hoặc tài khoản bị khóa.'."),

        ("Non-Functional", "Medium", "[Normal] [Security] Kiểm tra thuộc tính DOM và type='password' chống lộ mật khẩu trong HTML source",
         "Mở DevTools Inspect phần tử input password trên /login.",
         "1. Kiểm tra thuộc tính DOM của input name='password'.",
         "Input có type='password', không phơi bày giá trị mật khẩu dạng plain-text trong HTML source khi reload."),

        ("Non-Functional", "Medium", "[Abnormal] [Security] Thử đăng nhập sai mật khẩu liên tiếp nhiều lần (Brute-force check)",
         "Người dùng ở /login.",
         "1. Nhập đúng Email và sai mật khẩu liên tiếp 10 lần.",
         "Hệ thống xử lý ổn định không treo; phản hồi nhất quán không crash."),

        ("Non-Functional", "High", "[Normal] [Performance] Thời gian tải trang GET /login đạt chuẩn < 1.5 giây",
         "Mạng bình thường, mở DevTools tab Network (Disable cache).",
         "1. Tải trang /login.\n2. Đo thời gian phản hồi TTFB và Load.",
         "Trả về HTTP 200 trong < 1.5 giây, không có lỗi 404 tài nguyên."),

        ("Non-Functional", "High", "[Normal] [Performance] Thời gian xử lý đăng nhập POST /login và chuyển trang < 1.5 giây",
         "Mạng chuẩn, tài khoản hợp lệ.",
         "1. Nhập đúng thông tin và bấm ĐĂNG NHẬP.\n2. Đo thời gian tới khi trang đích hiển thị.",
         "Xác thực Hash::check, regenerate session và redirect hoàn tất trong < 1.5 giây."),

        ("Non-Functional", "High", "[Abnormal] [Concurrency] Double-click / Spam click nút ĐĂNG NHẬP 5 lần liên tiếp trong lúc mạng chậm",
         "Giả lập mạng Slow 3G trong DevTools tại /login.",
         "1. Nhập thông tin đăng nhập hợp lệ.\n2. Click liên tiếp 5 lần vào nút ĐĂNG NHẬP.",
         "Không phát sinh lỗi CSRF 419 hay HTTP 500; người dùng vào trang đích bình thường."),

        ("Non-Functional", "Medium", "[Abnormal] [Concurrency] Mở 2 tab /login cùng lúc: Tab 1 đăng nhập xong, Tab 2 nhấn ĐĂNG NHẬP",
         "Mở 2 tab trình duyệt cùng truy cập /login.",
         "1. Ở Tab 1, đăng nhập thành công.\n2. Chuyển sang Tab 2 (vẫn đang hiển thị form /login cũ) và nhấn ĐĂNG NHẬP.",
         "Không lỗi 500; Tab 2 xử lý an toàn (redirect về trang chủ hoặc báo hết hạn token thân thiện)."),

        ("Non-Functional", "Medium", "[Abnormal] [Network] Mất kết nối mạng (Offline) ngay lúc bấm nút ĐĂNG NHẬP",
         "Đang ở /login, mở DevTools chuyển Network sang Offline.",
         "1. Nhập thông tin đăng nhập.\n2. Bật Offline và nhấn ĐĂNG NHẬP.",
         "Trình duyệt báo mất kết nối mạng; khi có mạng trở lại người dùng đăng nhập lại bình thường."),

        ("Non-Functional", "Medium", "[Abnormal] [Recovery] Nhấn F5 tải lại trang ngay sau khi đăng nhập sai bị báo lỗi",
         "Vừa đăng nhập sai và đang hiện thông báo lỗi trên /login.",
         "1. Nhấn F5 trên trình duyệt.",
         "Trang tải lại sạch sẽ về trạng thái form mặc định, không crash server."),

        ("Non-Functional", "Medium", "[Normal] [Compatibility] Kiểm tra hoạt động đồng nhất trên Chrome, Edge và Firefox (Windows 11)",
         "Cài đặt Chrome, Edge, Firefox phiên bản mới.",
         "1. Mở /login và đăng nhập trên cả 3 trình duyệt.\n2. Kiểm tra hiển thị font Nunito, checkbox Ghi nhớ, icon mắt.",
         "Giao diện và chức năng đăng nhập hoạt động đồng nhất 100% trên cả 3 trình duyệt."),

        ("Non-Functional", "Medium", "[Normal] [Compatibility] Kiểm tra thao tác chạm cảm ứng (Touch targets >= 44px) trên Mobile",
         "Thiết bị Mobile hoặc DevTools Touch simulation (375x812).",
         "1. Mở /login ở chế độ cảm ứng.\n2. Chạm vào các ô input, icon mắt, checkbox, Quên mật khẩu và nút ĐĂNG NHẬP.",
         "Vùng chạm các nút cao >= 44–48px, thao tác ngón tay chính xác không bấm nhầm."),
    ]
    return cases


def create_workbook() -> None:
    os.makedirs(os.path.dirname(OUTPUT_PATH), exist_ok=True)
    wb = openpyxl.Workbook()

    font_family = "Calibri"
    navy_fill = PatternFill(start_color="1E3A8A", end_color="1E3A8A", fill_type="solid")
    sub_fill = PatternFill(start_color="DBEAFE", end_color="DBEAFE", fill_type="solid")
    zebra_fill = PatternFill(start_color="F8FAFC", end_color="F8FAFC", fill_type="solid")
    pass_fill = PatternFill(start_color="DCFCE7", end_color="DCFCE7", fill_type="solid")
    fail_fill = PatternFill(start_color="FEE2E2", end_color="FEE2E2", fill_type="solid")
    untested_fill = PatternFill(start_color="FEF9C3", end_color="FEF9C3", fill_type="solid")
    na_fill = PatternFill(start_color="F1F5F9", end_color="F1F5F9", fill_type="solid")
    total_fill = PatternFill(start_color="E2E8F0", end_color="E2E8F0", fill_type="solid")

    thin_side = Side(border_style="thin", color="CBD5E1")
    border_all = Border(left=thin_side, right=thin_side, top=thin_side, bottom=thin_side)

    title_font = Font(name=font_family, size=14, bold=True, color="FFFFFF")
    header_font = Font(name=font_family, size=11, bold=True, color="FFFFFF")
    bold_font = Font(name=font_family, size=10, bold=True, color="0F172A")
    regular_font = Font(name=font_family, size=10, color="1E293B")

    align_center = Alignment(horizontal="center", vertical="center", wrap_text=True)
    align_left = Alignment(horizontal="left", vertical="top", wrap_text=True)
    align_left_mid = Alignment(horizontal="left", vertical="center", wrap_text=True)

    register_cases = build_register_test_cases()
    login_cases = build_login_test_cases()

    # =========================================================================
    # SHEET 1: TEST REPORT (Layout dòng 1–14 chuẩn mẫu)
    # =========================================================================
    ws_report = wb.active
    ws_report.title = "TEST REPORT"

    # Row 1: TEST REPORT (merge A1:G1)
    ws_report.merge_cells("A1:G1")
    c_title = ws_report["A1"]
    c_title.value = "TEST REPORT"
    c_title.font = title_font
    c_title.fill = navy_fill
    c_title.alignment = align_center
    ws_report.row_dimensions[1].height = 30
    for col in range(1, 8):
        ws_report.cell(row=1, column=col).border = border_all

    # Rows 2-5: Project Info
    info_rows = [
        (2, "Project Name", "StudyPrep", "Document Code", "TC-STUDYPREP-01"),
        (3, "Creator", "Hoang My Linh", "Issue Date", "30/11/2026"),
        (4, "Project Code", "STUDYPREP", "", ""),
        (5, "Scope", "Phân hệ Học viên & Quản trị (Đợt 1: register, login)", "", ""),
    ]
    for r_idx, l1, v1, l2, v2 in info_rows:
        ws_report.row_dimensions[r_idx].height = 22
        c1 = ws_report.cell(row=r_idx, column=1, value=l1)
        c1.font = bold_font
        c1.fill = sub_fill
        c1.alignment = align_left_mid
        c1.border = border_all

        ws_report.merge_cells(start_row=r_idx, start_column=2, end_row=r_idx, end_column=4)
        c2 = ws_report.cell(row=r_idx, column=2, value=v1)
        c2.font = bold_font if r_idx == 2 else regular_font
        c2.alignment = align_left_mid
        for cm in range(2, 5):
            ws_report.cell(row=r_idx, column=cm).border = border_all

        if l2:
            c5 = ws_report.cell(row=r_idx, column=5, value=l2)
            c5.font = bold_font
            c5.fill = sub_fill
            c5.alignment = align_left_mid
            c5.border = border_all
            ws_report.merge_cells(start_row=r_idx, start_column=6, end_row=r_idx, end_column=7)
            c6 = ws_report.cell(row=r_idx, column=6, value=v2)
            c6.font = regular_font
            c6.alignment = align_left_mid
            for cm in range(6, 8):
                ws_report.cell(row=r_idx, column=cm).border = border_all
        else:
            ws_report.merge_cells(start_row=r_idx, start_column=5, end_row=r_idx, end_column=7)
            for cm in range(5, 8):
                ws_report.cell(row=r_idx, column=cm).border = border_all

    # Row 8: ROUND 1 + Environment
    ws_report.row_dimensions[8].height = 26
    ws_report["A8"] = "ROUND 1"
    ws_report["A8"].font = header_font
    ws_report["A8"].fill = navy_fill
    ws_report["A8"].alignment = align_center
    ws_report["A8"].border = border_all

    ws_report.merge_cells("B8:G8")
    ws_report["B8"] = "Environment: Windows 11 - Chrome / Edge (Desktop 1920x1080 & Mobile 375x812)"
    ws_report["B8"].font = bold_font
    ws_report["B8"].fill = sub_fill
    ws_report["B8"].alignment = align_left_mid
    for cm in range(2, 8):
        ws_report.cell(row=8, column=cm).border = border_all

    # Row 9: Screen Headers (C9 = register, D9 = login, E9:F9 placeholders)
    ws_report.row_dimensions[9].height = 26
    row9_labels = [(2, "Status"), (3, "register"), (4, "login"), (5, "luyen-tap (Next)"), (6, "thi-thu (Next)"), (7, "Total Round 1")]
    for col_i, text in row9_labels:
        cell = ws_report.cell(row=9, column=col_i, value=text)
        cell.font = header_font if col_i in (2, 3, 4, 7) else Font(name=font_family, size=10, italic=True, color="E2E8F0")
        cell.fill = navy_fill
        cell.alignment = align_center
        cell.border = border_all

    # Rows 10-14: Pass, Fail, Untested, N/A, Total
    report_rows = [
        (10, "Pass", "J3", pass_fill),
        (11, "Fail", "J4", fail_fill),
        (12, "Untested", "J5", untested_fill),
        (13, "N/A", "J6", na_fill),
        (14, "Total", "J7", total_fill),
    ]
    for r_idx, st_label, ref_cell, fill in report_rows:
        ws_report.row_dimensions[r_idx].height = 22
        cb = ws_report.cell(row=r_idx, column=2, value=st_label)
        cb.font = bold_font
        cb.fill = fill
        cb.alignment = align_left_mid
        cb.border = border_all

        for col_scr, scr_sheet in ((3, "register"), (4, "login")):
            cs = ws_report.cell(row=r_idx, column=col_scr, value=f"={scr_sheet}!{ref_cell}")
            cs.font = bold_font if st_label == "Total" else regular_font
            cs.fill = fill if st_label == "Total" else PatternFill(fill_type=None)
            cs.alignment = align_center
            cs.border = border_all

        for col_empty in (5, 6):
            ce = ws_report.cell(row=r_idx, column=col_empty, value=0 if st_label != "Total" else f"=SUM({get_column_letter(col_empty)}10:{get_column_letter(col_empty)}13)")
            ce.font = regular_font
            ce.alignment = align_center
            ce.border = border_all

        cg = ws_report.cell(row=r_idx, column=7, value=f"=SUM(C{r_idx}:F{r_idx})")
        cg.font = bold_font
        cg.fill = fill
        cg.alignment = align_center
        cg.border = border_all

    report_widths = {1: 18, 2: 18, 3: 18, 4: 18, 5: 20, 6: 20, 7: 18}
    for col_i, w in report_widths.items():
        ws_report.column_dimensions[get_column_letter(col_i)].width = w

    # =========================================================================
    # SHEET 2: Test History
    # =========================================================================
    ws_history = wb.create_sheet(title="Test History")
    hist_headers = ["Tester", "Date", "Complete status", "History", "Note"]
    hist_widths = [22, 14, 18, 56, 48]
    ws_history.row_dimensions[1].height = 28

    for c_idx, (h_title, w) in enumerate(zip(hist_headers, hist_widths), start=1):
        cell = ws_history.cell(row=1, column=c_idx, value=h_title)
        cell.font = header_font
        cell.fill = navy_fill
        cell.alignment = align_center
        cell.border = border_all
        ws_history.column_dimensions[get_column_letter(c_idx)].width = w

    history_rows = [
        (
            "Hoang My Linh / QA Team",
            "30/11/2026",
            "Completed",
            f"Hoàn thành thiết kế và xuất bộ {len(register_cases)} Test Case chi tiết cho màn hình Đăng ký (register) dựa trên code thực tế tại resources/views/auth/register.blade.php và AuthController::register().",
            "Áp dụng các kỹ thuật kiểm thử thủ công (Phân vùng tương đương, Giá trị biên, Bảng quyết định, Đoán lỗi); bao phủ đầy đủ UI, Functional ([Happy]/[Unhappy]/[Normal]/[Abnormal]) và Non-Functional (XSS, SQLi, CSRF, Concurrency).",
        ),
        (
            "Hoang My Linh / QA Team",
            "30/11/2026",
            "Completed",
            f"Hoàn thành thiết kế và xuất bộ {len(login_cases)} Test Case chi tiết cho màn hình Đăng nhập (login) dựa trên code thực tế tại resources/views/auth/login.blade.php và AuthController::login().",
            "Bao phủ toàn bộ kiểm thử thủ công: UI/Responsive, Email/Password/Remember Me/Google OAuth/OTP, phân quyền Student vs Admin, Intended Redirect, khóa tài khoản (isLocked), XSS, SQLi, CSRF, Session Fixation, Double-click & Offline.",
        ),
    ]
    for r_idx, row_vals in enumerate(history_rows, start=2):
        ws_history.row_dimensions[r_idx].height = 52
        for c_idx, val in enumerate(row_vals, start=1):
            cell = ws_history.cell(row=r_idx, column=c_idx, value=val)
            cell.font = regular_font
            cell.alignment = align_center if c_idx <= 3 else align_left_mid
            cell.border = border_all
            if r_idx % 2 == 1:
                cell.fill = zebra_fill

    ws_history.freeze_panes = "A2"

    # =========================================================================
    # HELPER TẠO SHEET CHUYÊN BIỆT CHO TỪNG MÀN HÌNH
    # =========================================================================
    def populate_screen_sheet(sheet_name: str, report_title: str, module_name: str, cases: List[TestCaseRow]) -> None:
        ws = wb.create_sheet(title=sheet_name)

        ws.row_dimensions[1].height = 24
        ws.row_dimensions[2].height = 24
        ws.merge_cells("J1:K1")
        ws["J1"] = "Round 1"
        ws["J1"].font = header_font
        ws["J1"].fill = navy_fill
        ws["J1"].alignment = align_center
        ws["J1"].border = border_all
        ws["K1"].border = border_all

        ws["J2"] = "Chrome Desktop / Mobile Responsive"
        ws["J2"].font = bold_font
        ws["J2"].fill = sub_fill
        ws["J2"].alignment = align_center
        ws["J2"].border = border_all

        ws["K2"] = "Note"
        ws["K2"].font = bold_font
        ws["K2"].fill = sub_fill
        ws["K2"].alignment = align_center
        ws["K2"].border = border_all

        ws.merge_cells("B3:H7")
        ws["B3"] = report_title
        ws["B3"].font = Font(name=font_family, size=15, bold=True, color="1E3A8A")
        ws["B3"].fill = sub_fill
        ws["B3"].alignment = align_center
        for r_m in range(3, 8):
            for c_m in range(2, 9):
                ws.cell(row=r_m, column=c_m).border = border_all

        summary_rows = [
            (3, "Pass", "=COUNTIF(J10:J500,$I3)", pass_fill),
            (4, "Fail", "=COUNTIF(J10:J500,$I4)", fail_fill),
            (5, "Untested", "=COUNTIF(J10:J500,$I5)", untested_fill),
            (6, "N/A", "=COUNTIF(J10:J500,$I6)", na_fill),
            (7, "Total", "=COUNTA(F10:F500)", total_fill),
        ]
        for r_idx, label, formula, fill in summary_rows:
            ws.row_dimensions[r_idx].height = 20
            ci = ws.cell(row=r_idx, column=9, value=label)
            cj = ws.cell(row=r_idx, column=10, value=formula)
            ck = ws.cell(row=r_idx, column=11, value=f"=IF($J$7>0, J{r_idx}/$J$7, 0)")
            ci.font = bold_font
            ci.fill = fill
            ci.alignment = align_left_mid
            ci.border = border_all

            cj.font = bold_font
            cj.fill = fill
            cj.alignment = align_center
            cj.border = border_all

            ck.font = bold_font if label == "Total" else regular_font
            ck.fill = fill
            ck.alignment = align_center
            ck.number_format = "0.0%"
            ck.border = border_all

        tc_headers = [
            ("ID", 6),
            ("Screen", 14),
            ("Module", 12),
            ("Category", 16),
            ("Priority", 11),
            ("Name", 44),
            ("Precondition", 34),
            ("Steps", 48),
            ("Expected Result", 46),
            ("Test Result", 16),
            ("Actual Result", 26),
        ]
        ws.row_dimensions[9].height = 28
        for c_idx, (col_name, col_width) in enumerate(tc_headers, start=1):
            cell = ws.cell(row=9, column=c_idx, value=col_name)
            cell.font = header_font
            cell.fill = navy_fill
            cell.alignment = align_center
            cell.border = border_all
            ws.column_dimensions[get_column_letter(c_idx)].width = col_width

        current_row = 10
        for idx, (category, priority, name, precond, steps, expected) in enumerate(cases, start=1):
            row_values = [
                idx,
                sheet_name,
                module_name,
                category,
                priority,
                name,
                precond,
                steps,
                expected,
                "Untested",
                "",
            ]
            for c_idx, val in enumerate(row_values, start=1):
                cell = ws.cell(row=current_row, column=c_idx, value=val)
                cell.font = regular_font
                cell.border = border_all
                if c_idx in (1, 2, 3, 4, 5, 10):
                    cell.alignment = align_center
                else:
                    cell.alignment = align_left

                if c_idx == 10:
                    cell.fill = untested_fill
                elif current_row % 2 == 1:
                    cell.fill = zebra_fill

            line_count = max(
                steps.count("\n") + 1,
                len(steps) // 42 + 1,
                len(expected) // 40 + 1,
                len(name) // 38 + 1,
            )
            ws.row_dimensions[current_row].height = max(28, min(140, line_count * 15 + 8))
            current_row += 1

        last_data_row = current_row - 1
        dv = DataValidation(
            type="list",
            formula1='"Pass,Fail,Untested,N/A"',
            allow_blank=False,
            showDropDown=False,
        )
        ws.add_data_validation(dv)
        dv.add(f"J10:J{max(500, last_data_row)}")

        ws.freeze_panes = "A10"
        ws.auto_filter.ref = f"A9:K{last_data_row}"

    populate_screen_sheet("register", "REPORT - MÀN HÌNH ĐĂNG KÝ (REGISTER)", "Auth", register_cases)
    populate_screen_sheet("login", "REPORT - MÀN HÌNH ĐĂNG NHẬP (LOGIN)", "Auth", login_cases)

    wb.save(OUTPUT_PATH)

    print(f"Generated: {OUTPUT_PATH}")
    for s_name, s_cases in (("register", register_cases), ("login", login_cases)):
        print(f"Total Test Cases in sheet '{s_name}': {len(s_cases)}")
        cat_counts: Dict[str, int] = {}
        for cat, *_ in s_cases:
            cat_counts[cat] = cat_counts.get(cat, 0) + 1
        for cat, cnt in cat_counts.items():
            print(f"  - {cat}: {cnt}")


if __name__ == "__main__":
    create_workbook()
