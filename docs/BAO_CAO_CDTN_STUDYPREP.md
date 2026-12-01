# BÁO CÁO CHUYÊN ĐỀ TỐT NGHIỆP DỰ ÁN CÔNG NGHỆ

**ĐỀ TÀI:** XÂY DỰNG HỆ THỐNG ÔN THI CHỨNG CHỈ TOEIC (STUDYPREP)  
**ĐƠN VỊ:** Khoa Công nghệ Thông tin – Trường Đại học Sư phạm Hà Nội

---

## CHƯƠNG II: PHÂN TÍCH VÀ THIẾT KẾ HỆ THỐNG

### 2.1. Các chức năng chính của hệ thống

#### 2.1.1. Yêu cầu chức năng

Hệ thống ôn thi chứng chỉ TOEIC trực tuyến **StudyPrep** được thiết kế phục vụ cho ba nhóm tác nhân (Actor) chính với phạm vi quyền hạn và nghiệp vụ phân tách rõ ràng:

1. **Khách vãng lai (Guest):** Người dùng chưa đăng nhập tài khoản vào hệ thống. Khách vãng lai có thể truy cập trang chủ (`/luyen-tap`), xem danh sách chủ đề từ vựng công khai, xem danh sách đề thi thử (`/thi-thu`), đăng ký tài khoản mới (`/register`), đăng nhập bằng email/mật khẩu hoặc tài khoản Google OAuth2 (`/auth/google/redirect`), và thực hiện khôi phục mật khẩu qua mã OTP email (`/forgot-password`).
2. **Học viên (Student / User – `role = 'user'` hoặc `'student'`):** Người dùng đã xác thực tài khoản thông qua phiên làm việc (`auth` middleware). Học viên được sử dụng đầy đủ các tính năng học tập và theo dõi tiến độ cá nhân:
   - Quản lý hồ sơ cá nhân (`/ho-so`), thiết lập mục tiêu điểm số theo từng kỹ năng (`/ho-so/muc-tieu-thiet-lap`), tùy chỉnh cài đặt học tập (`/cai-dat`).
   - Luyện tập chuyên sâu theo từng kỹ năng và từng Part chuẩn TOEIC (Listening Part 1–4, Reading Part 5–7, Speaking Part 1–5, Writing Part 1–3).
   - Tham gia thi thử chuẩn cấu trúc ETS (`/thi-thu`) theo 3 chế độ (Full Test, Thi theo kỹ năng, Luyện từng Part), làm bài trên giao diện mô phỏng phòng thi thực tế, nộp bài chấm điểm tự động quy đổi thang 990 và xem giải thích chi tiết.
   - Học từ vựng qua thẻ ghi nhớ (Flashcards) và bài tập điền từ (`/tu-vung`), tự tạo bộ từ vựng cá nhân (`/tu-vung/chu-de`), tích lũy điểm năng lượng (Energy) khi trả lời đúng từ vựng.
   - Xem thống kê năng lực (`/phan-tich`), lịch sử làm bài (`/lich-su`) và danh sách câu trả lời sai cần cải thiện (`/cai-thien`).
3. **Quản trị viên (Admin – `role = 'admin'`):** Người quản lý toàn bộ học liệu, đề thi và người dùng thông qua phân hệ `/admin` được bảo vệ bởi lớp trung gian `auth` và `EnsureUserIsAdmin` (`admin`). Quản trị viên thực hiện các nghiệp vụ: xem bảng điều khiển thống kê (`/admin/dashboard`), quản lý ngân hàng câu hỏi 4 kỹ năng (`/admin/questions`), nhập đề thi hàng loạt từ Word/Excel/PDF kèm cơ chế đối chiếu kiểm duyệt (`/admin/questions/bulk-import`), lắp ráp và kiểm định đề thi theo chuẩn Blueprint ETS (`/admin/tests`), quản lý kho từ vựng hệ thống (`/admin/vocabularies`), và quản lý tài khoản người dùng (`/admin/users`).

Bảng dưới đây tổng hợp chi tiết các nhóm chức năng cốt lõi của hệ thống StudyPrep:

| STT | Nhóm chức năng | Tác nhân | Mô tả nghiệp vụ chi tiết | Đường dẫn / Thành phần xử lý |
| :-: | :--- | :--- | :--- | :--- |
| 1 | **Quản lý tài khoản & Bảo mật** | Khách vãng lai, Học viên | Đăng ký, đăng nhập truyền thống hoặc Google OAuth2 (`Socialite`), xác thực mã OTP qua email, khóa tài khoản tạm thời khi đăng nhập sai nhiều lần (`failed_login_attempts`, `locked_until`), cập nhật hồ sơ, đổi mật khẩu và ảnh đại diện. | `AuthController`, `GoogleAuthController`, `EmailOtpController`, `ProfileController` |
| 2 | **Luyện tập 4 kỹ năng (L–R–S–W)** | Học viên | Luyện nghe Part 1–4 với trình phát Audio và Transcript; luyện đọc Part 5–7 với chức năng kiểm tra tức thì từng câu/nhóm câu, lưu và thoát (`saveAndExit`) để làm tiếp (`resume`); luyện nói (Read Aloud, mô tả tranh) và luyện viết câu/đoạn văn. | `ListeningPracticeController`, `ReadingPracticeController`, `/luyen-tap/noi`, `/luyen-tap/viet` |
| 3 | **Thi thử chuẩn ETS & Chấm điểm 990** | Học viên | Xem giới thiệu cấu trúc đề thi, chọn chế độ thi, làm bài với đồng hồ đếm ngược và bảng điều hướng câu hỏi (Question Palette). Hệ thống chấm điểm phía máy chủ (Server-side), quy đổi thang điểm 495 Listening + 495 Reading (tổng 990), lưu kết quả vào `attempts`, `attempt_response`, `score_result`. | `MockTestController` (`/thi-thu`, `/thi-thu/bat-dau/{id}`, `/thi-thu/giao-dien-thi/{attemptId}`, `/thi-thu/nop-bai/{attemptId}`, `/thi-thu/ket-qua/{attemptId}`) |
| 4 | **Học từ vựng Flashcards & Năng lượng** | Học viên | Học từ vựng theo chủ đề hệ thống hoặc tự tạo chủ đề cá nhân (`topics.user_id`), luyện tập lật thẻ Flashcards, kiểm tra gõ từ (`checkAnswer`), cập nhật trạng thái thuộc từ (`user_vocabulary`). Trả lời đúng 10 từ khác nhau sẽ được `EnergyService` thưởng +1 năng lượng (tối đa 5) để mở khóa lượt thi thử. | `VocabularyPracticeController`, `PersonalTopicController`, `EnergyService` |
| 5 | **Thống kê & Cải thiện năng lực** | Học viên | Theo dõi biểu đồ tiến độ điểm số qua thời gian (`/phan-tich`), xem lại chi tiết bài làm cũ hoặc làm lại (`retry`) tại `/lich-su`, tổng hợp các câu sai theo từng Part để ôn tập trọng tâm tại `/cai-thien`. | `StatisticsController`, `HistoryController`, `ImprovementController`, `GoalController` |
| 6 | **Quản trị Ngân hàng câu hỏi & Nhập đề hàng loạt** | Quản trị viên | Tìm kiếm, lọc đa chiều (Kỹ năng, Part, Độ khó, Trạng thái, Đề thi), tạo câu hỏi đơn/nhóm câu hỏi, tạo Audio MP3 bằng TTS (`TextToSpeechService`), và đặc biệt là quy trình **Bulk Import** từ `.docx`, `.csv`, `.xlsx`, `.pdf` qua vùng đệm Staging Review trước khi ghi vào CSDL. | `Admin\QuestionController`, `DocxToStandardXmlService`, `WordQuestionImportService`, `PdfExamImportService` |
| 7 | **Quản trị Đề thi & Blueprint ETS** | Quản trị viên | Tạo mới/chỉnh sửa đề thi (`TOEIC_LR`, `TOEIC_SW`, `TOEIC_LISTENING`, `TOEIC_READING`, `TOEIC_SPEAKING`, `TOEIC_WRITING`), gán câu hỏi vào đề có kiểm soát chỉ tiêu từng Part theo chuẩn ETS, phát hiện câu hỏi trùng lặp hoặc sai cấu trúc (`analyzeTestQuality`) và tự động dọn dẹp (`cleanupQualityIssues`). | `Admin\TestController`, `TestFormService`, `ExamSampleDataService` |
| 8 | **Thống kê Dashboard & Quản trị hệ thống** | Quản trị viên | Hiển thị các chỉ số KPI thời gian thực (tổng người dùng, tổng câu hỏi theo 4 kỹ năng, số đề thi, lượt nộp bài trong ngày/tuần, phản hồi `PENDING`), biểu đồ nộp bài theo tuần, danh sách bài thi gần đây, quản lý người dùng và từ vựng hệ thống. | `Admin\DashboardController`, `Admin\UserController`, `Admin\VocabularyController` |

#### 2.1.2. Yêu cầu phi chức năng

Để hệ thống vận hành ổn định, an toàn và đáp ứng trải nghiệm thi trực tuyến đồng thời của nhiều học viên, nhóm thực hiện đặt ra các yêu cầu phi chức năng sau:

1. **Hiệu năng truy vấn và tính toàn vẹn dữ liệu:**
   - **Chống truy vấn N+1 (N+1 Query Prevention):** Tại tất cả các màn hình danh sách lớn (Ngân hàng câu hỏi `/admin/questions`, Quản lý đề thi `/admin/tests`, Phòng thi `/thi-thu/giao-dien-thi/{attemptId}`, Dashboard `/admin/dashboard`), hệ thống sử dụng cơ chế **Eager Loading** (`with()`, `withCount()`) của Eloquent ORM để nạp trước các quan hệ (`section.skill`, `questionType`, `questionSet`, `options`, `testForms`). Số lượng câu truy vấn SQL duy trì ở mức hằng số $O(1)$ bất kể số bản ghi tăng lên.
   - **Đảm bảo tính nguyên tử (ACID Transaction):** Mọi thao tác ghi dữ liệu liên hoàn nhiều bảng (như lưu cụm câu hỏi `question_set` → `questions` → `answer_option` → `test_form_question`, hoặc nộp bài thi `attempt_response` → `score_result` → `attempts`) đều được bọc trong `DB::transaction(...)`. Khi xảy ra ngoại lệ giữa chừng, toàn bộ dữ liệu được hoàn tác (`rollback`) để không sinh dữ liệu mồ côi.
2. **Bảo mật hệ thống:**
   - **Xác thực và Phân quyền đa tầng:** Áp dụng middleware `auth` cho khu vực học viên và chuỗi middleware `['auth', 'admin']` (`EnsureUserIsAdmin`) cho toàn bộ nhóm route `/admin`. Mọi truy cập trái phép từ Khách vãng lai bị chuyển hướng về `/login` (HTTP 302), còn tài khoản Học viên truy cập route quản trị bị từ chối với mã lỗi HTTP 403 (`abort(403)`).
   - **Bảo vệ chống gian lận trong thi cử:** Khi nạp dữ liệu câu hỏi cho phòng thi (`MockTestController::exam`), hệ thống chủ động lọc bỏ trường `is_correct` khỏi mảng phương án trả lời gửi xuống trình duyệt; việc đối chiếu đáp án và tính điểm được thực hiện hoàn toàn trên máy chủ khi nộp bài (`MockTestController::submit`).
   - **Phòng chống lỗ hổng Web phổ biến:** Kích hoạt kiểm tra CSRF token cho toàn bộ request thay đổi trạng thái (trả về HTTP 419 nếu thiếu token), băm mật khẩu bằng Bcrypt/Argon2, sử dụng Eloquent/Query Builder với Prepared Statements để ngăn chặn SQL Injection, thoát ký tự đầu ra trong Blade (`{{ ... }}`) để chống XSS, và giới hạn tần suất (Rate Limiting `throttle`) trên các route đăng nhập, OTP, đổi mật khẩu.
3. **Tính khả dụng và khả năng mở rộng:**
   - Giao diện thiết kế đáp ứng (Responsive Web Design) trên nền tảng Tailwind CSS 4, tương thích tốt với máy tính để bàn và thiết bị di động.
   - Kiến trúc tách tầng rõ ràng (Controller – Service – Model – Extractor/Parser) giúp dễ dàng mở rộng thêm bộ trích xuất PDF/OCR, thay thế nhà cung cấp Text-to-Speech hoặc tích hợp AI chấm điểm Speaking/Writing (`GeminiAiService`) mà không làm thay đổi luồng nghiệp vụ cốt lõi.

#### 2.1.3. Biểu đồ ca sử dụng (Use Case)

##### a) Biểu đồ Use Case tổng quát

```mermaid
flowchart LR
    Guest["Khách vãng lai"]
    Student["Học viên"]
    Admin["Quản trị viên"]

    subgraph StudyPrep["Hệ thống Ôn thi TOEIC StudyPrep"]
        UC1(["Đăng ký / Đăng nhập / OTP"])
        UC2(["Luyện tập 4 kỹ năng L-R-S-W"])
        UC3(["Thi thử chuẩn ETS & Xem điểm 990"])
        UC4(["Học từ vựng Flashcards & Năng lượng"])
        UC5(["Thống kê tiến độ & Cải thiện câu sai"])
        UC6(["Quản trị Ngân hàng câu hỏi & Bulk Import"])
        UC7(["Quản trị Đề thi & Blueprint ETS"])
        UC8(["Quản trị Người dùng, Từ vựng & Dashboard"])
    end

    Guest --> UC1
    Guest -.->|"Xem danh sách công khai"| UC3
    Student --> UC1
    Student --> UC2
    Student --> UC3
    Student --> UC4
    Student --> UC5

    Admin --> UC1
    Admin --> UC6
    Admin --> UC7
    Admin --> UC8
```

*Hình 2.1: Biểu đồ Use Case tổng quát hệ thống StudyPrep.*

**Phân tích biểu đồ:** Biểu đồ tổng quát cho thấy sự phân chia ba tác nhân tương tác với 8 nhóm ca sử dụng lớn. Khách vãng lai chủ yếu tương tác với phân hệ xác thực và xem trước danh mục đề thi/từ vựng. Học viên sử dụng trọn vẹn 5 nhóm chức năng học – thi – theo dõi tiến độ. Quản trị viên chịu trách nhiệm vận hành học liệu, kiểm soát chất lượng đề thi và quản trị hệ thống.

##### b) Biểu đồ Use Case phân rã Phân hệ Học viên

```mermaid
flowchart LR
    Student["Học viên"]

    subgraph StudentSub["Phân hệ Học viên"]
        S1(["Quản lý hồ sơ & Mục tiêu điểm"])
        S2(["Luyện Nghe Part 1-4"])
        S3(["Luyện Đọc Part 5-7"])
        S4(["Luyện Nói & Viết"])
        S5(["Làm bài Thi thử trực tuyến"])
        S6(["Xem kết quả & Giải thích chi tiết"])
        S7(["Học Flashcards & Tạo chủ đề riêng"])
        S8(["Tích lũy năng lượng Energy"])
        S9(["Xem biểu đồ Phân tích & Lịch sử"])
        S10(["Ôn lại câu trả lời sai"])
    end

    Student --> S1
    Student --> S2
    Student --> S3
    Student --> S4
    Student --> S5
    Student --> S7
    Student --> S9
    Student --> S10

    S5 -.->|"<<include>>"| S6
    S7 -.->|"<<extend>>"| S8
```

*Hình 2.2: Biểu đồ Use Case phân rã Phân hệ Học viên.*

**Phân tích biểu đồ:** Ở phân hệ Học viên, ca sử dụng *Làm bài Thi thử trực tuyến* (`S5`) luôn bao gồm (`<<include>>`) bước *Xem kết quả & Giải thích chi tiết* (`S6`) sau khi nộp bài. Trong khi đó, ca sử dụng *Học Flashcards & Tạo chủ đề riêng* (`S7`) có quan hệ mở rộng (`<<extend>>`) tới *Tích lũy năng lượng Energy* (`S8`) khi học viên hoàn thành đúng đủ chu kỳ 10 từ vựng khác nhau.

##### c) Biểu đồ Use Case phân rã Phân hệ Quản trị viên

```mermaid
flowchart LR
    Admin["Quản trị viên"]

    subgraph AdminSub["Phân hệ Quản trị viên"]
        A1(["Xem Dashboard KPI & Biểu đồ tuần"])
        A2(["Tìm kiếm, Lọc & CRUD Câu hỏi"])
        A3(["Nhập đề hàng loạt Word / Excel / PDF"])
        A4(["Kiểm duyệt dữ liệu Staging Review"])
        A5(["Tạo Audio MP3 bằng TTS"])
        A6(["Tạo & Cấu hình Đề thi theo Blueprint"])
        A7(["Gán câu hỏi & Kiểm định chất lượng đề"])
        A8(["Quản lý Từ vựng & Chủ đề hệ thống"])
        A9(["Quản lý Tài khoản & Khóa/Mở người dùng"])
    end

    Admin --> A1
    Admin --> A2
    Admin --> A3
    Admin --> A6
    Admin --> A8
    Admin --> A9

    A3 -.->|"<<include>>"| A4
    A4 -.->|"<<extend>>"| A5
    A6 -.->|"<<include>>"| A7
```

*Hình 2.3: Biểu đồ Use Case phân rã Phân hệ Quản trị viên.*

**Phân tích biểu đồ:** Phân hệ Quản trị viên tập trung vào chuỗi quy trình khép kín hóa học liệu: quy trình *Nhập đề hàng loạt* (`A3`) bắt buộc đi qua bước trung gian *Kiểm duyệt dữ liệu Staging Review* (`A4`) trước khi ghi vào CSDL chính thức, và có thể kích hoạt mở rộng *Tạo Audio MP3 bằng TTS* (`A5`) cho các câu Listening thiếu file âm thanh. Tương tự, việc *Tạo & Cấu hình Đề thi* (`A6`) gắn liền với bước *Gán câu hỏi & Kiểm định chất lượng đề* (`A7`) nhằm đảm bảo đúng chỉ tiêu ETS.

##### d) Bảng đặc tả Use Case tiêu biểu

**Đặc tả Use Case 1: Thi thử trực tuyến (Mock Test)**

| Thành phần | Nội dung đặc tả |
| :--- | :--- |
| **Mã & Tên Use Case** | `UC-ST-01`: Thi thử trực tuyến và chấm điểm TOEIC |
| **Tác nhân chính** | Học viên (`Student`) |
| **Điều kiện tiên quyết** | Đề thi (`TestForm`) tồn tại trong CSDL, có gắn câu hỏi ở trạng thái `ACTIVE`, và `TestBlueprint` ở trạng thái `ACTIVE`. |
| **Luồng sự kiện chính** | 1. Học viên truy cập `/thi-thu`, chọn một đề thi và nhấn vào trang giới thiệu đề (`/thi-thu/gioi-thieu-de/{id}`).<br>2. Học viên chọn chế độ thi (`full_test`, `skill_listening`, `skill_reading` hoặc `selected_parts`) và nhấn "Bắt đầu làm bài" (`POST /thi-thu/bat-dau/{id}`).<br>3. Hệ thống tạo bản ghi `TestAttempt` (`status = 'IN_PROGRESS'`) và khởi tạo các bản ghi `AttemptResponse` tương ứng theo thứ tự `PART1`–`PART7`.<br>4. Hệ thống hiển thị giao diện thi (`/thi-thu/giao-dien-thi/{attemptId}`) kèm đồng hồ đếm ngược, Audio/Ảnh minh họa, và ẩn toàn bộ cờ `is_correct`.<br>5. Học viên chọn đáp án và nhấn "Nộp bài" (`POST /thi-thu/nop-bai/{attemptId}`).<br>6. Máy chủ đối chiếu đáp án với bảng `answer_option`, tính điểm quy đổi thang 495 Listening + 495 Reading (tổng 990), lưu vào `score_result`, cập nhật `attempts.status = 'COMPLETED'`.<br>7. Hệ thống chuyển hướng sang trang kết quả (`/thi-thu/ket-qua/{attemptId}`) hiển thị điểm số, tỷ lệ đúng từng Part và giải thích chi tiết. |
| **Luồng thay thế / Ngoại lệ** | - Nếu hết thời gian đếm ngược, giao diện tự động gửi form nộp bài.<br>- Nếu học viên truy cập lại URL thi của một `attempt_id` đã có trạng thái `COMPLETED`, hệ thống tự động chuyển hướng sang trang kết quả. |
| **Hậu điều kiện** | Bản ghi `attempts`, `attempt_response` và `score_result` được lưu toàn vẹn trong `DB::transaction`. |

**Đặc tả Use Case 2: Nhập đề thi hàng loạt (Bulk Import Staging Review)**

| Thành phần | Nội dung đặc tả |
| :--- | :--- |
| **Mã & Tên Use Case** | `UC-AD-01`: Nhập đề thi hàng loạt từ Word/PDF qua Staging Review |
| **Tác nhân chính** | Quản trị viên (`Admin`) |
| **Điều kiện tiên quyết** | Quản trị viên đã đăng nhập với quyền `admin`. Có tệp đề thi (`.docx` hoặc `.pdf`) và tùy chọn tệp đáp án/script (`.pdf`). |
| **Luồng sự kiện chính** | 1. Quản trị viên truy cập `/admin/questions/bulk-import`.<br>2. Chọn phạm vi nhập (`FULL_LR`, `LISTENING`, `READING`, hoặc `AUTO`), chọn đề thi đích (nếu muốn gắn trực tiếp) và tải lên tệp dữ liệu.<br>3. Hệ thống phân tích tệp: với `.docx` dùng `DocxToStandardXmlService` (DOM + Regex); với `.pdf` dùng `PdfExamImportService` gọi Python script `pdf_toeic_extract.py` (PyMuPDF + pdfplumber) để trích xuất văn bản, bảng, ảnh cắt tự động, sau đó ghép đáp án/transcript qua `ToeicExamMapper`.<br>4. Hệ thống lưu dữ liệu tạm vào vùng Staging (`pdf_import_sessions`, `pdf_import_staging_questions` hoặc Cache `import_staging_*`) và chuyển hướng sang màn hình đối chiếu (`/admin/questions/import/review/{batchId}`).<br>5. Quản trị viên rà soát, chỉnh sửa trực tiếp nội dung/đáp án/ảnh các câu lỗi (nếu có) và nhấn "Xác nhận lưu vào Ngân hàng đề" (`POST /admin/questions/import/review/{batchId}/commit`).<br>6. Hệ thống thực thi `DB::transaction` lưu đồng bộ vào `question_set`, `questions`, `answer_option`, cập nhật `exam_section.directions_text` và gắn vào `test_form_question` (nếu có đề đích). |
| **Luồng thay thế / Ngoại lệ** | - Nếu Admin tải nhầm File Đáp án vào ô File Đề (PDF), bộ bảo vệ *Smart Guard* tự động phát hiện và hoán đổi đúng chiều.<br>- Nếu phiên Staging hết hạn hoặc không tìm thấy `batchId`, hệ thống thông báo lỗi và yêu cầu tải lại tệp. |
| **Hậu điều kiện** | Toàn bộ câu hỏi hợp lệ được lưu vào CSDL ở trạng thái `ACTIVE` hoặc `DRAFT` theo cấu hình; phiên Staging được đánh dấu `COMMITTED`. |

---

### 2.2. Cấu trúc cơ sở dữ liệu

#### 2.2.1. Biểu đồ CSDL

Hệ thống sử dụng hệ quản trị cơ sở dữ liệu quan hệ **MySQL** (engine `InnoDB`, bảng mã `utf8mb4_unicode_ci`) được định nghĩa chuẩn hóa trong `database/schema.sql` cùng các tệp migration bổ sung. Biểu đồ thực thể liên kết (ERD) dưới đây thể hiện các bảng cốt lõi và mối quan hệ giữa chúng:

```mermaid
erDiagram
    users ||--o{ goals : "has"
    users ||--o{ study_settings : "configures"
    users ||--o{ topics : "owns_personal"
    users ||--o{ user_vocabulary : "learns"
    users ||--o{ attempts : "takes"
    users ||--o{ feedback : "submits"
    users ||--o{ activity_log : "logs"

    skills ||--o{ exam_section : "contains"
    exam_section ||--o{ questions : "categorizes"
    question_type ||--o{ questions : "defines"
    question_set ||--o{ questions : "groups"

    questions ||--o{ answer_option : "has"
    questions ||--o{ feedback : "receives"
    questions ||--o{ test_form_question : "assigned_to"
    questions ||--o{ attempt_response : "answered_in"

    test_blueprint ||--o{ blueprint_rule : "has_rules"
    test_blueprint ||--o{ test_form : "templates"
    test_form ||--o{ test_form_question : "contains"
    test_form ||--o{ attempts : "tested_in"

    attempts ||--o{ attempt_response : "records"
    attempts ||--o| score_result : "produces"
    attempts ||--o{ ai_analysis : "analyzes"

    topics ||--o{ vocabularies : "contains"
    vocabularies ||--o{ user_vocabulary : "tracked_by"

    pdf_import_sessions ||--o{ pdf_import_staging_questions : "stages"
```

*Hình 2.4: Biểu đồ thực thể liên kết (ERD) các bảng cốt lõi trong CSDL StudyPrep.*

**Phân tích các mối quan hệ chính:**
- **Quan hệ 1–N (Một – Nhiều):**
  - `skills` (1) – `exam_section` (N): Một kỹ năng (`LC`, `RC`, `SW`) gồm nhiều phần thi (Part 1–7, Speaking 1–5, Writing 1–3).
  - `question_set` (1) – `questions` (N): Một cụm ngữ cảnh (đoạn văn Part 6/7 hoặc đoạn hội thoại/bài nói Part 3/4) dùng chung cho nhiều câu hỏi con; các câu hỏi đơn lẻ (Part 1, 2, 5) có `question_set_id` có thể `NULL` hoặc trỏ tới set chứa ảnh/audio riêng.
  - `questions` (1) – `answer_option` (N): Một câu hỏi trắc nghiệm có 3 phương án (Part 2) hoặc 4 phương án (Part 1, 3, 4, 5, 6, 7), ràng buộc duy nhất `(question_id, label)`.
  - `attempts` (1) – `attempt_response` (N): Một lượt làm bài ghi nhận nhiều câu trả lời của học viên cho từng câu hỏi.
  - `pdf_import_sessions` (1) – `pdf_import_staging_questions` (N): Một phiên nhập liệu PDF lưu nhiều câu hỏi tạm thời trước khi kiểm duyệt.
- **Quan hệ N–N (Nhiều – Nhiều):**
  - `test_form` (N) – `questions` (N) thông qua bảng trung gian `test_form_question` (khóa chính kép `(test_form_id, question_id)`, bổ sung thuộc tính `sequence_no` và `point`). Một đề thi chứa tối đa 200 câu (TOEIC L&R), và một câu hỏi trong ngân hàng có thể được sử dụng ở nhiều đề thi khác nhau.
  - `users` (N) – `vocabularies` (N) thông qua bảng `user_vocabulary` (ràng buộc `UNIQUE (user_id, vocabulary_id)`) để theo dõi trạng thái đã thuộc (`is_done`) và thời điểm học (`learned_at`) của từng học viên.
- **Quan hệ 1–1 (Một – Một):**
  - `attempts` (1) – `score_result` (0..1): Mỗi lượt làm bài hoàn tất (`attempt_id` là `UNIQUE`) sinh ra đúng một bản ghi kết quả điểm số quy đổi (`listening_score`, `reading_score`, `speaking_score`, `writing_score`, `total_score`).

#### 2.2.2. Mô tả chi tiết các bảng trong CSDL

Dưới đây là đặc tả chi tiết các bảng cốt lõi trích xuất chính xác từ `database/schema.sql`:

**1. Bảng `users` (Lưu thông tin tài khoản người dùng và quản trị viên)**

| Tên thuộc tính | Kiểu dữ liệu | Ràng buộc | Mô tả ý nghĩa |
| :--- | :--- | :--- | :--- |
| `user_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã định danh duy nhất của người dùng |
| `UserName` | `VARCHAR(100)` | `NOT NULL` | Tên đăng nhập hiển thị |
| `email` | `VARCHAR(255)` | `NOT NULL, UNIQUE` | Địa chỉ email đăng nhập và nhận OTP |
| `password_hash` | `VARCHAR(255)` | `NOT NULL` | Chuỗi mật khẩu đã được băm bảo mật |
| `full_name` | `VARCHAR(100)` | `NOT NULL` | Họ và tên đầy đủ của người dùng |
| `avatar_url` | `VARCHAR(500)` | `NULL` | Đường dẫn ảnh đại diện |
| `role` | `VARCHAR(20)` | `NOT NULL, DEFAULT 'user'` | Vai trò (`user`, `student`, `teacher`, `admin`) |
| `energy` | `INT` | `NOT NULL, DEFAULT 5` | Điểm năng lượng hiện có để tham gia thi thử |
| `failed_login_attempts` | `INT` | `NOT NULL, DEFAULT 0` | Số lần đăng nhập sai liên tiếp |
| `locked_until` | `DATETIME` | `NULL` | Thời điểm hết hạn khóa tài khoản tạm thời |
| `email_verified_at` | `DATETIME` | `NULL` | Thời điểm xác thực email |
| `status` | `VARCHAR(20)` | `NOT NULL, DEFAULT 'ACTIVE'` | Trạng thái tài khoản (`ACTIVE`, `LOCKED`) |
| `remember_token` | `VARCHAR(100)` | `NULL` | Token phục vụ chức năng "Ghi nhớ đăng nhập" |
| `created_at` | `DATETIME` | `NOT NULL, DEFAULT CURRENT_TIMESTAMP` | Thời gian tạo tài khoản |

**2. Bảng `skills` (Danh mục kỹ năng TOEIC)**

| Tên thuộc tính | Kiểu dữ liệu | Ràng buộc | Mô tả ý nghĩa |
| :--- | :--- | :--- | :--- |
| `skill_id` | `TINYINT` | `PK, AUTO_INCREMENT` | Mã kỹ năng (`1`, `2`, `3`) |
| `code` | `VARCHAR(20)` | `NOT NULL, UNIQUE` | Mã chuẩn (`LC`: Listening, `RC`: Reading, `SW`: Speaking & Writing) |
| `skill_name` | `VARCHAR(50)` | `NOT NULL` | Tên kỹ năng hiển thị |

**3. Bảng `exam_section` (Danh mục 15 phần thi chuẩn ETS)**

| Tên thuộc tính | Kiểu dữ liệu | Ràng buộc | Mô tả ý nghĩa |
| :--- | :--- | :--- | :--- |
| `section_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã định danh phần thi |
| `skill_id` | `TINYINT` | `FK -> skills(skill_id), NOT NULL` | Khóa ngoại trỏ tới kỹ năng |
| `code` | `VARCHAR(20)` | `NOT NULL` | Mã phần thi (`PART1`..`PART7`, `SPK_T1`..`SPK_T5`, `WRITING_T1`..`WRITING_T3`) |
| `name` | `VARCHAR(150)` | `NOT NULL` | Tên đầy đủ của phần thi |
| `sequence_no` | `SMALLINT` | `NOT NULL` | Thứ tự sắp xếp chuẩn của phần thi (1–15) |
| `default_time_limit` | `INT` | `NULL` | Thời lượng mặc định (phút) |
| `directions_text` | `TEXT` | `NULL` | Văn bản hướng dẫn làm bài đầu mỗi Part |
| `directions_audio_url` | `VARCHAR(500)` | `NULL` | Đường dẫn file âm thanh đọc hướng dẫn đầu Part |

**4. Bảng `question_set` (Nhóm ngữ cảnh: Đoạn văn đọc hiểu, Hội thoại, Hình ảnh & Audio)**

| Tên thuộc tính | Kiểu dữ liệu | Ràng buộc | Mô tả ý nghĩa |
| :--- | :--- | :--- | :--- |
| `question_set_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã định danh nhóm ngữ cảnh |
| `title` | `VARCHAR(255)` | `NOT NULL` | Tiêu đề cụm câu hỏi (ví dụ: `Questions 147-149`) |
| `stimulus_text` | `TEXT` | `NULL` | Nội dung đoạn văn đọc hiểu hoặc đề bài ngữ cảnh |
| `media_url` | `VARCHAR(500)` | `NULL` | Đường dẫn hình ảnh minh họa (Part 1, bảng biểu Part 3/4/7) |
| `audio_url` | `VARCHAR(500)` | `NULL` | Đường dẫn tệp âm thanh MP3 (tách riêng với `media_url`) |
| `media_type` | `VARCHAR(20)` | `NULL` | Loại tài nguyên (`IMAGE`, `AUDIO`, `READING_PASSAGE`) |
| `transcript` | `TEXT` | `NULL` | Nội dung lời thoại (Audio Script) phục vụ đối chiếu sau khi thi |

**5. Bảng `questions` (Ngân hàng câu hỏi chuẩn hóa)**

| Tên thuộc tính | Kiểu dữ liệu | Ràng buộc | Mô tả ý nghĩa |
| :--- | :--- | :--- | :--- |
| `question_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã định danh câu hỏi |
| `section_id` | `BIGINT` | `FK -> exam_section(section_id), NOT NULL` | Thuộc phần thi nào (Part 1–7, Speaking, Writing) |
| `question_type_id` | `BIGINT` | `FK -> question_type(question_type_id), NOT NULL` | Loại câu hỏi (`SINGLE_CHOICE`, `ESSAY`, `AUDIO_RESPONSE`) |
| `question_set_id` | `BIGINT` | `FK -> question_set(question_set_id), NULL` | Khóa ngoại liên kết cụm ngữ cảnh dùng chung |
| `content` | `TEXT` | `NOT NULL` | Nội dung đề bài của câu hỏi |
| `explanation` | `TEXT` | `NULL` | Lời giải thích đáp án chi tiết cho học viên |
| `difficulty` | `VARCHAR(20)` | `NOT NULL` | Mức độ (`EASY`, `MEDIUM`, `HARD`, `UNSET`) |
| `points` | `DECIMAL(6,2)` | `NOT NULL, DEFAULT 1.00` | Điểm số mặc định của câu hỏi |
| `status` | `VARCHAR(20)` | `NOT NULL, DEFAULT 'DRAFT'` | Trạng thái (`ACTIVE`, `DRAFT`, `PENDING`, `REPORTED`, `ARCHIVED`) |
| `created_at` | `DATETIME` | `NOT NULL, DEFAULT CURRENT_TIMESTAMP` | Thời điểm tạo câu hỏi |

**6. Bảng `answer_option` (Các phương án lựa chọn A/B/C/D của câu hỏi)**

| Tên thuộc tính | Kiểu dữ liệu | Ràng buộc | Mô tả ý nghĩa |
| :--- | :--- | :--- | :--- |
| `option_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã định danh phương án |
| `question_id` | `BIGINT` | `FK -> questions(question_id), NOT NULL` | Câu hỏi chứa phương án này |
| `label` | `VARCHAR(5)` | `NOT NULL, UNIQUE(question_id, label)` | Nhãn phương án (`A`, `B`, `C`, `D`) |
| `content` | `TEXT` | `NOT NULL` | Nội dung văn bản của phương án |
| `is_correct` | `BOOLEAN` | `NOT NULL, DEFAULT FALSE` | Cờ xác định đáp án đúng (`1`: đúng, `0`: sai) |

**7. Bảng `test_form` & `test_form_question` (Đề thi và Bảng liên kết câu hỏi trong đề)**

| Bảng | Tên thuộc tính | Kiểu dữ liệu | Ràng buộc | Mô tả ý nghĩa |
| :--- | :--- | :--- | :--- | :--- |
| `test_form` | `test_form_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã định danh đề thi |
| `test_form` | `blueprint_id` | `BIGINT` | `FK -> test_blueprint(blueprint_id), NOT NULL` | Khung cấu trúc chuẩn ETS áp dụng cho đề thi |
| `test_form` | `title` | `VARCHAR(200)` | `NOT NULL` | Tên hiển thị của đề thi (ví dụ: `ETS TOEIC 2024 - Test 1`) |
| `test_form` | `generation_seed` | `VARCHAR(100)` | `NULL` | Mã seed sinh đề tự động (nếu có) |
| `test_form` | `created_at` | `DATETIME` | `NOT NULL, DEFAULT CURRENT_TIMESTAMP` | Thời điểm khởi tạo đề thi |
| `test_form_question` | `test_form_id` | `BIGINT` | `PK, FK -> test_form(test_form_id)` | Mã đề thi |
| `test_form_question` | `question_id` | `BIGINT` | `PK, FK -> questions(question_id)` | Mã câu hỏi được gắn vào đề |
| `test_form_question` | `sequence_no` | `INT` | `NOT NULL` | Số thứ tự của câu hỏi trong đề (1..200) |
| `test_form_question` | `point` | `DECIMAL(6,2)` | `NOT NULL, DEFAULT 1.00` | Trọng số điểm câu hỏi trong đề |

**8. Bảng `attempts` (Model `TestAttempt`), `attempt_response` và `score_result`**

| Bảng | Tên thuộc tính | Kiểu dữ liệu | Ràng buộc | Mô tả ý nghĩa |
| :--- | :--- | :--- | :--- | :--- |
| `attempts` | `attempt_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã lượt làm bài thi / luyện tập |
| `attempts` | `user_id` | `BIGINT` | `FK -> users(user_id), NOT NULL` | Học viên thực hiện bài làm |
| `attempts` | `test_form_id` | `BIGINT` | `FK -> test_form(test_form_id), NULL` | Đề thi tương ứng (`NULL` nếu luyện tập tự do) |
| `attempts` | `session_type` | `VARCHAR(20)` | `NOT NULL` | Hình thức (`FULL_TEST`, `PART_PRACTICE`, `SKILL_PRACTICE`) |
| `attempts` | `started_at` | `DATETIME` | `NOT NULL` | Thời điểm bắt đầu làm bài |
| `attempts` | `ended_at` | `DATETIME` | `NULL` | Thời điểm kết thúc làm bài |
| `attempts` | `submitted_at` | `DATETIME` | `NULL` | Thời điểm nộp bài chính thức |
| `attempts` | `status` | `VARCHAR(20)` | `NOT NULL, DEFAULT 'IN_PROGRESS'` | Trạng thái (`IN_PROGRESS`, `COMPLETED`) |
| `attempt_response` | `response_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã câu trả lời |
| `attempt_response` | `attempt_id` | `BIGINT` | `FK -> attempts(attempt_id)` | Lượt làm bài tương ứng |
| `attempt_response` | `question_id` | `BIGINT` | `FK -> questions(question_id)` | Câu hỏi được trả lời |
| `attempt_response` | `sequence_no` | `INT` | `NULL` | Thứ tự câu hỏi trong phiên làm bài |
| `attempt_response` | `text_response` | `TEXT` | `NULL` | Đáp án học viên chọn (`A`/`B`/`C`/`D`) hoặc bài viết |
| `attempt_response` | `media_url` | `VARCHAR(500)` | `NULL` | Đường dẫn file ghi âm Speaking của học viên |
| `attempt_response` | `score` | `DECIMAL(6,2)` | `NULL` | Điểm đạt được ở câu hỏi này |
| `score_result` | `result_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã kết quả tổng hợp |
| `score_result` | `attempt_id` | `BIGINT` | `FK -> attempts(attempt_id), UNIQUE` | Lượt làm bài đã chấm điểm |
| `score_result` | `listening_score` | `DECIMAL(6,2)` | `NULL` | Điểm Listening quy đổi (tối đa 495) |
| `score_result` | `reading_score` | `DECIMAL(6,2)` | `NULL` | Điểm Reading quy đổi (tối đa 495) |
| `score_result` | `speaking_score` | `DECIMAL(6,2)` | `NULL` | Điểm Speaking |
| `score_result` | `writing_score` | `DECIMAL(6,2)` | `NULL` | Điểm Writing |
| `score_result` | `total_score` | `DECIMAL(7,2)` | `NULL` | Tổng điểm bài thi (tối đa 990) |

**9. Bảng `topics` và `vocabularies` (Hệ thống chủ đề và từ vựng)**

| Bảng | Tên thuộc tính | Kiểu dữ liệu | Ràng buộc | Mô tả ý nghĩa |
| :--- | :--- | :--- | :--- | :--- |
| `topics` | `topic_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã chủ đề từ vựng |
| `topics` | `user_id` | `BIGINT` | `FK -> users(user_id), NULL` | `NULL` là chủ đề hệ thống; có giá trị là chủ đề cá nhân |
| `topics` | `name` | `VARCHAR(100)` | `NOT NULL` | Tên chủ đề |
| `topics` | `description` | `TEXT` | `NULL` | Mô tả chủ đề |
| `topics` | `parent_topic_id` | `BIGINT` | `FK -> topics(topic_id), NULL` | Chủ đề cha (hỗ trợ phân cấp) |
| `vocabularies` | `vocabulary_id` | `BIGINT` | `PK, AUTO_INCREMENT` | Mã từ vựng |
| `vocabularies` | `topic_id` | `BIGINT` | `FK -> topics(topic_id), NOT NULL` | Chủ đề chứa từ vựng |
| `vocabularies` | `word` | `VARCHAR(150)` | `NOT NULL` | Từ vựng tiếng Anh |
| `vocabularies` | `meaning_vi` | `TEXT` | `NOT NULL` | Nghĩa tiếng Việt |
| `vocabularies` | `part_of_speech` | `VARCHAR(100)` | `NULL` | Từ loại (`noun`, `verb`, `adj`...) |
| `vocabularies` | `pronunciation` | `VARCHAR(150)` | `NULL` | Phiên âm IPA |
| `vocabularies` | `example_en` | `TEXT` | `NULL` | Câu ví dụ tiếng Anh |
| `vocabularies` | `example_vi` | `TEXT` | `NULL` | Nghĩa câu ví dụ tiếng Việt |
| `vocabularies` | `image_url` | `VARCHAR(500)` | `NULL` | Đường dẫn ảnh minh họa từ vựng |

**10. Bảng `pdf_import_sessions` và `pdf_import_staging_questions` (Vùng đệm Staging Bulk Import PDF)**

| Bảng | Tên thuộc tính | Kiểu dữ liệu | Ràng buộc | Mô tả ý nghĩa |
| :--- | :--- | :--- | :--- | :--- |
| `pdf_import_sessions` | `import_session_id` | `VARCHAR(64)` | `PK` | Mã phiên nhập liệu PDF (ví dụ: `pdf_20261129_...`) |
| `pdf_import_sessions` | `admin_user_id` | `BIGINT UNSIGNED` | `NULL` | ID quản trị viên thực hiện import |
| `pdf_import_sessions` | `question_file_name` | `VARCHAR(255)` | `NOT NULL` | Tên tệp PDF đề thi gốc |
| `pdf_import_sessions` | `answer_file_name` | `VARCHAR(255)` | `NULL` | Tên tệp PDF đáp án/transcript gốc |
| `pdf_import_sessions` | `import_scope` | `VARCHAR(20)` | `NOT NULL, DEFAULT 'FULL_LR'` | Phạm vi nhập (`FULL_LR`, `LISTENING`, `READING`) |
| `pdf_import_sessions` | `target_test_id` | `BIGINT UNSIGNED` | `NULL` | ID đề thi đích cần gắn sau khi commit |
| `pdf_import_sessions` | `status` | `VARCHAR(30)` | `NOT NULL, DEFAULT 'PARSING'` | Trạng thái (`PARSING`, `READY_REVIEW`, `COMMITTED`, `FAILED`) |
| `pdf_import_sessions` | `summary_json` | `JSON` | `NULL` | Thống kê số câu hợp lệ/lỗi theo từng Part |
| `pdf_import_staging_questions` | `id` | `BIGINT UNSIGNED` | `PK, AUTO_INCREMENT` | Mã bản ghi câu hỏi tạm |
| `pdf_import_staging_questions` | `import_session_id` | `VARCHAR(64)` | `FK -> pdf_import_sessions, NOT NULL` | Phiên import chứa câu hỏi tạm |
| `pdf_import_staging_questions` | `question_number` | `SMALLINT UNSIGNED` | `NOT NULL, UNIQUE(import_session_id, question_number)` | Số thứ tự câu trong đề (1–200) |
| `pdf_import_staging_questions` | `part_code` | `VARCHAR(20)` | `NOT NULL` | Mã Part nhận diện (`PART1`–`PART7`) |
| `pdf_import_staging_questions` | `options_json` | `JSON` | `NULL` | Mảng các phương án A, B, C, D trích xuất được |
| `pdf_import_staging_questions` | `correct_answer` | `VARCHAR(5)` | `NULL` | Đáp án đúng đã ghép từ bảng đáp án |
| `pdf_import_staging_questions` | `validation_status` | `VARCHAR(20)` | `NOT NULL, DEFAULT 'VALID'` | Trạng thái kiểm định (`VALID`, `WARNING`, `ERROR`) |

---

### 2.3. Kiến trúc của hệ thống

#### 2.3.1. Cấu trúc chung của hệ thống

Hệ thống **StudyPrep** được xây dựng trên nền tảng **Laravel Framework** (PHP 8.3+/8.5, khai báo `laravel/framework: ^13.17` trong `composer.json`) kết hợp **Tailwind CSS v4** (`@tailwindcss/vite`) và **Vite** cho tầng giao diện. Kiến trúc phần mềm tuân theo mô hình **MVC (Model – View – Controller)** mở rộng với tầng **Service Layer** và **Pipeline trích xuất tài liệu đa định dạng**:

1. **Tầng Định tuyến & Middleware (`routes/web.php`, `routes/auth.php`, `app/Http/Middleware`):** Tiếp nhận yêu cầu HTTP, áp dụng kiểm tra phiên đăng nhập (`auth`), kiểm tra vai trò quản trị (`EnsureUserIsAdmin`), chống tấn công vét cạn (`throttle`) và xác thực CSRF token.
2. **Tầng Điều phối (`app/Http/Controllers`):** Chia tách rõ hai phân hệ `Student` (gồm `MockTestController`, `ListeningPracticeController`, `ReadingPracticeController`, `VocabularyPracticeController`, `StatisticsController`, `HistoryController`...) và `Admin` (`Admin\DashboardController`, `Admin\QuestionController`, `Admin\TestController`, `Admin\VocabularyController`, `Admin\UserController`). Controller chỉ làm nhiệm vụ xác thực đầu vào (Validation), gọi Service xử lý nghiệp vụ và trả về Blade View hoặc JSON.
3. **Tầng Nghiệp vụ (`app/Services`):** Đóng gói các quy tắc nghiệp vụ phức tạp:
   - `TestFormService` & `ExamSampleDataService`: Quản lý khung đề chuẩn ETS (Blueprint), gán câu hỏi chống vượt chỉ tiêu, phát hiện câu trùng lặp theo dấu vân tay nội dung (`buildQuestionFingerprint`).
   - `DocxToStandardXmlService` & `WordQuestionImportService`: Phân tích tệp `.docx` bằng `ZipArchive` + `DOMDocument`/`DOMXPath` kết hợp Regex để trích xuất câu hỏi, phương án in đậm (`<w:b/>`) và hình ảnh nhúng.
   - `PdfImport\PdfExamImportService`: Điều phối quy trình bóc tách PDF thông qua `PythonPdfLayoutExtractor` gọi tiến trình con Python (`scripts/pdf_toeic_extract.py` sử dụng `PyMuPDF`/`fitz`, `pdfplumber`, `Pillow`), tách riêng chiến lược đọc `PdfListeningQuestionParser`, `PdfReadingQuestionParser`, `PdfAnswerScriptParser`, hợp nhất qua `ToeicExamMapper` và hỗ trợ vá lỗi tùy chọn qua `OptionalGeminiPatchService`.
   - `TextToSpeechService`: Sinh tệp âm thanh MP3 từ nội dung văn bản cho các câu hỏi Listening chưa có Audio.
   - `EnergyService`, `StatisticsService`, `HistoryService`, `MasteryCalculator`: Xử lý năng lượng học tập và phân tích dữ liệu học viên.
4. **Tầng Dữ liệu (`app/Models`):** Sử dụng Eloquent ORM ánh xạ 20 lớp Model tương ứng với các bảng trong MySQL, định nghĩa sẵn các `scope` truy vấn và quan hệ liên kết.

#### 2.3.2. Cấu trúc mạng của hệ thống

Luồng giao tiếp mạng giữa các thành phần trong môi trường triển khai máy chủ (Server Deployment) diễn ra theo kiến trúc Client–Server khép kín:
- **Client (Trình duyệt Web trên PC/Mobile)** gửi yêu cầu qua giao thức **HTTPS (TLS/SSL)** tới **Web Server (Nginx / Apache)**.
- **Web Server** phục vụ trực tiếp các tài nguyên tĩnh đã biên dịch (`public/build/*`, hình ảnh, tệp MP3 trong `public/storage/`) và chuyển tiếp các yêu cầu động qua giao thức **FastCGI** tới **PHP-FPM Worker (Laravel Application)**.
- Khi Quản trị viên thực hiện nhập đề PDF hoặc tạo Audio TTS, **PHP-FPM** thực thi tiến trình cục bộ gọi **Python Worker (`scripts/pdf_toeic_extract.py`)** qua giao diện dòng lệnh (`Symfony Process`) hoặc gọi API dịch vụ **TTS / Gemini AI** bên ngoài qua **HTTPS**.
- **Laravel Application** kết nối tới **MySQL Database Server** qua giao thức **TCP/IP (cổng 3306)** sử dụng PDO Prepared Statements, đồng thời đọc/ghi tệp đính kèm trên **Local File Storage (`storage/app/public`)**.

#### 2.3.3. Biểu đồ triển khai (Deployment Diagram)

```mermaid
flowchart TB
    subgraph ClientNode["<<Device>> Client Browser"]
        Browser["Trình duyệt Web\n(Chrome / Edge / Safari)"]
    end

    subgraph AppServer["<<Server>> Application Server (Ubuntu / Windows Server)"]
        WebServer["Web Server\n(Nginx / Apache)"]
        PHPFPM["PHP-FPM 8.3+\n(Laravel Application)"]
        PythonWorker["Python 3.10+ Runtime\n(PyMuPDF, pdfplumber, Pillow)"]
        LocalStorage["File Storage\n(storage/app/public: Images, MP3, Staging)"]

        WebServer <-->|"FastCGI / Port 9000"| PHPFPM
        PHPFPM <-->|"CLI Process / JSON"| PythonWorker
        PHPFPM <-->|"Read / Write I/O"| LocalStorage
        WebServer -->|"Static Assets"| LocalStorage
    end

    subgraph DBServer["<<Server>> Database Server"]
        MySQL[("MySQL 8.0 InnoDB\nDatabase: studyprep")]
    end

    subgraph ExternalServices["<<Cloud>> External Services"]
        GoogleOAuth["Google OAuth 2.0"]
        TTS_AI["TTS / Gemini API\n(Optional)"]
    end

    Browser <-->|"HTTPS (443)"| WebServer
    PHPFPM <-->|"TCP/IP (3306) - PDO"| MySQL
    PHPFPM <-->|"HTTPS (443)"| GoogleOAuth
    PHPFPM <-->|"HTTPS (443)"| TTS_AI
```

*Hình 2.5: Biểu đồ triển khai (Deployment Diagram) hệ thống StudyPrep.*

**Phân tích biểu đồ:** Biểu đồ triển khai thể hiện rõ ranh giới vật lý và giao thức kết nối giữa 4 nút chính: Nút khách hàng (`ClientNode`), Nút máy chủ ứng dụng (`AppServer`), Nút máy chủ cơ sở dữ liệu (`DBServer`) và Các dịch vụ đám mây bên ngoài (`ExternalServices`). Toàn bộ lưu lượng từ người dùng đều đi qua cổng HTTPS (443) tới Web Server; kết nối tới MySQL được cô lập trong mạng nội bộ qua cổng 3306; tiến trình Python bóc tách PDF chạy cục bộ trên cùng Application Server để truy cập trực tiếp tệp PDF và xuất ảnh ra thư mục `storage/app/public/staging/` với độ trễ tối thiểu.

#### 2.3.4. Biểu đồ gói (Package Diagram)

```mermaid
flowchart TD
    subgraph Routes["routes/"]
        RWeb["web.php & auth.php"]
    end

    subgraph Middleware["app/Http/Middleware/"]
        MW["EnsureUserIsAdmin\n(auth, guest, throttle)"]
    end

    subgraph Controllers["app/Http/Controllers/"]
        CAdmin["Admin/\n(Dashboard, Question, Test,\nVocabulary, User)"]
        CStudent["Student/\n(MockTest, ListeningPractice,\nReadingPractice, VocabularyPractice,\nStatistics, History, Auth)"]
    end

    subgraph Services["app/Services/"]
        SCore["Core Services\n(TestFormService, ExamSampleData,\nEnergyService, StatisticsService)"]
        SImport["Import & Media\n(DocxToStandardXml, WordImport,\nPdfExamImportService, TTS)"]
    end

    subgraph Models["app/Models/"]
        MData["Eloquent Models\n(User, Question, QuestionSet, TestForm,\nTestAttempt, ScoreResult, Topic, Vocabulary...)"]
    end

    subgraph Views["resources/views/"]
        VBlade["Blade Templates + Tailwind CSS v4\n(pages/*, admin/*, auth/*)"]
    end

    subgraph Scripts["scripts/"]
        PyScript["pdf_toeic_extract.py"]
    end

    RWeb --> MW
    MW --> CAdmin
    MW --> CStudent
    CAdmin --> SCore
    CAdmin --> SImport
    CStudent --> SCore
    SCore --> MData
    SImport --> MData
    SImport --> PyScript
    CAdmin --> VBlade
    CStudent --> VBlade
```

*Hình 2.6: Biểu đồ gói (Package Diagram) kiến trúc mã nguồn hệ thống StudyPrep.*

**Phân tích biểu đồ:** Biểu đồ gói phản ánh nguyên tắc phụ thuộc một chiều (Unidirectional Dependency) trong kiến trúc phân tầng của dự án: các tuyến đường (`routes`) đi qua tầng bảo vệ (`Middleware`) trước khi tới `Controllers`; tầng `Controllers` ủy quyền xử lý logic phức tạp cho tầng `Services` và trả dữ liệu ra tầng hiển thị `Views`; tầng `Services` tương tác với `Models` để truy xuất CSDL và giao tiếp với `scripts/pdf_toeic_extract.py` khi bóc tách tệp PDF.

---

### 2.4. Giao diện hệ thống

#### 2.4.1. Giao diện phân hệ Học viên

Phân hệ Học viên sử dụng bố cục thanh điều hướng bên trái (Sidebar) cố định kết hợp vùng nội dung chính rộng rãi, tông màu sáng (`#EEF2F7`, `#FFFFFF`) và màu nhấn xanh dương (`#0076FE`) tạo sự tập trung khi làm bài.

1. **Trang chủ Luyện tập (`/luyen-tap`) & Luyện tập 4 kỹ năng (`/luyen-tap/nghe`, `/luyen-tap/doc`, `/luyen-tap/noi`, `/luyen-tap/viet`):**
   - Hiển thị 4 thẻ kỹ năng TOEIC (Listening, Reading, Speaking, Writing) kèm các Part chi tiết.
   - Tại màn hình Luyện Đọc (`/luyen-tap/doc/hoan-thanh-cau`) và Luyện Nghe (`/luyen-tap/nghe/lam-bai`), học viên có thể làm bài từng câu hoặc cụm câu, kiểm tra đáp án tức thì hoặc lưu tiến độ dở dang để tiếp tục sau.

[CHÈN ẢNH CHỤP MÀN HÌNH: Trang chủ Luyện tập 4 kỹ năng - URL: /luyen-tap]  
*Hình 2.7: Giao diện Trang chủ Luyện tập 4 kỹ năng của phân hệ Học viên.*

2. **Phòng thi thử trực tuyến (`/thi-thu`, `/thi-thu/gioi-thieu-de/{id}`, `/thi-thu/giao-dien-thi/{attemptId}`):**
   - Màn hình danh sách đề thi phân nhóm theo Đề kiểm tra đầu vào (`PLACEMENT_TEST`), Đề Listening & Reading (`TOEIC_LR`) và Đề Speaking & Writing (`TOEIC_SW`), hiển thị số năng lượng hiện có.
   - Màn hình phòng thi mô phỏng chia đôi màn hình (Split View) cho các bài đọc hiểu Part 6/7 và hiển thị thanh trình phát Audio + ảnh minh họa cho Part 1–4, kết hợp bảng điều hướng câu hỏi (Question Palette) và đồng hồ đếm ngược.

[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Phòng thi thử trực tuyến - URL: /thi-thu/giao-dien-thi/{attemptId}]  
*Hình 2.8: Giao diện làm bài Thi thử TOEIC trực tuyến (Split View & Question Palette).*

3. **Học từ vựng Flashcards (`/tu-vung`, `/tu-vung/{topicId}/flashcard`):**
   - Hiển thị danh sách chủ đề hệ thống và chủ đề cá nhân, thanh tiến độ phần trăm đã thuộc, giao diện thẻ Flashcard lật 2 mặt (từ vựng, phiên âm IPA, nghĩa tiếng Việt, ví dụ, nút phát âm thanh) và thanh tích lũy năng lượng (`0/10` từ).

[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Học từ vựng Flashcards - URL: /tu-vung]  
*Hình 2.9: Giao diện danh mục chủ đề và thẻ ghi nhớ từ vựng Flashcards.*

#### 2.4.2. Giao diện phân hệ Quản trị viên

Phân hệ Quản trị viên (`/admin/*`) thiết kế theo phong cách Dashboard quản trị hiện đại, tối ưu cho thao tác dữ liệu số lượng lớn:

1. **Dashboard tổng quan (`/admin/dashboard`):** Hiển thị 4 khối thẻ KPI chính (Tổng học viên, Tổng câu hỏi theo 4 kỹ năng, Tổng đề thi, Lượt nộp bài hôm nay/tuần này), biểu đồ cột thống kê lượt thi trong tuần, danh sách 5 bài thi nộp gần nhất và 5 phản hồi báo lỗi câu hỏi đang chờ xử lý (`PENDING`).

[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Dashboard Quản trị viên - URL: /admin/dashboard]  
*Hình 2.10: Giao diện Bảng điều khiển (Dashboard) tổng quan của Quản trị viên.*

2. **Quản lý Ngân hàng câu hỏi (`/admin/questions`):** Tích hợp thanh tìm kiếm đa điều kiện (từ khóa/ID, Kỹ năng, Part, Độ khó, Trạng thái, Đề thi), các nút thao tác nhanh (thêm câu đơn, thêm cụm câu, nhập hàng loạt, xuất dữ liệu) và bảng danh sách câu hỏi có xem trước nội dung, Audio và đáp án đúng.

[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Ngân hàng câu hỏi - URL: /admin/questions]  
*Hình 2.11: Giao diện Quản lý Ngân hàng câu hỏi chuẩn hóa.*

3. **Quản lý Đề thi & Cấu hình Blueprint (`/admin/tests`, `/admin/tests/{id}`):** Hiển thị tỷ lệ hoàn thiện từng đề thi (ví dụ `200 / 200`, `100%`), cảnh báo nếu đề bị gắn thừa hoặc lệch Part, và trang chi tiết cho phép gán/gỡ câu hỏi trực tiếp theo từng Part ETS.

[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Quản lý Đề thi - URL: /admin/tests]  
*Hình 2.12: Giao diện Quản lý Đề thi và kiểm soát chỉ tiêu ETS.*

4. **Quản lý Từ vựng & Người dùng (`/admin/vocabularies`, `/admin/users`):** Hỗ trợ thêm/sửa/xóa, lọc, nhập/xuất CSV hàng loạt và thao tác khóa/mở khóa hoặc đặt lại mật khẩu tài khoản học viên.

#### 2.4.3. Giao diện chức năng Nhập đề thi hàng loạt & Đối chiếu dữ liệu (Bulk Import Staging Review)

Chức năng này gồm hai bước giao diện trực quan:
1. **Màn hình Tải tệp nhập đề (`/admin/questions/bulk-import`):** Cho phép Quản trị viên chọn định dạng đầu vào (Word `.docx`, Excel/CSV, hoặc cặp tệp PDF Đề thi + PDF Đáp án/Script), chọn phạm vi (`FULL_LR`, `LISTENING`, `READING`), chọn đề thi đích và trạng thái xuất bản (`ACTIVE` hoặc `DRAFT`).
2. **Màn hình Đối chiếu kiểm duyệt Staging Review (`/admin/questions/import/review/{batchId}`):** Hiển thị toàn bộ các cụm câu hỏi (`QuestionSet`) và câu hỏi con đã bóc tách dưới dạng danh sách trực quan kèm thẻ trạng thái (`VALID`, `WARNING`, `ERROR`), cho phép Admin chỉnh sửa trực tiếp câu hỏi, chọn lại đáp án đúng, xóa ảnh thừa hoặc kích hoạt tạo Audio TTS hàng loạt trước khi nhấn xác nhận lưu vào CSDL.

[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Đối chiếu kiểm duyệt Staging Review - URL: /admin/questions/import/review/{batchId}]  
*Hình 2.13: Giao diện kiểm duyệt dữ liệu trung gian (Bulk Import Staging Review).*

---

## CHƯƠNG III: KIỂM THỬ THỦ CÔNG VÀ KIỂM THỬ TỰ ĐỘNG

### 3.1. Các khái niệm cơ bản về kiểm thử phần mềm

#### 3.1.1. Vai trò và mục tiêu của kiểm thử phần mềm

- **Định nghĩa:** Theo chuẩn IEEE và ISTQB (International Software Testing Qualifications Board), *kiểm thử phần mềm (Software Testing)* là quá trình thực thi một chương trình hoặc hệ thống với mục đích đánh giá chất lượng, xác minh xem sản phẩm có đáp ứng đúng các yêu cầu đặc tả (Verification & Validation) hay không và phát hiện các khiếm khuyết (Defects/Bugs) tiềm ẩn trước khi đưa vào vận hành thực tế.
- **Lý do cần kiểm thử:** Phần mềm hiện đại có sự tương tác phức tạp giữa giao diện người dùng, logic nghiệp vụ, cơ sở dữ liệu và các dịch vụ bên ngoài. Sai sót ở bất kỳ tầng nào đều có thể gây sai lệch kết quả (ví dụ: chấm sai điểm TOEIC, lộ đáp án đúng khi đang thi) hoặc làm gián đoạn hệ thống.
- **Vai trò và mục tiêu:**
  - Phát hiện sớm lỗi logic, lỗi giao diện, lỗ hổng bảo mật và lỗi hiệu năng truy vấn.
  - Đảm bảo độ tin cậy của hệ thống trước khi bàn giao cho người dùng cuối.
  - Cung cấp thông tin khách quan về mức độ hoàn thiện của phần mềm làm cơ sở cho quyết định phát hành.
- **7 nguyên tắc cơ bản của kiểm thử phần mềm theo chuẩn ISTQB:**
  1. *Kiểm thử chỉ ra sự hiện diện của lỗi, không chứng minh được sự vắng mặt hoàn toàn của lỗi* (Testing shows the presence of defects, not their absence).
  2. *Kiểm thử vét cạn là bất khả thi* (Exhaustive testing is impossible) — cần sử dụng kỹ thuật phân vùng tương đương và phân tích giá trị biên để tối ưu bộ kịch bản.
  3. *Kiểm thử sớm giúp tiết kiệm thời gian và chi phí* (Early testing saves time and money).
  4. *Lỗi thường tập trung thành cụm* (Defects cluster together) — phần lớn lỗi thường nằm ở các module phức tạp như bóc tách PDF/Word hoặc chấm điểm.
  5. *Nghịch lý thuốc trừ sâu* (Pesticide paradox) — nếu lặp lại mãi một bộ test cũ thì sẽ không tìm thấy lỗi mới, cần thường xuyên cập nhật kịch bản.
  6. *Kiểm thử phụ thuộc vào ngữ cảnh* (Testing is context dependent) — hệ thống thi trực tuyến đòi hỏi kiểm thử bảo mật và toàn vẹn dữ liệu khắt khe hơn trang tin tức thông thường.
  7. *Ngộ nhận về việc không có lỗi* (Absence-of-errors is a fallacy) — phần mềm không có lỗi kỹ thuật nhưng không đáp ứng đúng nghiệp vụ của người dùng thì vẫn thất bại.

#### 3.1.2. Các phương pháp kiểm thử phần mềm

1. **Kiểm thử hộp đen (Black-box Testing):** Tập trung kiểm tra đầu vào (Input) và đầu ra (Output) dựa trên đặc tả chức năng mà không cần quan tâm đến cấu trúc mã nguồn bên trong. Phù hợp để kiểm tra các luồng nghiệp vụ như: đăng nhập, nộp bài thi thử, lọc danh sách câu hỏi.
2. **Kiểm thử hộp trắng (White-box Testing):** Dựa trên việc đọc hiểu cấu trúc mã nguồn, các nhánh rẽ (`if/else`), vòng lặp và câu truy vấn SQL bên trong để thiết kế ca kiểm thử bao phủ dòng lệnh/nhánh. Phù hợp để kiểm tra `TestFormService`, `ToeicExamMapper` và đếm số câu SQL chống N+1 query.
3. **Kiểm thử thủ công (Manual Testing):** Kiểm thử viên trực tiếp đóng vai trò người dùng thao tác trên trình duyệt web, quan sát giao diện, bố cục hiển thị, âm thanh Audio và đối chiếu kết quả thực tế với kỳ vọng.
4. **Kiểm thử tự động (Automation Testing):** Sử dụng công cụ và mã lệnh (trong dự án là **PHPUnit** tích hợp sẵn trong Laravel) để tự động hóa việc gửi HTTP Request giả lập, kiểm tra phản hồi, trạng thái CSDL và thực thi hồi quy (Regression Testing) nhanh chóng sau mỗi lần sửa mã nguồn.

Bảng so sánh giữa Kiểm thử thủ công và Kiểm thử tự động trong dự án StudyPrep:

| Tiêu chí | Kiểm thử thủ công (Manual Testing) | Kiểm thử tự động (Automation Testing) |
| :--- | :--- | :--- |
| **Cách thức thực hiện** | Thực hiện trực tiếp trên trình duyệt bởi người kiểm thử | Thực thi hàng loạt bằng lệnh `php artisan test` |
| **Phạm vi phù hợp** | Thẩm mỹ giao diện (UI/UX), bố cục Responsive, trải nghiệm phát Audio/Flashcard | Logic nghiệp vụ, phân quyền bảo mật, toàn vẹn Transaction, chống N+1 Query |
| **Tốc độ & Tái sử dụng** | Chậm khi phải lặp lại nhiều lần | Rất nhanh, chạy hàng trăm kịch bản trong vài phút |
| **Chi phí ban đầu** | Thấp (chỉ cần viết tài liệu Test Case) | Trung bình/Cao (cần viết mã nguồn test và seed dữ liệu giả lập) |

#### 3.1.3. Các chiến lược kiểm thử phần mềm

Hệ thống StudyPrep áp dụng chiến lược kiểm thử theo mô hình chữ V gồm 4 cấp độ:
- **Kiểm thử đơn vị (Unit Testing):** Kiểm tra từng lớp dịch vụ, hàm tính toán độc lập (ví dụ: `tests/Unit/MasteryCalculatorTest.php`, `tests/Unit/GeminiAiServiceTest.php`).
- **Kiểm thử tích hợp (Integration Testing):** Kiểm tra sự phối hợp giữa Controller – Service – Model – Database thông qua bộ Laravel Feature Tests (ví dụ: `TestControllerTest`, `PdfExamImportTest`, `ReadingPracticeAttemptTest`).
- **Kiểm thử hệ thống (System Testing):** Kiểm tra toàn trình các luồng nghiệp vụ từ giao diện đến CSDL trên môi trường hoàn chỉnh (ví dụ: `AdminSecurityAndEndToEndAuditTest`).
- **Kiểm thử chấp nhận (UAT – User Acceptance Testing):** Đánh giá hệ thống theo đúng kịch bản sử dụng thực tế của Học viên (làm bài thi 200 câu, xem điểm 990) và Quản trị viên (import đề PDF/Word, xuất bản đề thi).

---

### 3.2. Thực nghiệm kiểm thử thủ công cho hệ thống

Nhóm thực hiện đã xây dựng và thực thi bộ kịch bản kiểm thử thủ công (Manual Test Cases) bao phủ 4 luồng nghiệp vụ trọng tâm trên trình duyệt Chrome:

| Mã TC | Tên kịch bản | Điều kiện tiên quyết | Các bước thực hiện | Dữ liệu đầu vào | Kết quả mong đợi | Kết quả thực tế | Trạng thái |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :---: |
| **TC-01** | Đăng nhập sai mật khẩu quá giới hạn và kiểm tra phân quyền Admin | Tài khoản học viên `student@studyprep.test` đang ở trạng thái `ACTIVE`. | 1. Truy cập `/login`.<br>2. Nhập đúng email và sai mật khẩu.<br>3. Đăng nhập đúng bằng tài khoản học viên.<br>4. Truy cập trực tiếp URL `/admin/dashboard`. | Email: `student@studyprep.test`, Pass sai: `wrong123` | - Bước 2: Báo lỗi xác thực, tăng `failed_login_attempts`.<br>- Bước 4: Hệ thống chặn truy cập và trả về trang lỗi **403 Forbidden**. | Hệ thống báo lỗi xác thực và chặn truy cập `/admin/dashboard` với mã HTTP 403 đúng thiết kế. | **Pass** |
| **TC-02** | Thi thử TOEIC và kiểm tra ẩn đáp án + quy đổi điểm 990 | Đề thi `ETS Test 01` đã có câu hỏi `ACTIVE` ở các Part. Học viên đã đăng nhập. | 1. Vào `/thi-thu`, chọn đề và nhấn "Bắt đầu làm bài".<br>2. Mở DevTools (F12 -> Network/Elements) kiểm tra payload JSON câu hỏi.<br>3. Chọn đáp án cho các câu và nhấn "Nộp bài". | Chế độ: `full_test`, chọn đáp án A/B/C/D | - Bước 2: Không tồn tại trường `is_correct` trong dữ liệu gửi về Client.<br>- Bước 3: Chuyển hướng sang `/thi-thu/ket-qua/{attemptId}`, hiển thị điểm Listening/Reading quy đổi thang 495 và tổng điểm trên 990. | Payload phòng thi không chứa `is_correct`; nộp bài chuyển sang trang kết quả với điểm số và giải thích chi tiết chính xác. | **Pass** |
| **TC-03** | Quản trị đề thi: kiểm soát chỉ tiêu Blueprint ETS khi gán câu hỏi | Đang đăng nhập với quyền `admin`. Có đề thi `TOEIC_WRITING` (chỉ tiêu 8 câu) hoặc `TOEIC_LR` (Part 1 tối đa 6 câu). | 1. Vào `/admin/tests`, mở chi tiết đề thi.<br>2. Thử gán 7 câu hỏi `PART1` vào đề `TOEIC_LR`.<br>3. Thử gán 1 câu `WRITING_T1` vào đề `TOEIC_LR`. | 7 ID câu `PART1` + 1 ID câu `WRITING_T1` | - Hệ thống chỉ gán tối đa 6 câu `PART1` (`attached = 6`, `rejected_limit = 1`).<br>- Từ chối câu `WRITING_T1` do sai loại đề (`rejected_skill = 1`). | Đề thi nhận đúng 6 câu Part 1, từ chối câu vượt hạn mức và câu sai kỹ năng; trạng thái đề hiển thị chính xác. | **Pass** |
| **TC-04** | Nhập đề thi hàng loạt từ Word/PDF qua màn hình Staging Review | Đang đăng nhập quyền `admin`. Có tệp `.docx` hoặc cặp tệp `.pdf` (Đề + Đáp án). | 1. Vào `/admin/questions/bulk-import`.<br>2. Chọn tệp Đề và tệp Đáp án, chọn phạm vi `FULL_LR`, nhấn "Phân tích & Xem trước".<br>3. Tại `/admin/questions/import/review/{batchId}`, kiểm tra câu hỏi và nhấn "Lưu vào Ngân hàng đề". | Tệp PDF/DOCX đề thi mẫu TOEIC L&R | - Bước 2: Bóc tách đúng số câu, giữ nguyên hình ảnh cắt và ghép đúng đáp án.<br>- Bước 3: Lưu toàn bộ câu hỏi vào CSDL, chuyển hướng về danh sách câu hỏi/đề thi với thông báo thành công. | Hệ thống bóc tách thành công sang màn hình Staging Review và lưu toàn vẹn vào CSDL sau khi xác nhận. | **Pass** |

---

### 3.3. Thực nghiệm kiểm thử tự động cho hệ thống

#### 3.3.1. Công cụ và cấu trúc bộ kiểm thử tự động

Dự án StudyPrep sử dụng **PHPUnit 12.5.12** kết hợp thư viện kiểm thử tích hợp sẵn của **Laravel (`Illuminate\Foundation\Testing\RefreshDatabase`, `TestCase`)** để thực thi kiểm thử tự động. Cấu trúc thư mục `tests/` được tổ chức gồm:
- `tests/Unit/`: **3 tệp kiểm thử đơn vị** (`ExampleTest.php`, `GeminiAiServiceTest.php`, `MasteryCalculatorTest.php`).
- `tests/Feature/`: **29 tệp kiểm thử tích hợp/chức năng**, trong đó có **7 tệp chuyên biệt cho phân hệ Quản trị viên** nằm tại `tests/Feature/Admin/` (`AdminSecurityAndEndToEndAuditTest.php`, `DashboardControllerTest.php`, `PdfExamImportTest.php`, `QuestionControllerTest.php`, `TestControllerTest.php`, `UserControllerTest.php`, `VocabularyControllerTest.php`, `VocabularyComprehensiveTest.php` — tổng cộng 8 tệp trong `Admin/` và 21 tệp cho phân hệ Học viên & Xác thực). Tổng toàn dự án có **32 tệp kiểm thử**.

#### 3.3.2. Kết quả chạy thực nghiệm toàn bộ hệ thống

Khi thực thi lệnh `php artisan test --compact` trên toàn bộ bộ kiểm thử tự động:
- **Tổng số test cases thực thi:** **816 test cases** (tổng cộng **4.461 assertions**), thời gian chạy **156,06 giây** (`156060 ms`).
- **Kết quả:** **767 test cases đạt (Passed)**; 35 test cases được bỏ qua có điều kiện (Skipped khi thiếu kết nối MySQL seed mẫu hoặc `GEMINI_API_KEY`); 14 test cases báo lỗi trên môi trường chạy SQLite in-memory do một số lớp kiểm thử cũ (`MockTestPart1Test`, `FlashcardPracticeResultTest`, `ForgotPasswordTest`) trỏ trực tiếp tới kết nối `mysql` cục bộ hoặc đối chiếu chuỗi HTML giao diện đã được cập nhật.
- **Đối với toàn bộ phân hệ Quản trị viên (`tests/Feature/Admin`):** Đạt tỷ lệ **100% Passed (495/495 test cases, 2.966 assertions)** trong **75,59 giây** (`75586 ms`), bao phủ toàn vẹn các lớp kiểm thử từ bảo mật phân quyền (`AdminSecurityAndEndToEndAuditTest`), quản lý đề thi (`TestControllerTest`), ngân hàng câu hỏi (`QuestionControllerTest`), nhập đề PDF (`PdfExamImportTest`), dashboard, người dùng đến từ vựng.

#### 3.3.3. Trích dẫn mã nguồn kiểm thử tự động tiêu biểu

**1. Kiểm thử phân quyền HTTP 403 và chống truy vấn N+1 (`tests/Feature/Admin/AdminSecurityAndEndToEndAuditTest.php`):**

```php
#[DataProvider('nonAdminMethodMatrixProvider')]
public function test_student_and_user_roles_are_blocked_with_403_across_all_http_methods(string $role, string $method, string $uri): void
{
    $account = User::factory()->create(['role' => $role, 'status' => 'ACTIVE']);

    $response = $this->actingAs($account)->call($method, $uri, ['title' => 'Forbidden Attempt']);

    $response->assertForbidden();
}
```

Đoạn mã trên sử dụng `#[DataProvider]` để kiểm tra đồng loạt 19 tổ hợp phương thức (`GET`, `POST`, `PUT`, `PATCH`, `DELETE`) trên các route `/admin/*`, đảm bảo tài khoản `user` hoặc `student` luôn bị chặn với mã 403. Ngoài ra, lớp test này còn kích hoạt `DB::enableQueryLog()` để đo số lượng câu lệnh SQL khi tăng số lượng bản ghi từ 2 lên 10, khẳng định không xảy ra lỗi N+1 Query tại `/admin/questions`, `/admin/vocabularies` và `/admin/users`.

**2. Kiểm thử kiểm soát chỉ tiêu Blueprint ETS (`tests/Feature/Admin/TestControllerTest.php`):**

```php
public function test_over_quota_or_wrong_skill_test_is_flagged_invalid_and_excluded_from_completed_kpi(): void
{
    $admin = User::factory()->admin()->create();
    $this->seedSectionsAndBlueprints();

    $writingBlueprint = TestBlueprint::where('exam_type', 'TOEIC_WRITING')->firstOrFail();

    // Đề Writing (chuẩn 8 câu) nhưng bị gắn 10 câu WRITING_T1 (vượt chỉ tiêu 125.0%)
    $overQuotaTest = TestForm::create([
        'blueprint_id' => $writingBlueprint->blueprint_id,
        'title' => 'Over Quota Writing Test',
    ]);
    $this->attachQuestionsByCode($overQuotaTest->test_form_id, 'WRITING_T1', 10, Question::STATUS_ACTIVE);

    $response = $this->actingAs($admin)->get(route('admin.tests.index'));

    $response->assertOk();
    $response->assertSee('10 / 8');
    $response->assertSee('125.0%');
    $response->assertSee('Vượt chỉ tiêu / Lệch cấu trúc');
    $response->assertViewHas('stats', fn (array $stats): bool => $stats['completed'] === 0);
}
```

**3. Kiểm thử luồng Import PDF 200 câu L&R và Commit vào CSDL (`tests/Feature/Admin/PdfExamImportTest.php`):**

Phương thức `test_full_200_lr_pdf_with_answer_script_maps_parts_accurately_and_commits_to_db()` giả lập bố cục 200 câu hỏi Listening (1–100) và Reading (101–200) kèm tọa độ ảnh Part 1 và tệp đáp án/script, kiểm chứng khả năng phân loại chính xác 7 Part và lưu toàn vẹn vào các bảng `question_set`, `questions`, `answer_option`.

---

## CHƯƠNG IV: XÂY DỰNG HỆ THỐNG VÀ KẾT QUẢ ĐẠT ĐƯỢC

### 4.1. Quy trình xây dựng các chức năng của hệ thống

Trong quá trình phát triển hệ thống StudyPrep, nhóm thực hiện tuân thủ quy trình từ thiết kế lược đồ CSDL (`database/schema.sql`), xây dựng tầng Model/Service đến hoàn thiện Controller và giao diện Blade. Dưới đây là phân tích chi tiết 4 phương thức xử lý kỹ thuật cốt lõi trong mã nguồn thực tế:

#### 4.1.1. Hàm truy vấn, lọc đa điều kiện và phân trang Ngân hàng câu hỏi (`QuestionController::index` & `applyQuestionFilters`)

Phương thức `QuestionController::index(Request $request)` chịu trách nhiệm hiển thị kho câu hỏi với bộ lọc 6 chiều (`search`, `skill`, `part`, `difficulty`, `status`, `tag`) và các thẻ thống kê KPI:

```php
// app/Http/Controllers/Admin/QuestionController.php
$relations = ['section.skill', 'questionType', 'questionSet.questions.options', 'options'];
if (Schema::hasTable('test_form_question') && Schema::hasTable('test_form')) {
    $relations[] = 'testForms';
}

$query = Question::query()
    ->with($relations)
    ->withCount([
        'responses',
        'responses as correct_responses_count' => fn ($responseQuery) => $responseQuery
            ->whereColumn('attempt_response.score', '>=', 'questions.points'),
    ]);

$this->applyQuestionFilters($query, $filters);

// Sắp xếp mặc định: Câu mới tạo / báo lỗi / chờ duyệt hiển thị rõ ràng
$query->orderByRaw("CASE WHEN status = 'REPORTED' THEN 1 WHEN status = 'PENDING' THEN 2 ELSE 3 END")
    ->orderByDesc('question_id');

$questions = $query->paginate($perPage)->withQueryString();
```

**Phân tích kỹ thuật:**
- **Eager Loading đa tầng:** Bằng cách truyền mảng `$relations` vào `->with($relations)`, Laravel tự động gộp các câu truy vấn `WHERE ... IN (...)` để tải sẵn `exam_section`, `skills`, `question_type`, `question_set`, `answer_option` và `test_form`, loại bỏ hoàn toàn hiện tượng N+1 query khi render bảng.
- **Đếm có điều kiện (`withCount`):** Sử dụng `whereColumn('attempt_response.score', '>=', 'questions.points')` để tính trực tiếp tỷ lệ học viên làm đúng từng câu hỏi ngay trong một câu SQL phụ (`subquery`).
- **Lọc đa điều kiện (`applyQuestionFilters`):** Sử dụng `whereHas('section', ...)` để kết nối sang bảng `exam_section` và `skills` khi lọc theo kỹ năng (`LC`, `RC`, `SPK`, `WRT`) hoặc Part; đồng thời dùng `whereHas('testForms', ...)` để lọc các câu thuộc một đề thi cụ thể qua bảng trung gian `test_form_question`.

#### 4.1.2. Hàm lắp ráp đề thi, kiểm tra chỉ tiêu Blueprint ETS và chống trùng lặp (`TestFormService::attachQuestions`)

Phương thức `TestFormService::attachQuestions(...)` thực hiện gán danh sách câu hỏi từ Ngân hàng vào một đề thi (`test_form_question`) một cách an toàn:

```php
// app/Services/TestFormService.php
return DB::transaction(function () use ($testForm, $cleanIds, $candidates, $partTargets, $totalTarget, $preferredSequenceNo, $autoActivateDrafts): array {
    $existingRows = DB::table('test_form_question')
        ->where('test_form_id', $testForm->test_form_id)
        ->get(['question_id', 'sequence_no']);

    $existingIds = $existingRows->pluck('question_id')->map(fn ($id): int => (int) $id)->all();
    $existingLookup = array_flip($existingIds);
    // ... đếm số câu hiện có trên từng Part vào $currentPartCounts ...

    foreach ($cleanIds as $qId) {
        $question = $candidates->get($qId);
        if (! $question) { continue; }

        if (isset($existingLookup[$qId])) {
            $skippedDuplicate++;
            continue;
        }

        $partCode = strtoupper((string) ($question->section?->code ?? ''));
        if ($partCode === '' || ! array_key_exists($partCode, $partTargets)) {
            $rejectedSkill++;
            continue;
        }

        $partCount = $currentPartCounts[$partCode] ?? 0;
        if ($partCount >= $partTargets[$partCode] || $currentTotal >= $totalTarget) {
            $rejectedLimit++;
            continue;
        }

        $rows[] = [
            'test_form_id' => $testForm->test_form_id,
            'question_id' => $qId,
            'sequence_no' => $nextSeq++,
            'point' => (float) ($question->points ?? 1.00),
        ];

        $currentPartCounts[$partCode] = $partCount + 1;
        $currentTotal++;
        $existingLookup[$qId] = true;
    }

    if (! empty($rows)) {
        DB::table('test_form_question')->insert($rows);
        // Tự động kích hoạt câu DRAFT nếu $autoActivateDrafts = true
    }
    ...
});
```

**Phân tích kỹ thuật:**
- **Chống trùng lặp câu hỏi:** Dùng bảng băm `$existingLookup = array_flip($existingIds)` với độ phức tạp tra cứu $O(1)$ để bỏ qua các câu đã tồn tại trong đề (`$skippedDuplicate`).
- **Kiểm soát chặt chẽ Blueprint ETS:** Đối chiếu mã Part của từng câu với `$partTargets` (ví dụ `TOEIC_LR`: Part 1 tối đa 6, Part 2 tối đa 25, Part 3 tối đa 39, Part 4 tối đa 30, Part 5 tối đa 30, Part 6 tối đa 16, Part 7 tối đa 54; tổng 200 câu). Mọi câu hỏi sai kỹ năng (`$rejectedSkill`) hoặc vượt hạn mức (`$rejectedLimit`) đều bị từ chối và thống kê rõ ràng.
- **Chèn hàng loạt (Bulk Insert) trong Transaction:** Toàn bộ các dòng hợp lệ được gom vào mảng `$rows` và chèn một lần bằng `DB::table('test_form_question')->insert($rows)` bên trong `DB::transaction`.

#### 4.1.3. Hàm bóc tách, chuẩn hóa và lưu trữ nguyên tử dữ liệu đề thi hàng loạt (`QuestionController::commitStagingImport` & `PdfExamImportService`)

Quy trình nhập đề hàng loạt tách làm hai pha: Pha 1 (`PdfExamImportService::importToStaging` hoặc `DocxToStandardXmlService::stageDocxImport`) phân tích tệp và lưu vào vùng Staging; Pha 2 (`QuestionController::commitStagingImport`) ghi nguyên tử dữ liệu đã kiểm duyệt vào 5 bảng CSDL chính (`question_set`, `questions`, `answer_option`, `test_form_question`, `exam_section`):

```php
// app/Http/Controllers/Admin/QuestionController.php
DB::transaction(function () use (
    $preparedSets, $sectionsByCode, $publishStatus, $targetTestId, &$savedQuestionIds, &$attachResult
): void {
    foreach ($preparedSets as $setData) {
        $partCode = $setData['part'];
        $sectionId = (int) ($sectionsByCode[$partCode] ?? $sectionsByCode['PART5'] ?? 5);
        // 1. Tạo bản ghi QuestionSet nếu có đoạn văn, ảnh, audio hoặc transcript
        if ($stimulus !== '' || $transcript !== null || $setMedia !== null || $setAudio !== null) {
            $qSet = QuestionSet::query()->create([
                'title' => trim((string) ($setData['title'] ?? '')) ?: "Cụm {$partCode}",
                'stimulus_text' => $stimulus !== '' ? $stimulus : null,
                'media_url' => $setMedia,
                'audio_url' => $setAudio,
                'media_type' => $mediaType,
                'transcript' => $transcript,
            ]);
            $sharedSetId = $qSet->question_set_id;
        }

        // 2. Tạo từng Question thuộc cụm và gắn AnswerOption (A/B/C/D)
        foreach ($setData['questions'] as $qItem) {
            $question = Question::query()->create([
                'section_id' => $sectionId,
                'question_type_id' => Question::resolveQuestionTypeIdForPart($partCode),
                'question_set_id' => $qSetIdForQuestion,
                'content' => trim((string) $qItem['content']),
                'difficulty' => $difficulty,
                'points' => '1.00',
                'status' => $publishStatus,
                'explanation' => trim((string) ($qItem['explanation'] ?? '')) ?: null,
                'created_at' => now(),
            ]);
            // Tạo các AnswerOption tương ứng (Part 2 chỉ lấy A, B, C)
            ...
            $savedQuestionIds[] = $question->question_id;
        }
    }

    // 3. Nếu Admin chọn đề thi đích, tự động gắn danh sách câu hỏi mới vào đề thi
    if ($targetTestId !== null && $targetTestId > 0 && ! empty($savedQuestionIds) && Schema::hasTable('test_form')) {
        $testForm = TestForm::query()->find($targetTestId);
        if ($testForm !== null) {
            $attachResult = app(TestFormService::class)->attachQuestions($testForm, $savedQuestionIds);
        }
    }
});
```

**Phân tích kỹ thuật:** Nhờ bọc toàn bộ vòng lặp lưu `QuestionSet` → `Question` → `AnswerOption` → `TestFormService::attachQuestions` trong `DB::transaction`, nếu có lỗi bất thường ở câu thứ 199 trong đề 200 câu, toàn bộ 198 câu trước đó sẽ tự động rollback, giữ cho Ngân hàng câu hỏi luôn sạch sẽ.

#### 4.1.4. Hàm nạp đề thi chống gian lận và chấm điểm quy đổi thang 990 TOEIC (`MockTestController::exam` & `submit`)

Tại bước nạp phòng thi (`MockTestController::exam`), hệ thống thực hiện gom cụm câu hỏi (`$clusters`) và lọc bỏ hoàn toàn cờ đáp án đúng (`is_correct`):

```php
// app/Http/Controllers/MockTestController.php (hàm exam)
// BẢO MẬT & ĐÚNG ĐỊNH DẠNG:
// 1. Không gửi `is_correct` xuống Client
// 2. Part 2 chỉ có 3 đáp án: A, B, C (Loại bỏ đáp án D nếu có)
$safeOptions = $q->options
    ->filter(function ($opt) use ($secCode) {
        if ($secCode === 'PART2') {
            return in_array(strtoupper(trim((string) $opt->label)), ['A', 'B', 'C'], true);
        }
        return true;
    })
    ->map(fn ($opt): array => [
        'option_id' => $opt->option_id,
        'label' => $opt->label,
        'content' => $opt->content,
    ])
    ->values()
    ->all();
```

Khi học viên nhấn nộp bài (`MockTestController::submit`), máy chủ mới nạp đáp án đúng từ CSDL để chấm điểm và quy đổi thang 990 trong `DB::transaction`:

```php
// app/Http/Controllers/MockTestController.php (hàm submit)
$correctOption = $q->options->firstWhere('is_correct', true);
$correctLabel = strtoupper((string) ($correctOption?->label ?? ''));

$isCorrect = (! empty($userChoice) && strtoupper($userChoice) === $correctLabel);
$score = $isCorrect ? (float) ($q->points ?? 1.00) : 0.00;

$response->update([
    'text_response' => ! empty($userChoice) ? strtoupper($userChoice) : null,
    'score' => $score,
    'submitted_at' => now(),
]);

// Tính điểm quy đổi TOEIC thang 495 cho mỗi kỹ năng (Tổng 990)
$lcScore = $lcCorrect > 0 ? min(495, round(($lcCorrect / max(1, 100)) * 495, 2)) : 0;
$rcScore = $rcCorrect > 0 ? min(495, round(($rcCorrect / max(1, 100)) * 495, 2)) : 0;
$totalScore = $lcScore + $rcScore;

ScoreResult::query()->updateOrCreate(
    ['attempt_id' => $attempt->attempt_id],
    [
        'listening_score' => $lcScore,
        'reading_score' => $rcScore,
        'speaking_score' => $spkScore,
        'writing_score' => $wrtScore,
        'total_score' => $totalScore,
        'graded_at' => now(),
    ]
);
```

---

### 4.2. Thử nghiệm các chức năng của hệ thống

#### Luồng 1: Nhập đề thi hàng loạt (Word/PDF), đối chiếu kiểm duyệt và xuất bản vào Ngân hàng câu hỏi

- **Bước 1:** Quản trị viên đăng nhập, truy cập `/admin/questions/bulk-import`, chọn cặp tệp PDF Đề thi và PDF Đáp án/Transcript (hoặc tệp `.docx`), chọn phạm vi `FULL_LR` và nhấn **Phân tích & Xem trước**.
- **Bước 2:** Hệ thống gọi `PdfExamImportService` kết hợp `scripts/pdf_toeic_extract.py` cắt ảnh Part 1, tách text 2 cột Part 7, ghép đáp án và chuyển sang `/admin/questions/import/review/{batchId}`. Quản trị viên kiểm tra trực quan từng câu hỏi và sửa nhanh nếu cần.
- **Bước 3:** Quản trị viên nhấn **Xác nhận lưu vào Ngân hàng đề**. Hệ thống ghi dữ liệu vào MySQL và hiển thị thông báo tổng số câu hỏi, ảnh minh họa đã lưu thành công.

[CHÈN ẢNH CHỤP MÀN HÌNH: Kết quả đối chiếu và lưu đề thi hàng loạt - URL: /admin/questions/import/review/{batchId}]  
*Hình 4.1: Thử nghiệm luồng nhập đề thi hàng loạt và kiểm duyệt Staging Review.*

#### Luồng 2: Tạo đề thi, gán câu hỏi theo chuẩn ETS và kiểm định chất lượng đề

- **Bước 1:** Quản trị viên truy cập `/admin/tests`, nhấn **Tạo đề thi mới**, nhập tên đề và chọn loại `TOEIC_LR`.
- **Bước 2:** Mở trang chi tiết đề thi (`/admin/tests/{id}`), thực hiện gán câu hỏi từ Ngân hàng theo từng Part (Part 1–7). Hệ thống tự động chặn nếu số câu vượt chỉ tiêu ETS (ví dụ quá 6 câu Part 1) hoặc sai kỹ năng.
- **Bước 3:** Kiểm tra thanh tiến độ hoàn thiện đạt `200 / 200 (100%)` và không có cảnh báo trùng lặp/thiếu Audio từ `TestFormService::analyzeTestQuality`.

[CHÈN ẢNH CHỤP MÀN HÌNH: Trang chi tiết cấu trúc đề thi và kiểm định ETS - URL: /admin/tests/{id}]  
*Hình 4.2: Thử nghiệm lắp ráp đề thi và kiểm định chất lượng theo Blueprint ETS.*

#### Luồng 3: Học viên làm bài thi thử TOEIC, nộp bài và xem điểm quy đổi 990

- **Bước 1:** Học viên truy cập `/thi-thu`, chọn đề thi đã xuất bản, vào trang giới thiệu đề (`/thi-thu/gioi-thieu-de/{id}`) và chọn chế độ **Full Test (200 câu – 120 phút)**.
- **Bước 2:** Trên giao diện thi (`/thi-thu/giao-dien-thi/{attemptId}`), học viên nghe Audio, xem ảnh/đoạn văn và chọn đáp án trên bảng điều hướng câu hỏi, sau đó nhấn **Nộp bài**.
- **Bước 3:** Tại trang kết quả (`/thi-thu/ket-qua/{attemptId}`), hệ thống hiển thị tổng điểm quy đổi trên thang **990**, điểm thành phần Listening (tối đa 495) và Reading (tối đa 495), biểu đồ tỷ lệ đúng từng Part (Part 1–7) cùng bảng giải thích chi tiết từng câu.

[CHÈN ẢNH CHỤP MÀN HÌNH: Trang kết quả thi thử quy đổi thang 990 và giải thích chi tiết - URL: /thi-thu/ket-qua/{attemptId}]  
*Hình 4.3: Thử nghiệm kết quả thi thử TOEIC thang điểm 990 và phân tích từng Part.*

---

### 4.3. Đánh giá kết quả thử nghiệm

#### Bảng so sánh hệ thống StudyPrep với một số nền tảng ôn thi TOEIC hiện nay

| Tiêu chí so sánh | StudyPrep (Hệ thống xây dựng) | Study4 | Prep.vn |
| :--- | :--- | :--- | :--- |
| **Phạm vi kỹ năng TOEIC** | Đầy đủ 4 kỹ năng: Listening, Reading, Speaking, Writing (15 Part chuẩn ETS) | Chủ yếu Listening & Reading; Speaking/Writing hạn chế | Tập trung cả 4 kỹ năng theo lộ trình trả phí |
| **Công cụ nhập đề cho Quản trị viên** | Tích hợp **Bulk Import đa định dạng (Word/Excel/PDF)** kèm **Staging Review** & cắt ảnh/TTS tự động | Nhập liệu thủ công hoặc form chuẩn nội bộ | Nhập liệu nội bộ bởi đội ngũ biên tập |
| **Kiểm soát chuẩn Blueprint ETS** | Tự động kiểm soát chỉ tiêu từng Part và phát hiện câu trùng lặp (`TestFormService`) | Kiểm tra thủ công hoặc qua danh sách đề | Kiểm soát qua quy trình biên tập |
| **Cơ chế học từ vựng & Động lực** | Flashcards + Chủ đề cá nhân + **Cơ chế tích lũy Năng lượng (Energy)** mở khóa lượt thi | Flashcards theo bộ từ vựng có sẵn | Flashcards tích hợp lộ trình |
| **Chi phí triển khai & Tùy biến** | Mã nguồn mở nội bộ (Laravel + MySQL + Python), dễ tùy biến cho cơ sở đào tạo | Nền tảng thương mại đóng | Nền tảng thương mại đóng |

#### Đánh giá khách quan

- **Những kết quả đạt được:**
  1. Xây dựng hoàn chỉnh hệ thống web ôn thi TOEIC đáp ứng đầy đủ hai phân hệ Học viên và Quản trị viên với kiến trúc chuẩn MVC + Service Layer trên Laravel và MySQL.
  2. Giải quyết hiệu quả bài toán số hóa đề thi hàng loạt từ các tệp Word (`.docx`) và PDF phức tạp (bố cục 2 cột, ảnh Part 1, bảng đáp án riêng) thông qua kết hợp PHP DOM/Regex và Python (`PyMuPDF`, `pdfplumber`) cùng màn hình kiểm duyệt Staging Review an toàn.
  3. Đảm bảo tính bảo mật cao trong thi cử (ẩn `is_correct`, chấm điểm Server-side, phân quyền chặt chẽ qua `EnsureUserIsAdmin`) và tối ưu hiệu năng truy vấn bằng Eager Loading và Database Transactions.
  4. Thiết lập được bộ kiểm thử tự động quy mô lớn với **32 tệp kiểm thử (816 test cases, 4.461 assertions)** giúp kiểm soát chất lượng mã nguồn liên tục.
- **Những mặt còn hạn chế:**
  1. Một số bài kiểm thử tự động cũ (`MockTestPart1Test`, `FlashcardPracticeResultTest`, `ForgotPasswordTest`) còn phụ thuộc vào cấu hình MySQL cục bộ hoặc chuỗi HTML cũ nên chưa đồng bộ hoàn toàn khi chạy trên SQLite in-memory.
  2. Tính năng chấm điểm tự động cho kỹ năng Speaking (phát âm) và Writing (bài luận) hiện mới dừng ở mức ghi nhận bài làm hoặc phụ thuộc vào cấu hình API AI bên ngoài (`GEMINI_API_KEY`).
  3. Quy đổi điểm 990 hiện đang tính theo tỷ lệ tuyến tính trên số câu đúng (`round(($correct / 100) * 495)`) thay vì bảng tra cứu phân phối chuẩn (Score Conversion Table) của ETS.
- **Định hướng phát triển trong tương lai:**
  1. Tích hợp bảng quy đổi điểm chuẩn ETS theo từng dạng đề và bổ sung thuật toán lặp lại ngắt quãng (Spaced Repetition – SM-2) cho phân hệ Flashcards.
  2. Nâng cấp mô hình AI chuyên biệt (Whisper/Speech-to-Text và LLM Rubric) để chấm điểm chi tiết phát âm, ngữ pháp và từ vựng cho TOEIC Speaking & Writing.
  3. Đồng bộ 100% bộ kiểm thử tự động sang môi trường độc lập (`RefreshDatabase` + SQLite in-memory) và tích hợp quy trình CI/CD tự động chạy test khi đẩy mã nguồn.

---

## KẾT LUẬN VÀ TÀI LIỆU THAM KHẢO

### KẾT LUẬN

Qua quá trình nghiên cứu nghiệp vụ ôn thi chứng chỉ TOEIC chuẩn ETS, phân tích thiết kế hệ thống và triển khai xây dựng phần mềm **StudyPrep**, nhóm thực hiện đã hoàn thành đầy đủ các mục tiêu đề ra của Chuyên đề Tốt nghiệp Dự án Công nghệ:
- Về mặt lý thuyết và phân tích thiết kế: Nhóm đã đặc tả chi tiết yêu cầu chức năng, phi chức năng, hệ thống hóa các biểu đồ Use Case, ERD (hơn 20 bảng dữ liệu chuẩn hóa trong `database/schema.sql`), Biểu đồ triển khai và Biểu đồ gói sát với thực tế vận hành.
- Về mặt kỹ thuật và triển khai: Hệ thống vận hành trơn tru hai phân hệ Học viên (luyện tập 4 kỹ năng, thi thử mô phỏng phòng thi thực tế, học từ vựng Flashcards, phân tích tiến độ) và Quản trị viên (Dashboard KPI, quản lý đề thi theo Blueprint ETS, ngân hàng câu hỏi và quy trình Bulk Import Word/PDF qua vùng đệm Staging Review).
- Về mặt kiểm thử: Kết hợp chặt chẽ giữa kiểm thử thủ công theo kịch bản nghiệp vụ và kiểm thử tự động bằng PHPUnit (toàn dự án gồm 816 test cases với 4.461 assertions; riêng phân hệ Quản trị viên đạt **495/495 passed** với 2.966 assertions), khẳng định hệ thống đáp ứng tốt các yêu cầu về tính đúng đắn, an toàn dữ liệu và sẵn sàng ứng dụng vào thực tiễn hỗ trợ người học ôn luyện chứng chỉ TOEIC.

---

### TÀI LIỆU THAM KHẢO

[1] Đặng Văn Đức, *Phân tích thiết kế hệ thống thông tin hướng đối tượng với UML*, Nhà xuất bản Giáo dục Việt Nam, 2018.  
[2] Trương Ninh Thuận, *Giáo trình Kiểm thử phần mềm*, Nhà xuất bản Đại học Quốc gia Hà Nội, 2019.  
[3] Ian Sommerville, *Software Engineering*, 10th Edition, Pearson Education, 2016.  
[4] International Software Testing Qualifications Board (ISTQB), *Certified Tester Foundation Level (CTFL) Syllabus v4.0*, ISTQB, 2023.  
[5] Educational Testing Service (ETS), *TOEIC Listening and Reading Examinee Handbook*, ETS Princeton, NJ, 2024.  
[6] Educational Testing Service (ETS), *TOEIC Speaking and Writing Examinee Handbook*, ETS Princeton, NJ, 2024.  
[7] Laravel LLC, *Laravel Documentation — Routing, Eloquent ORM, Database Transactions & Testing*, [Trực tuyến]. Địa chỉ: https://laravel.com/docs.  
[8] Sebastian Bergmann, *PHPUnit 12 Manual — Writing Tests for PHP*, [Trực tuyến]. Địa chỉ: https://docs.phpunit.de.  
[9] Oracle Corporation, *MySQL 8.0 Reference Manual — InnoDB Storage Engine & Foreign Key Constraints*, [Trực tuyến]. Địa chỉ: https://dev.mysql.com/doc/refman/8.0/en/.  
[10] Artifex Software Inc., *PyMuPDF (fitz) & pdfplumber Documentation — PDF Text and Image Extraction*, [Trực tuyến]. Địa chỉ: https://pymupdf.readthedocs.io.
