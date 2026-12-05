# Đặc Tả Màn Hình Toàn Hệ Thống StudyPrep (QA Test Case Baseline)

> Tài liệu trích xuất trực tiếp từ mã nguồn dự án **StudyPrep** (`routes/web.php`, `routes/auth.php`, `resources/views/`, `public/css/`, `app/Http/Controllers/`). Mọi tên route, file view, class CSS, mã màu HEX, trường nhập liệu, thông báo lỗi/thành công đều phản ánh đúng mã nguồn thực tế để làm căn cứ viết Test Case.

---

## Thông số Design System dùng chung (Shared Layouts & Components)

### 1. Phân hệ Học viên (`layouts/app.blade.php`, `studyprep-core.css`, `components/header.blade.php`, `components/sidebar.blade.php`)
- **Font:** `'Nunito', 'Instrument Sans', ui-sans-serif, system-ui, sans-serif`
- **Màu nền & Chữ cốt lõi (`studyprep-core.css`):**
  - `--sp-bg-app`: `#F9F9FF` | `--sp-bg-card`: `#FFFFFF` | `--sp-bg-surface`: `#F8FAFC` | `--sp-border`: `#EEF1F7`
  - `--sp-primary`: `#0076FE` | Hover: `#0060D0` | Light: `#EBF4FF` | Subtle: `#F0F7FF`
  - `--sp-success`: `#059669` (`#E8FDF3`, border `#BBF7D0`) | `--sp-warning`: `#D97706` (`#FEF7EA`, border `#FDE68A`) | `--sp-danger`: `#DC2626` (`#FEECEB`, border `#FECACA`) | `--sp-purple`: `#8B5CF6`
  - `--sp-text-main`: `#111C2D` | `--sp-text-body`: `#334155` | `--sp-text-muted`: `#64748B` | `--sp-text-light`: `#94A3B8`
- **Sidebar Học viên (`components/sidebar.blade.php`, `sidebar.css`):**
  - Nhóm `HỌC`: `Luyện tập` (`/luyen-tap`), `Thi thử` (`/thi-thu`), `Từ vựng` (`/tu-vung`)
  - Nhóm `TIẾN ĐỘ` (`require_auth`): `Phân tích` (`/phan-tich`), `Lịch sử` (`/lich-su`), `Cải thiện` (`/cai-thien`), `Mục tiêu` (`/muc-tieu-trang-chu`)
  - Mobile (`< 768px`): Nút `.sp-sidebar-toggle` mở drawer trượt kèm `.sp-sidebar-backdrop`, nhấn `Esc` hoặc chọn link để đóng.
- **Header Học viên (`components/header.blade.php`):**
  - Cao `80px`, nền `#FFFFFF`, viền dưới `1px solid #EEF1F7`.
  - Gồm các nút icon tròn (`42x42px`, hover `#F3F7FD`): Cài đặt (`/cai-dat`), Hồ sơ (`/ho-so`), Thông báo (dropdown), Hỗ trợ (`.sp-header__support-btn`, nền `#E9F2FE`, chữ `#0076FE`).

### 2. Phân hệ Quản trị (`layouts/admin.blade.php`, `public/css/admin.css`, `components/admin/sidebar.blade.php`)
- **Font:** `'Instrument Sans', 'Nunito', ui-sans-serif, system-ui, sans-serif`
- **Title mặc định:** `@yield('title', 'Tổng quan Dashboard') | StudyPrep Admin`, Favicon: `favicon.svg`
- **Mã màu Admin (`admin.css`):**
  - `--admin-canvas`: `#f7f8fd` | `--admin-white`: `#ffffff` | `--admin-border-subtle`: `#edf0f7`
  - `--admin-primary`: `#3b35dc` | Hover: `#312cb6` | Light: `#eef2ff` | Badge: `#ede9fe` (chữ `#4338ca`)
  - `--admin-text-main`: `#0f172a` | `--admin-text-muted`: `#64748b` | `--admin-text-subtle`: `#94a3b8`
- **Sidebar Admin (`260px`):**
  - Logo `images/logo.svg` + Badge `ADMIN PORTAL`
  - Nhóm `TỔNG QUAN`: `Dashboard` (`admin.dashboard`)
  - Nhóm `QUẢN LÝ ĐÀO TẠO`: `Đề thi` (`admin.tests.index`), `Ngân hàng câu hỏi` (`admin.questions.index`), `Từ vựng & Flashcards` (`admin.vocabularies.index`)
  - Nhóm `QUẢN TRỊ HỆ THỐNG`: `Quản lý người dùng` (`admin.users.index`)
- **Topbar Admin:** Breadcrumb bên trái + Tên Admin (`Super Admin`) & form `Đăng xuất` (`POST admin.logout`) bên phải; Mobile (`< 1024px`) có nút `.admin-mobile-toggle` mở drawer.

---

# NHÓM A — XÁC THỰC & CÔNG KHAI (AUTH / GUEST)

## A1. Đăng nhập (`/login`)
1. **Định danh trang:**
   - Route Name: `login` (`GET /login`), `login.store` (`POST /login`), alias `admin.login` (`/admin/login` -> redirect `/login`)
   - Middleware: `guest` (riêng `POST /login` có `throttle:10,1,studyprep-email-login`)
   - View: `resources/views/auth/login.blade.php` | Controller: `App\Http\Controllers\AuthController@showLogin`, `@login`
2. **Header & Điều hướng:**
   - `<title>`: `Đăng nhập | StudyPrep` | Favicon: `favicon.svg`
   - Không có Sidebar. Cột phải (`.auth-right`) có link `← Trang chủ` (`route('luyen-tap')`) và nút `Đăng ký` (`route('register')`).
3. **Mã màu & Thông số UI:**
   - Nền trang: `#EEF2F7` | Card `.auth-container`: `#FFFFFF`, `max-width: 960px`, `border-radius: 20px`, grid `60% 40%`
   - Cột phải `.auth-right`: `#0076FE`, chữ vàng `--sp-yellow`: `#FFD700`
   - Nút chính `ĐĂNG NHẬP`: full-width, `height: 48px`, `border-radius: 14px`, `#0076FE`
   - Nút Google `.google-btn`: nền `#F0F3F7`, viền `#CBD5E1`, shadow `0 4.5px 0 #CBD5E1`, hover `#E8EDF3`
   - Input `.sp-control`: nền `#F8FAFD`, viền `1.5px #E2E8F0`, focus `#FFFFFF` + `#0057BF`, lỗi `.has-error` viền `#BA1A1A`
4. **UI Inventory:**
   - Logo `images/logo.svg` (`alt="StudyPREP"`), `H1`: `Chào mừng trở lại!`, mô tả: `Vui lòng nhập thông tin để truy cập không gian học tập của bạn.`
   - Nút `Đăng ký` (`route('register')`), nút `Đăng nhập bằng Google` (`route('google.redirect')`), divider `HOẶC ĐĂNG NHẬP BẰNG EMAIL`.
   - Form `POST`: `input[name="email"][type="email"]` (placeholder `Nhập email của bạn`), `input[name="password"][type="password"]` (placeholder `Nhập mật khẩu`, có nút mắt `.sp-iconbtn`), `input[name="remember"][type="checkbox"]` (`Ghi nhớ đăng nhập`), link `Quên mật khẩu?` (`route('password.request')`), nút submit `ĐĂNG NHẬP`.
   - Responsive: `<= 767px` ẩn `.auth-right`, chuyển 1 cột full-height; `<= 479px` padding `40px 20px 28px`.
5. **Chức năng & Nghiệp vụ:**
   - Validate `email` (`required|email`), `password` (`required|string`).
   - Kiểm tra `! $user || $user->isLocked()`. Hỗ trợ `remember` (`Auth::attempt(..., $remember)`), `session()->regenerate()`.
   - Điều hướng theo role: `isAdmin()` -> `admin.dashboard`; Học viên -> `intended('/luyen-tap')`.
6. **Thông điệp hiển thị:**
   - Lỗi đăng nhập / khóa tài khoản (`email`): `"Thông tin đăng nhập không hợp lệ hoặc tài khoản bị khóa."`
   - Thành công (`session('status')` / `session('success')`): `"Đăng xuất thành công!"`, `"Đặt lại mật khẩu thành công. Hãy đăng nhập bằng mật khẩu mới."`
   - `@error('otp')` khi lỗi luồng Google/OTP.
7. **Trọng tâm Test Case:** Đăng nhập đúng/sai role (`student` vs `admin`), tài khoản `LOCKED`, `intended()` redirect, `remember=1/0`, giữ `old('email')` & xóa password, XSS/SQLi/CSRF 419, middleware `guest`.

---

## A2. Đăng ký (`/register`)
1. **Định danh trang:**
   - Route Name: `register` (`GET /register`), `register.store` (`POST /register`)
   - Middleware: `guest` (`POST /register` có `throttle:5,1,studyprep-email-register`)
   - View: `resources/views/auth/register.blade.php` | Controller: `AuthController@showRegister`, `@register`
2. **Header & Điều hướng:**
   - `<title>`: `Tạo tài khoản mới | StudyPrep` | Favicon: `favicon.svg`
   - Cột phải: link `← Trang chủ` (`route('luyen-tap')`), nút `Đăng nhập` (`route('login')`).
3. **Mã màu & Thông số UI:**
   - Đồng bộ `login.blade.php`: nền `#EEF2F7`, card `#FFFFFF`, panel xanh `#0076FE`, chữ vàng `#FFD700`, input `#F8FAFD` / `#0057BF` / `#BA1A1A`.
4. **UI Inventory:**
   - Logo `images/logo.svg`, `H1`: `Tạo tài khoản mới!`, mô tả: `Vui lòng nhập thông tin để bắt đầu hành trình học tập cùng bạn.`
   - Nút `Đăng ký bằng Google` (`route('google.register.start')`), divider `HOẶC ĐĂNG KÝ BẰNG EMAIL`.
   - Form `POST`: `input[name="name"][type="text"]` (`Họ tên của bạn`), `input[name="email"][type="email"]` (`Nhập email của bạn`), `input[name="password"][type="password"]` (`Nhập mật khẩu (tối thiểu 8 ký tự)`, có nút mắt `.sp-iconbtn`), nút submit `ĐĂNG KÝ`.
   - Cột phải: `Get Started`, `Đã có tài khoản?`, nút `Đăng nhập`. Responsive `<= 767px` ẩn `.auth-right`.
5. **Chức năng & Nghiệp vụ:**
   - Validate: `name` (`required|string|max:255`), `email` (`required|email|max:255|unique:users,email`), `password` (`required|Password::min(8)`).
   - Lưu DB: `user_name = email`, `full_name = name`, `password_hash = Hash::make(...)`, `role = 'student'`, `status = 'ACTIVE'`. Tự động `Auth::login($user)`, `session()->regenerate()`, redirect `/luyen-tap`.
6. **Thông điệp hiển thị:**
   - `name.required`: `"Vui lòng nhập họ tên."`
   - `email.required`: `"Vui lòng nhập email."` | `email.email`: `"Email không hợp lệ."` | `email.unique`: `"Email đã được đăng ký."`
   - `password.required`: `"Vui lòng nhập mật khẩu."`
   - Flash `success`: `"Đăng ký thành công!"` | `@error('google')`, `@error('otp')`.
7. **Trọng tâm Test Case:** Biên độ dài `name` (`255/256`), `password` (`7/8` ký tự), email trùng (hoa/thường), `Hash::make()`, không gán được `role=admin`, XSS/CSRF/double-click.

---

## A3. Quên mật khẩu (`/forgot-password`)
1. **Định danh trang:**
   - Route Name: `password.request` (`GET /forgot-password`), `password.email` (`POST /forgot-password`), alias `/quen-mat-khau`
   - Middleware: `guest` (`POST` có `throttle:5,1,studyprep-reset-send`)
   - View: `resources/views/auth/forgot-password.blade.php` | Controller: `EmailOtpController@sendResetCode`
2. **Header & Điều hướng:**
   - `<title>`: `Quên mật khẩu | StudyPrep` | Favicon: `favicon.svg`
   - Link quay lại trang Đăng nhập (`route('login')`).
3. **Mã màu & Thông số UI:**
   - Nền `#EEF2F7`, card `.auth-card` (`max-width: 440px`, `border-radius: 30px`, `#FFFFFF`), icon tròn `.auth-icon-circle` `#0076FE` (72x72px, success `#00B87A`), chữ chính `#111C2D`, mô tả `#5B677A`.
4. **UI Inventory:**
   - Icon vòng tròn xanh, `H1`: `Quên mật khẩu?`, mô tả hướng dẫn.
   - Form `POST`: `input[name="email"]` (placeholder `Nhập email của bạn`), nút `GỬI MÃ XÁC NHẬN`.
5. **Chức năng & Nghiệp vụ:**
   - Validate `email` (`required|email`), gửi mã OTP 6 chữ số về email qua `EmailOtpController::sendResetCode`, chuyển sang màn hình nhập OTP (`auth.otp.form` với `flow=reset`).
6. **Thông điệp hiển thị:**
   - `email.required`: `"Vui lòng nhập email đã đăng ký."` | `email.email`: `"Địa chỉ email không hợp lệ."`
7. **Trọng tâm Test Case:** Email hợp lệ/sai định dạng/không tồn tại, rate-limit `5 lần/phút`, XSS input email.

---

## A4. Xác thực OTP & Đặt lại mật khẩu (`/auth/code/{flow}`, `/reset-password`)
1. **Định danh trang:**
   - Routes (`routes/auth.php`): `auth.otp.form` (`GET /auth/code/{flow}`), `auth.otp.verify` (`POST /auth/code/{flow}`), `auth.otp.resend` (`POST /auth/code/{flow}/resend`), `password.update` (`POST /reset-password`), `google.register.form` / `verify` / `password`
   - Middleware: `guest` + throttle (`10,1` verify, `5,1` resend)
   - View: `resources/views/auth/email-otp.blade.php` | Controller: `EmailOtpController`, `StudyPasswordResetController`
2. **Header & Điều hướng:** Modal/Card OTP hiển thị trên luồng `login`, `register`, `reset`.
3. **Mã màu & Thông số UI:**
   - Nền `#eef2f7`, chữ `#111827`, nút xanh `#005cc7` / `#004fae` / `#0053bf`, lỗi `#b42318`, viền `#b6c3d4` / `#dce4ee`.
4. **UI Inventory:**
   - Tiêu đề `{{ $title }}`, `input[name="challenge"]` (hidden), `input[name="code"]` (6 chữ số), nút `Xác nhận mã`, nút `Gửi lại mã`.
   - Bước đặt mật khẩu mới (`flow === 'reset'` hoặc đăng ký Google): `input[name="password"]`, `input[name="password_confirmation"]`, nút `Lưu mật khẩu mới` / `Hoàn tất`.
5. **Chức năng & Nghiệp vụ:**
   - Kiểm tra mã OTP 6 số, kiểm tra hết hạn, đếm ngược gửi lại mã, cập nhật mật khẩu mới (`min:8|confirmed` trong `EmailOtpController` hoặc `min:12|confirmed` trong `StudyPasswordResetController`).
6. **Thông điệp hiển thị:**
   - `"Mã đã hết hạn. Hãy chọn Gửi lại mã."`, `"Vui lòng nhập đủ 6 chữ số."`, `"Bạn cần xác nhận mã trước khi đặt mật khẩu mới."`, `"Hai mật khẩu không khớp."`, `"Mật khẩu cần ít nhất 8 ký tự."`, `"Đặt lại mật khẩu thành công. Hãy đăng nhập bằng mật khẩu mới."`
7. **Trọng tâm Test Case:** Mã OTP sai/hết hạn/đủ 6 số, mật khẩu xác nhận lệch, throttle resend/verify.

---

# NHÓM B — PHÂN HỆ HỌC VIÊN (STUDENT)

## B1. Trang chủ Luyện tập (`/luyen-tap`)
1. **Định danh trang:**
   - Route Name: `luyen-tap` (`GET /luyen-tap`), `/` redirect về `/luyen-tap`
   - Middleware: Public (`web`) — một số mục trên Sidebar yêu cầu `auth`
   - View: `resources/views/pages/luyen-tap.blade.php` (`css/pages/luyen-tap.css`)
2. **Header & Điều hướng:** Sidebar `active="luyen-tap"` + `x-header`.
3. **Mã màu & Thông số UI:** Nền `#F9F9FF`, Primary `#0076FE`, Teal `#0D9488`/`#CCFBF1`, Purple `#7C3AED`/`#EDE9FE`, Amber `#D97706`/`#FEF9C3`, Rose `#F43F5E`/`#FFE4E6`, chữ `#111C2D` / `#64748B`.
4. **UI Inventory:** `H1`: `Luyện tập`, các khu vực `Đang học`, `Luyện theo kỹ năng` (Nghe `/luyen-tap/nghe`, Đọc `/luyen-tap/doc`, Nói `/luyen-tap/noi`, Viết `/luyen-tap/viet`), `Củng cố từ vựng` (`/tu-vung`). Responsive: `1023.98px`, `767.98px`, `580px`, `479.98px`.
5. **Chức năng & Nghiệp vụ:** Điều hướng nhanh sang 4 kỹ năng, Thi thử, Từ vựng; hiển thị modal đăng nhập nếu khách click mục `require_auth`.
6. **Thông điệp hiển thị:** Không có form validation trực tiếp; hiển thị modal yêu cầu đăng nhập với khách.
7. **Trọng tâm Test Case:** Redirect `/` -> `/luyen-tap`, điều hướng 4 kỹ năng, hiển thị Mobile/Tablet, tốc độ tải `< 2s`.

---

## B2. Luyện tập Listening — Tổng quan & Chọn câu (`/luyen-tap/nghe`, `/luyen-tap/nghe/mo-ta-hinh`)
1. **Định danh trang:**
   - Routes: `luyen-tap.nghe` (`GET /luyen-tap/nghe`), `luyen-tap.nghe.mo-ta-hinh` (`GET /luyen-tap/nghe/mo-ta-hinh` -> redirect `/luyen-tap/nghe?part=1`)
   - View: `resources/views/pages/luyen-tap-nghe.blade.php` (`css/pages/luyen-tap-nghe.css`) | Controller: `ListeningPracticeController@index`
2. **Header & Điều hướng:** Sidebar `active="luyen-tap"` + `x-header`.
3. **Mã màu & Thông số UI:** Xanh `#0076FE`/`#0065DA`, Emerald `#00C27B`/`#00B773`/`#00925C`, Teal `#14B8A6`, chữ `#111C2D`/`#1E293B`/`#64748B`.
4. **UI Inventory:** `H1`: `Tất cả phần luyện`, thẻ chọn Part 1–4, nút `Bắt đầu →`, `Ôn lại →`.
5. **Chức năng & Nghiệp vụ:** Chọn Part 1–4 và số lượng câu hỏi để mở phiên làm bài (`/luyen-tap/nghe/lam-bai`).
6. **Thông điệp hiển thị:** Flash `error`: `"Vui lòng đăng nhập để ôn lại câu sai."`
7. **Trọng tâm Test Case:** Chọn từng Part 1–4, khách bấm ôn lại câu sai, responsive `< 640px`.

---

## B3. Luyện tập Listening — Làm bài & Kết quả (`/luyen-tap/nghe/lam-bai`, `/luyen-tap/nghe/ket-qua`)
1. **Định danh trang:**
   - Routes: `luyen-tap.nghe.lam-bai`, `luyen-tap.nghe.nop-bai` (`POST`), `luyen-tap.nghe.ket-qua`, `luyen-tap.nghe.xem-dap-an`
   - Views: `pages/nghe-lam-bai.blade.php`, `pages/nghe-ket-qua.blade.php` (`css/pages/nghe-lam-bai.css`, `css/pages/doc-ket-qua.css`) | Controller: `ListeningPracticeController`
2. **Header & Điều hướng:** `<title>`: `StudyPrep - {{ $partTitle }}`, nút thoát xác nhận `confirm`.
3. **Mã màu & Thông số UI:** Primary `#0076FE`/`#0056BD`, đúng `#22C55E`/`#16A34A`, sai `#EF4444`/`#DC2626`, cảnh báo `#FEF3C7`/`#92400E`.
4. **UI Inventory:**
   - Làm bài: `H1` (`Câu ...`), `input[name="run_id"]`, trình phát Audio (Play/Pause/Progress/Mute/Speed), ảnh Part 1, nút `← Câu trước`, `Câu sau →`, `Nộp bài & Xem đáp án →`.
   - Kết quả: Bộ lọc `Tất cả`, `Câu đúng`, `Câu sai`, `Chưa trả lời`, nút `Xem đáp án`, `Nghe lại`, `Quay lại`.
5. **Chức năng & Nghiệp vụ:** Part 2 chỉ hiển thị A/B/C; Part 1/3/4 hiển thị A/B/C/D; nộp bài chấm điểm và hiển thị transcript/giải thích.
6. **Thông điệp hiển thị:** `confirm`: `"Thoát bài luyện nghe? Kết quả đang làm sẽ không được lưu."`
7. **Trọng tâm Test Case:** Part 2 chỉ có 3 đáp án, audio lỗi/offline, nộp bài khi bỏ trống đáp án, confirm thoát.

---

## B4. Luyện tập Reading — Tổng quan, Làm bài & Kết quả (`/luyen-tap/doc`, `/hoan-thanh-cau`, `/ket-qua`)
1. **Định danh trang:**
   - Routes: `luyen-tap.doc`, `luyen-tap.doc.hoan-thanh-cau`, `luyen-tap.doc.tiep-tuc`, `luyen-tap.doc.luu-va-thoat` (`POST`), `luyen-tap.doc.kiem-tra-cau-hoi` (`POST`), `luyen-tap.doc.kiem-tra-nhom` (`POST`), `luyen-tap.doc.nop-bai` (`POST`), `luyen-tap.doc.ket-qua`
   - Views: `pages/luyen-tap-doc.blade.php`, `pages/doc-luyen-tap.blade.php`, `pages/doc-ket-qua.blade.php` (`css/pages/doc-practice.css`, `css/pages/doc-ket-qua.css`) | Controller: `ReadingPracticeController`
2. **Header & Điều hướng:** `<title>`: `StudyPrep - Luyện tập Part {{ $part ?? 5 }} · TOEIC Reading`.
3. **Mã màu & Thông số UI:** Indigo `#5B4BF5`/`#4A3AD4`, Primary `#0076FE`, đúng `#22C55E`/`#15803D`, sai `#EF4444`/`#991B1B`, nền `#F8FAFC`.
4. **UI Inventory:**
   - Tổng quan: `Tất cả phần luyện`, nút `Bắt đầu →`, `Tiếp tục →`, `Ôn lại →`.
   - Làm bài: Hidden inputs `part`, `question_ids`, `total_count`; khung đoạn văn bên trái (Part 6–7) & câu hỏi bên phải; nút `← Câu trước`, `💡 Giải thích`, `Dịch`, `Câu sau →`, `Lưu & Thoát`, `Nộp bài`.
   - Kết quả: Bộ lọc `Tất cả`, `Câu đúng`, `Câu sai`, `Chưa trả lời`, nút `Xem đáp án`, `Quay lại`.
5. **Chức năng & Nghiệp vụ:** Kiểm tra đáp án từng câu/từng nhóm qua AJAX, Lưu & Thoát để `resume` tiếp, Nộp bài chấm điểm.
6. **Thông điệp hiển thị:** Flash `error`: `"Vui lòng đăng nhập để tiếp tục bài luyện tập."`, `"Vui lòng đăng nhập để ôn lại câu sai."`, `"Vui lòng đăng nhập để xem kết quả bài luyện tập."`
7. **Trọng tâm Test Case:** Lưu & Thoát rồi Tiếp tục đúng tiến độ, Part 7 Double/Triple Passage hiển thị đủ đoạn văn, double-click Nộp bài, responsive 6 breakpoints (`360px`–`1200px`).

---

## B5. Luyện tập Speaking (`/luyen-tap/noi`, `/luyen-tap/noi/phat-am`)
1. **Định danh trang:**
   - Routes: `luyen-tap.noi` (`GET /luyen-tap/noi`), `luyen-tap.noi.phat-am`, `luyen-tap.phat-am`
   - Views: `pages/luyen-tap-noi.blade.php`, `pages/luyen-noi.blade.php`, `pages/doc-cau.blade.php`, `pages/doc-doan.blade.php` (`css/pages/ky-nang.css`, `css/pages/luyen-noi.css`, `css/pages/read-aloud.css`) | Controller: `SpeakingPracticeController`
2. **Header & Điều hướng:** `<title>`: `StudyPrep - Luyện nói (Speaking Practice)`, Sidebar `active="luyen-tap"`.
3. **Mã màu & Thông số UI:** Primary `#0076FE`, Emerald `#10B981`, Amber `#F59E0B`, Danger `#EF4444`, Info `#E0F2FE`/`#0369A1`.
4. **UI Inventory:**
   - Tổng quan: `Part 1: Read a Text Aloud` .. `Part 5: Express an Opinion`.
   - Luyện nói: Nút `Phát âm`, `Shadowing`, tốc độ `1x`, giọng `John`, `Dịch`, `Lưu`, `Báo cáo`, `← Câu trước`, `Câu tiếp →`, `✨ Chấm điểm AI`, nút ghi âm micro.
5. **Chức năng & Nghiệp vụ:** Đọc câu/đoạn mẫu, phát audio mẫu theo tốc độ, thu âm micro trình duyệt, gửi chấm điểm phát âm.
6. **Thông điệp hiển thị:** Trạng thái micro (chưa cấp quyền/đang thu/hoàn tất).
7. **Trọng tâm Test Case:** Từ chối quyền Micro, ghi âm quá ngắn/quá dài, chuyển câu trước/sau.

---

## B6. Luyện tập Writing (`/luyen-tap/viet`, `/luyen-tap/viet-cau`, `/luyen-tap/viet-doan`)
1. **Định danh trang:**
   - Routes: `luyen-tap.viet`, `luyen-tap.viet-cau`, `luyen-tap.viet-doan`
   - Views: `pages/luyen-tap-viet.blade.php`, `pages/viet-cau.blade.php`, `pages/viet-doan.blade.php` (`css/pages/ky-nang.css`, `css/pages/writing-practice.css`)
2. **Header & Điều hướng:** Sidebar `active="luyen-tap"` + `x-header`.
3. **Mã màu & Thông số UI:** Primary `#0076FE`, Success `#10B981`/`#DCFCE7`/`#166534`, chữ `#111C2D`/`#64748B`.
4. **UI Inventory:**
   - Tổng quan: `Luyện theo Kỹ năng` (`Viết câu`, `Viết đoạn văn`).
   - Làm bài: Bộ lọc `Tất cả`, `Basic Writing`, `Aptis Writing`, textarea placeholder `Nhập câu trả lời viết của bạn tại đây bằng tiếng Anh...` / `Viết đoạn văn / bài luận của bạn tại đây bằng tiếng Anh...`, nút `Hủy bỏ`, `🚀 Nộp bài & Chấm điểm (AI)`, `Lưu kết quả & Hoàn thành`.
5. **Chức năng & Nghiệp vụ:** Đếm từ/ký tự theo thời gian thực, nộp bài & lưu kết quả.
6. **Thông điệp hiển thị:** Cảnh báo khi textarea trống.
7. **Trọng tâm Test Case:** Chuỗi 5.000 ký tự + emoji + XSS `<script>`, bỏ trống/chỉ dấu cách, đếm từ chính xác.

---

## B7. Danh sách & Giới thiệu Đề thi thử (`/thi-thu`, `/thi-thu/gioi-thieu-de/{id}`)
1. **Định danh trang:**
   - Routes: `thi-thu`, `thi-thu.gioi-thieu-de`, `thi-thu.bat-dau` (`POST /thi-thu/bat-dau/{id}`)
   - Views: `pages/thi-thu.blade.php`, `pages/thi-thu-gioi-thieu-de.blade.php` | Controller: `MockTestController@index`, `@intro`, `@start`, `@createDynamicTest`
2. **Header & Điều hướng:** Sidebar `active="thi-thu"` + `x-header`.
3. **Mã màu & Thông số UI:** Indigo `#514bff`/`#4941ed`, Emerald `#059669`/`#047857`, Navy `#17213b`, chữ `#334155`/`#64748b`.
4. **UI Inventory:**
   - `/thi-thu`: `H1` `Thi thử TOEIC & Kiểm tra đầu vào`, nút `＋ Tạo đề mới`, danh sách loại đề (`PLACEMENT TEST`, `TOEIC L&R`, `SPEAKING & WRITING`), modal tạo đề ngẫu nhiên (`type`, `name` placeholder `Ví dụ: TOEIC Full Test Ngẫu nhiên #01`).
   - `/thi-thu/gioi-thieu-de/{id}`: `Thông tin đề thi`, bảng lịch sử thi (`Ngày thi`, `Hình thức`, `Thời gian`, `Kết quả`, `Trạng thái`), chọn `exam_mode`, `selected_skill`, `exam_parts[]`, nút `Chọn tất cả`, `Bắt đầu thi →`.
5. **Chức năng & Nghiệp vụ:** Chọn chế độ Full Test / Mini Test theo Part, kiểm tra lượt thi khả dụng (energy), tạo `TestAttempt`.
6. **Thông điệp hiển thị:**
   - Flash `error`: `"Vui lòng chọn ít nhất một phần thi (Part) để bắt đầu."`, `"Phần thi bạn chọn hiện chưa có câu hỏi nào trong đề. Vui lòng chọn phần khác."`, `"Bạn đã hết lượt thi khả dụng. Hãy hoàn thành Flashcard từ vựng để nhận thêm lượt."`, `"Ngân hàng câu hỏi hiện chưa có câu hỏi nào khả dụng để tạo đề."`, `"Chưa có đề thi nào trong hệ thống."`
7. **Trọng tâm Test Case:** Chưa chọn Part nào, hết lượt thi, đề rỗng câu hỏi, khách bấm Bắt đầu.

---

## B8. Giao diện Làm bài Thi thử (`/thi-thu/giao-dien-thi/{attemptId}`)
1. **Định danh trang:**
   - Routes: `thi-thu.giao-dien-thi` (`GET /thi-thu/giao-dien-thi/{attemptId}`), `thi-thu.nop-bai` (`POST /thi-thu/nop-bai/{attemptId}`), `thi-thu-giao-dien-thi`
   - View: `pages/thi-thu-giao-dien-thi.blade.php` | Controller: `MockTestController@exam`, `@submit`, `@saveAndExit`, `@discardAttempt`
2. **Header & Điều hướng:** Full-screen Topbar `.exam-topbar`: Logo `StudyPrep`, nút thoát `×`, badge `Q 1/{{ $totalQuestions }}`, Timer `◷`, nút `← Câu trước`, `💡 Giải thích`, `Câu sau →`, Palette `⊞`, Bookmark `⚐`, `✈ Nộp bài`.
3. **Mã màu & Thông số UI:** Primary `#0284c7`, Indigo `#4f46e5`/`#4338ca`, Success `#10b981`/`#22c55e`, Amber `#d97706`, Navy `#171a35`.
4. **UI Inventory:** Màn hình Directions đầu Part (`#directionsView`, nút `BẮT ĐẦU`), `.exam-workspace` 2 cột (nội dung/audio/ảnh/stimulus bên trái, phiếu đáp án bên phải), `#palettePopover` lưới câu hỏi, modal `Xác nhận nộp bài thi`, modal `Rời khỏi bài thi?`.
5. **Chức năng & Nghiệp vụ:** Đếm ngược server-aligned `remainingSeconds`, tự động nộp bài khi hết giờ, lưu đáp án & Bookmark, thoát không lưu hoặc lưu thoát.
6. **Thông điệp hiển thị:**
   - `confirm`: `"Bạn có chắc chắn muốn thoát không lưu? Lượt thi này sẽ được hủy và không làm rác CSDL."`
   - Flash `success` (saveAndExit): `"Đã lưu tiến trình bài thi thành công. Bạn có thể tiếp tục làm bất cứ lúc nào!"`
7. **Trọng tâm Test Case:** Tự nộp khi đồng hồ về `00:00:00`, F5 giữ đúng thời gian còn lại, IDOR truy cập `attemptId` người khác, Directions audio Part 1–4.

---

## B9. Kết quả & Giải thích chi tiết Thi thử (`/thi-thu/ket-qua/{attemptId}`)
1. **Định danh trang:**
   - Routes: `thi-thu.ket-qua` (`GET /thi-thu/ket-qua/{attemptId}`), `thi-thu-ket-qua`
   - View: `pages/thi-thu-ket-qua.blade.php` | Controller: `MockTestController@result`
2. **Header & Điều hướng:** Thanh điều hướng quay về `/thi-thu` hoặc `/lich-su`.
3. **Mã màu & Thông số UI:** Emerald `#059669`, Blue `#2864ff`, Indigo `#5b50ff`/`#493de0`, Navy `#171a35`.
4. **UI Inventory:** Tên đề thi, điểm Listening / Reading / Tổng điểm TOEIC, thống kê đúng/sai từng Part, danh sách câu hỏi kèm đáp án chọn, đáp án đúng và giải thích.
5. **Chức năng & Nghiệp vụ:** Chấm điểm quy đổi TOEIC, đối chiếu từng câu, lọc câu sai, phát lại audio.
6. **Thông điệp hiển thị:** Trạng thái `COMPLETED` mới xem được kết quả.
7. **Trọng tâm Test Case:** Xem kết quả của attempt `IN_PROGRESS` (chặn), IDOR `attemptId` user khác, đề 200 câu hiển thị mượt.

---

## B10. Học Từ vựng, Chủ đề Cá nhân & Flashcards (`/tu-vung`, `/tu-vung/{topicId}`, `/chon-tu`, `/flashcard`)
1. **Định danh trang:**
   - Routes: `tu-vung`, `tu-vung.show`, `tu-vung.chon-tu`, `tu-vung.flashcard`, `tu-vung.check-answer` (`POST`), `tu-vung.vocabularies.update-status` (`PATCH`), và `PersonalTopicController` CRUD (`/tu-vung/chu-de*` với `auth`)
   - Views: `pages/tu-vung.blade.php`, `pages/tu-vung-danh-sach.blade.php`, `pages/tu-vung-chon-tu.blade.php`, `pages/tu-vung-flashcard.blade.php`
2. **Header & Điều hướng:** Sidebar `active="tu-vung"` + `x-header`.
3. **Mã màu & Thông số UI:** Primary `#0076FE`/`#0053BF`, Sky `#0EA5E9`/`#E0F2FE`, Amber `#F59E0B`/`#D97706`/`#FFFBEB`, Emerald `#10B981`, Danger `#EF4444`/`#DC2626`.
4. **UI Inventory:**
   - `/tu-vung`: `Chủ đề của tôi`, `Chủ đề phổ biến`, nút `+ Tạo chủ đề`, modal tạo chủ đề (`name`, `description`).
   - `/tu-vung/{topicId}`: Sửa/Xóa chủ đề, `+ THÊM TỪ VỰNG` (`word`, `pronunciation`, `meaning_vi`, `part_of_speech`, `image_url`, `example_en`, `example_vi`), lọc `Tất cả`/`Nắm vững`/`Dễ quên`, sắp xếp A→Z / Z→A / CEFR.
   - `/chon-tu` & `/flashcard`: `Chọn tất cả`, `BẮT ĐẦU HỌC`, thẻ lật 2 mặt, input `Nhập từ nghe được...`, nút `Mình đã thuộc từ này`, `Kiểm tra`, `↻ Học lại phiên này`.
5. **Chức năng & Nghiệp vụ:** CRUD chủ đề & từ vựng cá nhân (kiểm tra quyền sở hữu), lật flashcard, kiểm tra chính tả/nghĩa, cộng lượt thi khi hoàn thành phiên.
6. **Thông điệp hiển thị:**
   - Validation `PersonalTopicController`: `"Vui lòng nhập tên chủ đề."`, `"Tên chủ đề không được vượt quá 100 ký tự."`, `"Mô tả không được vượt quá 1000 ký tự."`, `"Vui lòng chọn ít nhất một từ vựng để xóa."`, `"Vui lòng nhập từ tiếng Anh."`, `"Vui lòng nhập nghĩa tiếng Việt."`, `"URL hình ảnh không được vượt quá 500 ký tự."`
   - Flash `success`: `"Tạo chủ đề thành công!"`, `"Cập nhật chủ đề thành công!"`, `"Đã xóa các từ vựng được chọn!"`, `"Thêm từ vựng thành công!"`, `"Cập nhật từ vựng thành công!"`, `"Đã xóa từ vựng thành công!"`, `"Đã xóa chủ đề thành công!"`
   - Empty state Flashcard: `"Chưa có từ vựng nào được chọn"`.
7. **Trọng tâm Test Case:** IDOR sửa/xóa chủ đề người khác, khách tạo chủ đề (`auth`), lật thẻ & gõ kiểm tra từ, xóa hàng loạt từ.

---

## B11. Tiến độ Học tập — Phân tích, Lịch sử & Cải thiện (`/phan-tich`, `/lich-su`, `/cai-thien`)
1. **Định danh trang:**
   - Routes: `phan-tich`, `phan-tich.chi-tiet`, `lich-su` (`auth`), `lich-su.show` (`auth`), `lich-su.retry` (`auth`), `cai-thien`
   - Views: `pages/phan-tich-tong-quan.blade.php`, `pages/phan-tich.blade.php`, `pages/lich-su.blade.php`, `pages/cai-thien.blade.php` | Controllers: `StatisticsController`, `HistoryController`, `ImprovementController`
2. **Header & Điều hướng:** Sidebar `active="phan-tich" / "lich-su" / "cai-thien"` + `x-header`.
3. **Mã màu & Thông số UI:** Primary `#0076FE`, Indigo `#6366F1`/`#4F46E5`, Teal `#0D9488`, Emerald `#22C55E`/`#15803D`, Amber `#F59E0B`/`#D97706`, Danger `#DC2626`.
4. **UI Inventory:**
   - `/phan-tich`: Bộ lọc `7 ngày`, `30 ngày`, `90 ngày`, `Tất cả`, biểu đồ tỉ lệ đúng theo Part, điểm Full Test, `Top 3 điểm yếu`, `Hoạt động gần đây`.
   - `/lich-su`: Bộ lọc `range`, `type`, `part`, `sort`, ô tìm kiếm `q` (`Tìm kiếm bài tập, Part...`), nút `Xuất báo cáo`, `Xóa bộ lọc`, `Xem kết quả`, `Ôn lại`.
   - `/cai-thien`: Tab `Câu sai`, `Điểm yếu`, bộ lọc `Tất cả`, `Nghe`, `Đọc`, nút `Luyện ngay →`, `Làm lại`.
5. **Chức năng & Nghiệp vụ:** Thống kê theo khoảng thời gian, lọc lịch sử, ôn lại bài cũ, luyện lại câu hay sai.
6. **Thông điệp hiển thị:** Flash `error` (`HistoryController`): `"Vui lòng đăng nhập để xem lịch sử làm bài."`, `"Vui lòng đăng nhập để xem lại kết quả bài làm."`, `"Vui lòng đăng nhập để ôn lại bài làm."`
7. **Trọng tâm Test Case:** Học viên mới chưa có dữ liệu (empty state, không lỗi chia 0), IDOR `/lich-su/{attemptId}`, `attemptId` không tồn tại.

---

## B12. Hồ sơ Cá nhân, Mục tiêu & Cài đặt (`/ho-so`, `/muc-tieu-*`, `/cai-dat`)
1. **Định danh trang:**
   - Routes (`auth`): `ho-so`, `profile.update`, `profile.password` (`throttle:5,1`), `profile.avatar`, `google.link`, `muc-tieu-trang-chu`, `profile.goal.edit`, `profile.goal.update`, `cai-dat`, `settings.update` (`PUT /cai-dat`)
   - Views: `pages/ho-so.blade.php`, `pages/muc-tieu-trang-chu.blade.php`, `pages/muc-tieu-thiet-lap.blade.php`, `pages/cai-dat.blade.php`
2. **Header & Điều hướng:** Truy cập từ nút Avatar/Cài đặt trên Header hoặc Sidebar `Mục tiêu`.
3. **Mã màu & Thông số UI:** Emerald `#10a879`/`#10a675`, Danger `#d64c5e`/`#dc2626`, Primary `#0076FE`/`#087cff`, nền `#F8FAFC`.
4. **UI Inventory:**
   - `/ho-so`: `fullName`, `birthday`, `email`, `phone`, `gender`, `city`; nút `Đổi ảnh đại diện`, `Lưu thay đổi`, `Liên kết Google`; modal Đổi mật khẩu (`oldPassword`, `password`, `confirm`, nút `ĐỔI MẬT KHẨU`).
   - `/muc-tieu-*`: Radio `examType`, `overallTargetLR`, `listening`, `reading`, `examDateLR`, `overallTargetSW`, `speaking`, `writing`, `examDateSW`, nút `Hoàn tất` / `Chỉnh sửa mục tiêu`.
   - `/cai-dat`: Switch `system_notifications`, `notifications_enabled`, `browser_study_notifications`, `weekly_progress_email`, `auto_next_question`, select `daily_reminder_time`, `listening_speed`, nút `Lưu cài đặt`, `Quay lại`.
5. **Chức năng & Nghiệp vụ:** Cập nhật hồ sơ, upload avatar ảnh, đổi mật khẩu (`min:8|max:255|confirmed`), liên kết Google, lưu mục tiêu & cài đặt.
6. **Thông điệp hiển thị:**
   - `ProfileController`: `"Vui lòng nhập mật khẩu hiện tại."`, `"Vui lòng nhập mật khẩu mới."`, `"Mật khẩu mới phải có ít nhất 8 ký tự."`, `"Mật khẩu mới không được quá 255 ký tự."`, `"Mật khẩu xác nhận không khớp."`
   - `StudySettingController`: `"Vui lòng chọn giờ nhắc học."`, `"Giờ nhắc học không hợp lệ."`, `"Vui lòng chọn tốc độ nghe."`, `"Tốc độ nghe không hợp lệ."`
7. **Trọng tâm Test Case:** Rate limit `throttle:5,1` đổi mật khẩu, upload file `.exe/.pdf` thay ảnh avatar, điểm mục tiêu ngoài `0–990`.

---

# NHÓM C — PHÂN HỆ QUẢN TRỊ (ADMIN)

> Tất cả các màn hình Nhóm C đều đi qua middleware `['auth', 'admin']` và sử dụng layout `layouts/admin.blade.php`.

## C1. Admin Dashboard (`/admin/dashboard`)
1. **Định danh trang:** Route `admin.dashboard` (`GET /admin/dashboard`) | View: `admin/dashboard.blade.php` | Controller: `Admin\DashboardController@index`
2. **Header & Điều hướng:** Title `Tổng quan Dashboard | StudyPrep Admin`, Sidebar `active="dashboard"`.
3. **Mã màu & Thông số UI:** Canvas `#f7f8fd`, Card `#ffffff`, Primary `#3b35dc`, Teal `#0d9488`, Text `#0f172a`/`#64748b`.
4. **UI Inventory:** Lời chào động (`{{ $greeting['title'] }}, {{ $adminName }}! 👋`), các thẻ KPI tổng quan, biểu đồ `Xu hướng luyện thi & Lượt nộp bài`, khối `Hàng đợi kiểm duyệt & Chấm bài`.
5. **Chức năng & Nghiệp vụ:** Tổng hợp số liệu realtime từ DB và điều hướng nhanh sang các module quản lý.
6. **Thông điệp hiển thị:** `session('info')` nếu có.
7. **Trọng tâm Test Case:** Học viên truy cập bị chặn `403`, tốc độ tải `< 2s`, số liệu khớp DB.

---

## C2. Quản lý Đề thi — Danh sách & Tạo/Sửa (`/admin/tests`)
1. **Định danh trang:** Routes: `admin.tests.index`, `admin.tests.store`, `admin.tests.update`, `admin.tests.destroy` (alias `/admin/de-thi`) | View: `admin/tests/index.blade.php` | Controller: `Admin\TestController`
2. **Header & Điều hướng:** Title `Quản lý đề thi TOEIC | StudyPrep Admin`, Sidebar `active="tests"`.
3. **Mã màu & Thông số UI:** Primary `#3b35dc`, Indigo `#4f46e5`, Emerald `#059669`/`#a7f3d0`, Amber `#92400e`, Purple `#7e22ce`.
4. **UI Inventory:** Thanh tìm kiếm `search` (`Tìm theo tên đề thi, mã đề (VD: TEST-001)...`), select `type`, `status`, nút `Lọc`, `Thêm đề thi`; Bảng 8 cột (`Mã đề`, `Tên đề thi`, `Loại đề thi`, `Thời gian`, `Tiến độ câu hỏi`, `Trạng thái`, `Ngày tạo`, `Thao tác`); Modal Tạo/Sửa (`title`, `exam_type`).
5. **Chức năng & Nghiệp vụ:** Lọc, tạo mới, cập nhật, xóa đề thi; kiểm tra trùng tên đề thi (`unique`).
6. **Thông điệp hiển thị:**
   - Validation: `"Vui lòng nhập tên đề thi."`, `"Tên đề thi phải có ít nhất :min ký tự."`, `"Tên đề thi không vượt quá :max ký tự."`, `"Tên đề thi đã tồn tại, vui lòng đặt tên khác."`, `"Vui lòng chọn loại đề thi TOEIC."`, `"Loại đề thi không hợp lệ."`
   - Flash `success` / `error`.
7. **Trọng tâm Test Case:** Trùng tên đề thi, bỏ trống tiêu đề, XSS tên đề, học viên truy cập 403.

---

## C3. Chi tiết Đề thi & Batch TTS (`/admin/tests/{id}`)
1. **Định danh trang:** Routes: `admin.tests.show`, `save`, `cleanup-issues`, `questions.attach`, `questions.update`, `questions.detach` | View: `admin/tests/show.blade.php` | Controller: `Admin\TestController`
2. **Header & Điều hướng:** Breadcrumb + nút `Xem trước Đề thi` (`/thi-thu/giao-dien-thi?test_id=...`), `Chọn từ Ngân hàng`, `Lưu đề thi`, `Duyệt & Xuất bản`.
3. **Mã màu & Thông số UI:** Info `#0369a1`/`#7dd3fc`, Emerald `#059669`/`#6ee7b7`, Primary `#4f46e5`, Dark `#0f172a`.
4. **UI Inventory:** Tabs theo kỹ năng/Part, tìm kiếm `#Q-...`, bảng câu hỏi (`Mã & Part`, `Nội dung câu hỏi`, `Độ khó`, `Thao tác`), nút `Xóa nhanh câu trùng / sai kỹ năng`, Modal `Chọn câu hỏi từ Ngân hàng`, Modal sửa nhanh câu hỏi (`content`, `difficulty`, `correct_option`, `opt_a..opt_d`, `transcript`, `explanation`), Modal tiến trình **Batch TTS** (chunk 5 câu/request).
5. **Chức năng & Nghiệp vụ:** Gắn/sửa/gỡ câu hỏi, dọn câu trùng/sai kỹ năng, tự động chạy Batch TTS (bao gồm `directions_audio_url` cho Part 1–4) khi có `?auto_start_tts=1` hoặc `session('auto_start_tts')`.
6. **Thông điệp hiển thị:**
   - `confirm`: `"Gỡ nhanh {{ count($cleanupIds) }} câu trùng lặp / sai kỹ năng khỏi đề thi này? (Câu hỏi vẫn được giữ lại trong Ngân hàng câu hỏi)"`
   - Flash: `"Vui lòng chọn ít nhất một câu hỏi từ Ngân hàng câu hỏi để gắn vào đề."`, `"Đã cập nhật nội dung câu hỏi #Q-... trong đề ...!"`, `"Đã xóa câu hỏi #Q-... khỏi đề thi ...."`, `"Đề thi ... hiện không có câu hỏi trùng lặp hoặc sai kỹ năng nào cần gỡ."`
7. **Trọng tâm Test Case:** Auto-trigger Batch TTS 5 câu/chunk không timeout, gắn trùng câu hỏi, ID không tồn tại 404.

---

## C4. Quản lý Ngân hàng Câu hỏi (`/admin/questions`)
1. **Định danh trang:** Routes: `admin.questions.index`, `update`, `toggle-status`, `destroy`, `bulk-action`, `export` (alias `/admin/ngan-hang-cau-hoi`) | View: `admin/questions/index.blade.php` | Controller: `Admin\QuestionController`
2. **Header & Điều hướng:** Title `Ngân hàng câu hỏi TOEIC | StudyPrep Admin`, Sidebar `active="ngan-hang-cau-hoi"`.
3. **Mã màu & Thông số UI:** Primary `#4f46e5`/`#4338ca`, Emerald `#059669`/`#a7f3d0`, Sky `#0284c7`, Danger `#b91c1c`, Amber `#b45309`.
4. **UI Inventory:** Bộ lọc (`search`, `skill`, `part`, `difficulty`, `status`, `tag`), dropdown `Thao tác khác ▾`, bulk buttons (`Sinh Audio TTS`, `Gắn vào Đề thi`, `Phê duyệt nhanh`, `Xóa đã chọn`), bảng 7 cột (`checkbox`, `MÃ ID & PART`, `TRÍCH ĐOẠN / NỘI DUNG CÂU HỎI`, `KỸ NĂNG & DẠNG BÀI`, `LƯỢT DÙNG & TỈ LỆ ĐÚNG`, `TRẠNG THÁI`, `THAO TÁC`), Modal xem trước (`question-preview-modal.blade.php`) & Modal sửa nhanh.
5. **Chức năng & Nghiệp vụ:** Lọc đa điều kiện, xem trước câu hỏi (nghe audio, ghi âm thử, xem transcript), sửa/xóa/đổi trạng thái, gắn vào đề, xuất file, sinh TTS hàng loạt.
6. **Thông điệp hiển thị:**
   - Flash: `"Đã cập nhật câu hỏi #Q-... thành công!"`, `"Đã xóa câu hỏi #Q-... khỏi danh sách."`, `"Đã xóa vĩnh viễn câu hỏi #Q-... khỏi hệ thống."`, `"Vui lòng chọn ít nhất một câu hỏi để thực hiện thao tác."`, `"Không tìm thấy đề thi mục tiêu để gắn câu hỏi."`, `"Vui lòng chọn đề thi mục tiêu hợp lệ."`
7. **Trọng tâm Test Case:** Bulk action khi chưa tick câu nào, tìm kiếm SQL wildcard, phân trang giữ nguyên filter.

---

## C5. Thêm Câu hỏi Đơn & Nhóm Câu hỏi (`/admin/questions/create`, `/group/create`)
1. **Định danh trang:** Routes: `admin.questions.create`, `store`, `group.create`, `group.store` | Views: `admin/questions/create.blade.php`, `admin/questions/create-group.blade.php` | Controller: `Admin\QuestionController`
2. **Header & Điều hướng:** Titles `Thêm câu hỏi TOEIC mới`, `Tạo nhóm câu hỏi TOEIC`, Sidebar `active="ngan-hang-cau-hoi"`.
3. **Mã màu & Thông số UI:** Primary `#4f46e5`/`#4338ca`, Info `#0369a1`/`#bae6fd`, Emerald `#059669`/`#dcfce7`, Danger `#dc2626`/`#fee2e2`.
4. **UI Inventory:**
   - Câu đơn: `skill_key`, `section_id`, `difficulty`, `sequence_no`, `stimulus_text`, `image_file`, `audio_file`, `transcript`, `content`, `opt_a..opt_d`, `correct_option`, `explanation`, nút `Điền mẫu Part này`, `Sinh giọng đọc TTS`, `␣ Chèn chỗ trống (-------)`, `Xem trước`, `Lưu nháp`.
   - Nhóm: `section_id`, `test_pack`, `group_title`, `passage_1_title/content`, `passage_2_from/to/content`, danh sách `sub_questions[1..N]`, khung `Mô phỏng giao diện thi Live (Preview)`, nút `Lưu bản nháp`, `Lưu & Đưa vào ngân hàng đề`.
5. **Chức năng & Nghiệp vụ:** Ẩn/hiện field theo Part (Part 2 ẩn D, Listening có Transcript/TTS, Writing/Speaking ẩn A–D), upload ảnh/audio, tạo `QuestionSet` kèm nhiều câu con trong transaction.
6. **Thông điệp hiển thị:**
   - `"Vui lòng nhập nội dung câu hỏi."`, `"Vui lòng chọn phần thi (Part / Task)."`, `"Vui lòng nhập nội dung phương án A/B/C/D."`, `"Tệp hình ảnh không hợp lệ (hỗ trợ JPG, PNG, GIF, WEBP)."`, `"Tệp âm thanh không hợp lệ (hỗ trợ MP3, WAV, OGG, M4A, WEBM)."`, `"Vui lòng nhập tiêu đề nhóm câu hỏi."`, `"Vui lòng chọn phần thi TOEIC Part."`
7. **Trọng tâm Test Case:** Upload sai định dạng ảnh/audio, thiếu đáp án bắt buộc, chuỗi `stimulus` > 4.000 ký tự chứa `&`, `<`, `>`.

---

## C6. Nhập Câu hỏi Hàng loạt — Bulk Import (`/admin/questions/bulk-import`)
1. **Định danh trang:** Routes: `admin.questions.bulk-import`, `sample-docx`, `import.preview`, `import.pdf-preview`, `import` | View: `admin/questions/bulk-import.blade.php` | Controller: `Admin\QuestionBulkImportController`
2. **Header & Điều hướng:** Title `Nhập câu hỏi hàng loạt | StudyPrep`, nút `Tải file mẫu ▾`.
3. **Mã màu & Thông số UI:** Primary `#0F62FE`/`#1B365D`, Success `#047857`/`#ecfdf5`/`#a7f3d0`, Danger `#dc2626`/`#991b1b`, Border `#cbd5e1`/`#e2e8f0`.
4. **UI Inventory:** Chọn tệp chính `import_file` (`.docx`, `.pdf`, `.xlsx`, `.csv`), tệp đáp án `answer_file` (`.pdf`, `.docx`, ...), `import_scope` (`FULL_LR`, `LISTENING`, `READING`, `SPEAKING`, `WRITING`), `target_test_id`, `publish_status`, nút `Phân tích & Kiểm tra đề`.
5. **Chức năng & Nghiệp vụ:** Dọn thư mục `staging/import_*` quá 24h; gọi parser Word (`WordQuestionImportService` + `DocxToStandardXmlService`) hoặc PDF (`PdfExamImportService` + Python `pdf_toeic_extract.py` PyMuPDF/pdfplumber), nhận diện Part 1 scan (bỏ trang Directions/Example), Reading 100 câu (Part 5–7), ghép câu ngắt trang/ngắt cột.
6. **Thông điệp hiển thị:**
   - Validation: `"Vui lòng chọn Tệp đề thi chính (.docx, .xlsx, .csv hoặc .pdf)."`, `"Vui lòng chọn tệp Word (.docx) để phân tích & đối chiếu."`, `"Vui lòng chọn file PDF Đề thi (Question Booklet)."`, `"File đề thi phải có định dạng .pdf."`, `"File đáp án/transcript phải có định dạng .pdf."`
   - Errors: `"Không nhận diện được câu hỏi TOEIC nào trong tệp Word vừa tải lên..."`, `"Không thể phân tích file PDF: ..."` (bao gồm lỗi PDF khóa mật khẩu thân thiện, không HTTP 500).
7. **Trọng tâm Test Case:** PDF đặt mật khẩu, PDF Reading 100 câu (`de10` + `RC 10`), PDF Scan Part 1 (bỏ Directions/Example, đủ 6 ảnh 1..6), file rỗng/sai đuôi.

---

## C7. Màn hình Đối chiếu & Kiểm duyệt Staging (`/admin/questions/import/review/{batchId}`)
1. **Định danh trang:** Routes: `admin.questions.import.review`, `xml`, `commit`, `upload-image` | View: `admin/questions/bulk-import-review.blade.php` | Controller: `Admin\QuestionBulkImportController`
2. **Header & Điều hướng:** Title `Đối chiếu & Kiểm duyệt Đề thi | StudyPrep`, thanh Sticky Header `.srev-sticky-bar`.
3. **Mã màu & Thông số UI:** Primary `#0F62FE`/`#1B365D`, Sky `#0284c7`/`#0369a1`, Emerald `#047857`/`#10b981`, Purple `#6d28d9`, Dark `#0f172a`.
4. **UI Inventory:** Bộ đếm `Tổng`, `Hợp lệ`, `Lỗi`, `Có ảnh`, `Transcript TTS`; bộ lọc `Tất cả`, `Chỉ câu lỗi`, select Part, `Mở rộng tất cả`, nút tải XML, nút `Duyệt & Lưu vào Ngân hàng đề`; thẻ cụm 2 cột `.srev-split-grid` (bên trái nguồn gốc + ảnh + `Thay ảnh`/`Xóa ảnh`/dán `Ctrl+V`; bên phải form sửa `stimulus`, `transcript`, câu hỏi, đáp án, `Xóa cụm`, `Nghe thử Directions TTS`), `auto_generate_tts`, `publish_status`, `target_test_id`.
5. **Chức năng & Nghiệp vụ:** Sửa/xóa câu trên form, dán ảnh `Ctrl+V` hoặc upload ảnh AJAX, xuất XML chuẩn escaped (`ENT_XML1`), Commit tức thì vào DB (không block TTS đồng bộ) và redirect `/admin/tests/{id}?auto_start_tts=1`.
6. **Thông điệp hiển thị:**
   - `confirm`: `"Xóa toàn bộ cụm câu hỏi này khỏi danh sách đối chiếu?"`
   - Error khi hết hạn batch: `"Phiên đối chiếu đã hết hạn hoặc không tồn tại. Vui lòng tải lại tệp Word (.docx)."`
7. **Trọng tâm Test Case:** Bộ đếm `Có ảnh` khớp khi xóa/thêm ảnh, dán `Ctrl+V`, XML valid khi có `&`/`<`/`>`, Commit đề 200 câu không timeout.

---

## C8. Quản lý Từ vựng & Tạo Từ vựng (`/admin/vocabularies`, `/admin/vocabularies/create`)
1. **Định danh trang:** Routes: `admin.vocabularies.index`, `create`, `store`, `update`, `destroy`, `bulk-action`, `export`, `topics.*` | Views: `admin/vocabularies/index.blade.php`, `admin/vocabularies/create.blade.php` | Controller: `Admin\VocabularyController`
2. **Header & Điều hướng:** Titles `Quản lý Từ vựng & Flashcards`, `Thêm từ vựng & Thẻ học mới`, Sidebar `active="vocabularies"`.
3. **Mã màu & Thông số UI:** Indigo `#4f46e5`/`#4338ca`/`#1e1b4b`, Teal `#0f766e`/`#ccfbf1`, Amber `#D97706`, Danger `#dc2626`/`#fef2f2`.
4. **UI Inventory:** Bộ lọc `search`, `pos`, `level`, `topic_id`, bulk `Sinh Audio TTS`/`Gán vào bộ thẻ`/`Xóa`; bảng 7 cột (`checkbox`, `TỪ VỰNG & IPA`, `NGHĨA & ĐỊNH NGHĨA`, `ẢNH`, `NGỮ CẢNH TOEIC & VÍ DỤ`, `BỘ THẺ FLASHCARD`, `THAO TÁC`); form tạo (`word`, `part_of_speech`, `pronunciation`, `image_url`, `topic_id`, `definition_en`, `meaning_vi`, `example_en`, `example_vi`), nút `Xem trước thẻ học`, `US Audio`.
5. **Chức năng & Nghiệp vụ:** CRUD từ vựng & chủ đề, kiểm tra trùng từ trong bộ thẻ, bulk action, xuất file.
6. **Thông điệp hiển thị:**
   - Validation: `"Vui lòng nhập từ vựng (Word)."`, `"Từ vựng không được vượt quá 150 ký tự."`, `"Vui lòng nhập nghĩa tiếng Việt."`, `"Vui lòng chọn bộ thẻ cho từ vựng."`, `"Vui lòng nhập tên bộ thẻ Flashcard."`, `"Từ vựng này đã tồn tại trong bộ thẻ đã chọn."`
   - `confirm`: `"Bạn có chắc chắn muốn xóa bộ thẻ ...?"`
7. **Trọng tâm Test Case:** Trùng từ trong cùng bộ thẻ, xóa bộ thẻ, lọc & chọn tất cả trang/toàn bộ.

---

## C9. Import Từ vựng Excel/CSV & Staging Review (`/admin/vocabularies/import`)
1. **Định danh trang:** Routes: `admin.vocabularies.import-view`, `sample-csv`, `import`, `import-confirm` (alias `/admin/nhap-tu-vung-hang-loat`) | Views: `admin/vocabularies/import.blade.php`, `admin/vocabularies/import-review.blade.php` | Controller: `Admin\VocabularyController`
2. **Header & Điều hướng:** Titles `Nhập từ vựng TOEIC hàng loạt`, `Kiểm duyệt Từ vựng trước khi Lưu`.
3. **Mã màu & Thông số UI:** Indigo `#4f46e5`/`#4338ca`, Success `#047857`/`#a7f3d0`, Danger `#dc2626`/`#991b1b`, Sky `#0284c7`/`#0c4a6e`.
4. **UI Inventory:** Upload `file` (`.csv`, `.xlsx`, `.txt`), `topic_id`, `import_mode`, checkbox `use_staging_review`, nút `Tải lên & Nhập từ vựng`; Bảng Review (`Từ vựng (Word)`, `IPA`, `Từ loại`, `Level`, `Nghĩa (Meaning)`, `Ví dụ tiếng Anh`, `Dịch ví dụ`, `Bộ thẻ (Topic)`, `Thao tác`), lọc `Tất cả`/`Từ lỗi`/`Từ trùng`, nút `Duyệt & Lưu vào CSDL`.
5. **Chức năng & Nghiệp vụ:** Tải CSV mẫu, parse `.xlsx`/`.csv` UTF-8, phát hiện từ trùng/thiếu nghĩa trên Staging Review, đổi Topic hàng loạt, lưu DB.
6. **Thông điệp hiển thị:**
   - `"Vui lòng chọn file dữ liệu để nhập."`, `"Định dạng tệp không hợp lệ hoặc là tệp nhị phân/Excel cũ (.xls). Vui lòng tải lên tệp .xlsx hoặc .csv (UTF-8)."`, `"Tệp dữ liệu không có dòng hợp lệ nào để nhập."`, `"Không tìm thấy dữ liệu Staging hoặc phiên nhập khẩu đã hết hạn."`
7. **Trọng tâm Test Case:** Upload `.xls` cũ hoặc `.jpg`, file 500 từ UTF-8 có dấu phẩy, xóa từ trùng/lỗi hàng loạt.

---

## C10. Quản lý Người dùng (`/admin/users`)
1. **Định danh trang:** Routes: `admin.users.index`, `store`, `update`, `toggle-status`, `reset-password`, `destroy`, `bulk-action`, `export`, `sample-csv`, `import` | View: `admin/users/index.blade.php` | Controller: `Admin\UserController`
2. **Header & Điều hướng:** Title `Quản lý người dùng | StudyPrep Admin`, Sidebar `active="nguoi-dung"`.
3. **Mã màu & Thông số UI:** Primary `#4338ca`, Border `#c7d2fe`/`#cbd5e1`, Danger `#dc2626`, Surface `#f8fafc`, Indigo Light `#eef2ff`.
4. **UI Inventory:** Bộ lọc `search` (`Tìm kiếm theo tên, email, username hoặc ID...`), `role`, `status`, `time`; nút `Nhập CSV`, `Thêm người dùng`; bulk `Bỏ chọn`, `Khóa đã chọn`, `Mở khóa đã chọn`, `Xóa đã chọn`; Bảng 7 cột (`checkbox`, `NGƯỜI DÙNG`, `VAI TRÒ`, `NĂNG LƯỢNG / LƯỢT THI`, `TRẠNG THÁI`, `NGÀY THAM GIA`, `THAO TÁC`); Modal Thêm/Sửa (`full_name`, `email`, `user_name`, `password`, `role`, `status`, `energy`).
5. **Chức năng & Nghiệp vụ:** CRUD user, khóa/mở khóa, reset mật khẩu, bulk action, xuất/nhập CSV; bảo vệ không tự khóa/tự xóa chính mình hoặc xóa Admin cuối cùng.
6. **Thông điệp hiển thị:**
   - Validation (`UserController`): `"Please provide the user full name."`, `"Please provide a valid email address."`, `"This email address is already registered in the system."`, `"This username is already taken."`, `"Please enter an initial password."`, `"The password must be at least 6 characters."`, `"Please select a CSV file to upload."`, `"The file format must be CSV."`
   - Flash errors/success: `"You cannot lock your own logged-in account."`, `"You cannot delete your own logged-in account."`, `"Cannot delete the last remaining administrator account."`, `"Successfully locked {$count} user(s)."`, `"Successfully unlocked {$count} user(s)."`
7. **Trọng tâm Test Case:** Tự khóa/tự xóa chính mình, xóa Admin cuối cùng, import CSV trùng email, học viên truy cập `/admin/users` (403).
