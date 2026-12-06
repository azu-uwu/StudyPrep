# CHƯƠNG II: PHÂN TÍCH VÀ THIẾT KẾ HỆ THỐNG

## 2.1. Phân tích yêu cầu hệ thống

### 2.1.1. Yêu cầu chức năng

#### 2.1.1.12. Quản trị hệ thống

Phân hệ Quản trị hệ thống cho phép quản trị viên giám sát vận hành và quản lý toàn bộ dữ liệu đào tạo trên nền tảng StudyPrep, gồm 6 nhóm chức năng chính:

1. **Tổng quan quản trị:**
   - Thống kê theo thời gian thực số người dùng hoạt động, tài khoản bị khóa, tổng số đề thi, số câu hỏi theo 4 kỹ năng (Nghe, Đọc, Nói, Viết) và số câu hỏi chờ duyệt hoặc bị báo lỗi.
   - Thống kê số lượt nộp bài trong ngày, trong tuần và hiển thị biểu đồ xu hướng luyện thi giữa hai nhóm kỹ năng Nghe - Đọc và Nói - Viết.
   - Liệt kê danh sách phản ánh câu hỏi đang chờ xử lý kèm liên kết điều hướng nhanh tới câu hỏi tương ứng.

2. **Quản lý người dùng:**
   - Tìm kiếm theo họ tên, thư điện tử, tên đăng nhập hoặc mã người dùng; lọc theo vai trò (học viên, giảng viên, quản trị viên), trạng thái tài khoản (hoạt động, chờ duyệt, bị khóa) và thời gian tạo.
   - Thêm mới, cập nhật thông tin, phân quyền vai trò và đặt lại mật khẩu cho tài khoản.
   - Khóa tạm thời, mở khóa hoặc xóa tài khoản; hỗ trợ thao tác hàng loạt (khóa, mở khóa, xóa) và nhập, xuất danh sách qua tệp CSV.
   - Áp dụng cơ chế tự bảo vệ: ngăn quản trị viên tự hạ quyền, tự khóa, tự xóa tài khoản đang đăng nhập hoặc xóa tài khoản quản trị cuối cùng.

3. **Quản lý ngân hàng câu hỏi:**
   - Thêm, sửa, xóa câu hỏi đơn và nhóm câu hỏi dùng chung ngữ liệu theo 4 kỹ năng TOEIC (15 phần thi chuẩn ETS), kèm hình ảnh (hỗ trợ tải lên/cập nhật ảnh trực tiếp trong hộp thoại chỉnh sửa, kể cả câu Part 1 không cần nhập nội dung chữ), âm thanh, đoạn văn, lời thoại và giải thích; tự động đánh giá độ khó nếu chưa chỉ định.
   - Tìm kiếm theo mã câu hỏi, nội dung, giải thích và lời thoại; lọc theo 5 tiêu chí: kỹ năng, phần thi, độ khó, trạng thái và bộ đề thi.
   - Xem trước câu hỏi theo giao diện phòng thi; thao tác hàng loạt (phê duyệt, xóa lô, gắn vào đề thi, sinh âm thanh MP3 tự động từ văn bản) và xuất dữ liệu ra tệp CSV.

4. **Quản lý đề thi:**
   - Tạo khung đề thi theo 6 cấu trúc chuẩn ETS: TOEIC Listening & Reading (200 câu, 120 phút), TOEIC Listening (100 câu, 45 phút), TOEIC Reading (100 câu, 75 phút), TOEIC Speaking (11 câu, 20 phút), TOEIC Writing (8 câu, 60 phút) và TOEIC Speaking & Writing (19 câu, 80 phút).
   - Gắn câu hỏi từ ngân hàng hoặc tạo mới vào từng phần thi với cơ chế kiểm soát chỉ tiêu số lượng, chặn câu trùng lặp và chặn câu sai kỹ năng; hỗ trợ sửa trực tiếp và gỡ câu hỏi khỏi đề.
   - Tự động kiểm định chất lượng đề thi (lệch chỉ tiêu, sai kỹ năng, thiếu định dạng, trùng nội dung) và cung cấp công cụ gỡ nhanh câu trùng lặp/sai kỹ năng chỉ với một lần nhấn.
   - Duyệt xuất bản đề thi và khóa chức năng xóa đối với đề thi đã có lịch sử làm bài của học viên.

5. **Quản lý từ vựng hệ thống:**
   - Quản lý các bộ thẻ từ vựng dùng chung của hệ thống; tự động chuyển từ vựng sang bộ thẻ mặc định khác khi xóa một bộ thẻ.
   - Thêm, sửa, xóa từ vựng (từ gốc, loại từ, mức điểm, phiên âm quốc tế, nghĩa tiếng Việt, định nghĩa tiếng Anh, ví dụ, hình ảnh) và kiểm tra chống trùng lặp trong cùng bộ thẻ.
   - Xem trước thẻ học 2 mặt trực tiếp; thao tác hàng loạt (sinh âm thanh phát âm, chuyển bộ thẻ, xóa lô) và nhập, xuất từ vựng qua tệp CSV/Excel.

6. **Nhập câu hỏi hàng loạt:**
   - Tải lên tệp đề thi định dạng Word, Excel, CSV hoặc PDF, kèm tùy chọn tệp đáp án/lời giải rời hoặc tệp nén chứa hình ảnh, âm thanh.
   - Tự động phân luồng theo định dạng tệp để bóc tách phần thi, câu đơn, cụm câu hỏi, hình ảnh (bao gồm tự động lọc trang bìa/hướng dẫn và cắt tranh Part 1 từ PDF), bảng biểu, lời thoại và ghép nối đáp án sang vùng đệm (hỗ trợ nhận diện bổ sung từ PDF ảnh quét).
   - Cung cấp màn hình đối chiếu 2 cột kèm bản đồ điều hướng câu hỏi, cho phép lọc câu lỗi, xem trước theo giao diện phòng thi, chỉnh sửa nội dung, dán ảnh trực tiếp từ bộ nhớ tạm (`Ctrl+V`), nghe thử lời thoại bằng Web Speech API (2 giọng Nam/Nữ) và chọn chế độ gắn/thay thế câu hỏi vào đề thi đích trước khi lưu đồng bộ vào cơ sở dữ liệu.

---

### 2.1.2. Yêu cầu phi chức năng

#### 2.1.2.1. Yêu cầu về hiệu năng

- **Tối ưu truy vấn cơ sở dữ liệu:** Áp dụng cơ chế nạp trước dữ liệu liên kết và đếm số lượng quan hệ trong truy vấn chính, tránh phát sinh truy vấn lặp khi hiển thị bảng dữ liệu lớn.
- **Phân trang và xử lý theo lô:** Thực hiện phân trang phía máy chủ (giới hạn tối đa 100 bản ghi mỗi trang) và chia nhỏ dữ liệu theo từng lô khi cập nhật, xóa hàng loạt hoặc xuất tệp CSV.
- **Tối ưu nhập đề thi hàng loạt:** Bộ phân tích tài liệu thuần thuật toán xử lý đề thi 100–200 câu dưới 30 giây; dữ liệu chỉnh sửa tại màn hình đối chiếu được đóng gói thành một gói JSON thống nhất trước khi gửi về máy chủ để tránh vượt giới hạn tham số biểu mẫu.

#### 2.1.2.2. Yêu cầu về bảo mật

- **Phân quyền truy cập:** Toàn bộ đường dẫn quản trị được bảo vệ qua lớp xác thực đăng nhập và kiểm tra vai trò quản trị viên; truy cập trái phép bị từ chối với mã lỗi 403.
- **Bảo vệ dữ liệu và phiên làm việc:** Băm mật khẩu một chiều trước khi lưu trữ; sử dụng mã xác thực chống giả mạo yêu cầu trên mọi biểu mẫu; mã hóa ký tự hiển thị để phòng chống chèn mã độc và tham số hóa truy vấn để chống tiêm nhiễm SQL.
- **Kiểm soát tệp tải lên và bảo mật bài thi:** Giới hạn định dạng và dung lượng tệp (ảnh tối đa 5 MB, âm thanh tối đa 15 MB, tệp đề thi tối đa 30 MB); ẩn hoàn toàn đáp án đúng và lời giải ở phía máy chủ trong suốt quá trình học viên làm bài thi.

#### 2.1.2.3. Yêu cầu về tính dễ sử dụng

- **Bố cục nhất quán:** Các trang quản trị dùng chung khung giao diện gồm thanh điều hướng bên trái, thanh định hướng vị trí, thẻ chỉ số thống kê, thanh lọc và bảng dữ liệu đồng nhất.
- **Phản hồi tức thời và giữ ngữ cảnh:** Hiển thị thông báo kết quả rõ ràng sau mỗi thao tác và giữ nguyên bộ lọc, từ khóa tìm kiếm, vị trí trang khi quay lại danh sách.

#### 2.1.2.4. Yêu cầu về tính tương thích

- **Tương thích trình duyệt:** Vận hành ổn định trên các trình duyệt phổ biến gồm Google Chrome, Microsoft Edge, Mozilla Firefox và Safari.
- **Tương thích đa thiết bị:** Giao diện tự động co giãn bố cục bảng và thu gọn thanh điều hướng thành ngăn kéo trên màn hình máy tính lớn (1920 px), máy tính xách tay (1366 px) và thiết bị di động.

#### 2.1.2.5. Yêu cầu về tính ổn định và toàn vẹn dữ liệu

- **Giao dịch nguyên tử:** Các thao tác ghi dữ liệu đa bảng (tạo câu hỏi kèm đáp án, lưu đề nhập hàng loạt, gắn câu hỏi vào đề, khóa tài khoản) được thực hiện trong giao dịch nguyên tử, tự động hoàn tác khi phát sinh lỗi.
- **Bảo toàn lịch sử và dọn dẹp dữ liệu tạm:** Khóa thao tác xóa đối với đề thi đã có lượt làm bài của học viên; tự động xóa thư mục tạm sau khi lưu thành công hoặc quá 24 giờ.

#### 2.1.2.6. Yêu cầu về khả năng bảo trì và mở rộng

- **Kiến trúc phân tầng rõ ràng:** Tách biệt tầng điều hướng, tầng điều khiển, tầng xử lý nghiệp vụ, tầng mô hình dữ liệu và tầng giao diện, thuận tiện cho việc bảo trì và nâng cấp.
- **Mở rộng định dạng nhập liệu:** Các bộ phân tích tài liệu (Word, Excel, CSV, PDF) được tổ chức thành từng bộ chuyển đổi độc lập theo giao diện chuẩn chung, dễ dàng bổ sung định dạng mới mà không ảnh hưởng hệ thống lõi.

---

### 2.1.3. Biểu đồ ca sử dụng

#### 2.1.3.3. Biểu đồ ca sử dụng quản lý tài khoản

```mermaid
flowchart LR
    User(["Người dùng (Học viên / Quản trị viên)"])

    subgraph AccountMod["Quản lý tài khoản"]
        A1["Đăng ký / Đăng nhập / Đăng xuất"]
        A2["Khôi phục mật khẩu (Quên mật khẩu)"]
        A3["Xem thông tin hồ sơ cá nhân"]
        A4["Cập nhật thông tin cá nhân"]
        A5["Cập nhật ảnh đại diện"]
        A6["Đổi mật khẩu"]
        A7["Thiết lập mục tiêu học tập"]
    end

    User --> A1
    User --> A2
    User --> A3
    User --> A4
    User --> A5
    User --> A6
    User --> A7
```

**Bảng 2.0: Đặc tả ca sử dụng Quản lý tài khoản**

| Thành phần | Nội dung đặc tả |
| :--- | :--- |
| **Tên ca sử dụng** | Quản lý tài khoản |
| **Tác nhân chính / phụ** | Tác nhân chính: Người dùng (Học viên, Quản trị viên). Tác nhân phụ: Dịch vụ gửi email xác thực / khôi phục mật khẩu. |
| **Mô tả tóm tắt** | Cho phép người dùng đăng ký, đăng nhập, khôi phục mật khẩu, xem và cập nhật thông tin hồ sơ cá nhân (họ tên, ngày sinh, số điện thoại, giới tính, thành phố), thay đổi ảnh đại diện, đổi mật khẩu và thiết lập mục tiêu điểm số / ngày thi TOEIC. |
| **Điều kiện tiên quyết** | Đối với các thao tác hồ sơ, đổi mật khẩu và thiết lập mục tiêu: người dùng đã đăng nhập vào hệ thống bằng tài khoản hợp lệ. |
| **Luồng sự kiện chính** | 1. Người dùng truy cập trang Hồ sơ cá nhân (`/ho-so`).<br>2. Hệ thống hiển thị thông tin tài khoản, ảnh đại diện, thống kê tiến độ và mục tiêu học tập hiện tại.<br>3. Người dùng chỉnh sửa thông tin cá nhân, tải lên ảnh đại diện mới, đổi mật khẩu hoặc cập nhật mục tiêu điểm số / ngày thi.<br>4. Hệ thống kiểm tra tính hợp lệ của dữ liệu (định dạng ảnh, mật khẩu hiện tại, ràng buộc giới hạn tốc độ đổi mật khẩu), lưu vào bảng `users` / `goals` và hiển thị thông báo thành công. |
| **Luồng sự kiện thay thế / ngoại lệ** | - Mật khẩu hiện tại không đúng hoặc mật khẩu mới không khớp xác nhận: hệ thống từ chối cập nhật và báo lỗi chi tiết.<br>- Tệp ảnh đại diện sai định dạng hoặc vượt dung lượng cho phép: hệ thống hủy tải lên và cảnh báo.<br>- Gửi yêu cầu đổi mật khẩu liên tiếp vượt ngưỡng giới hạn (`throttle`): hệ thống tạm chặn để đảm bảo an toàn tài khoản. |
| **Hậu điều kiện** | Thông tin hồ sơ, ảnh đại diện, mật khẩu hoặc mục tiêu học tập của người dùng được cập nhật đồng bộ trong cơ sở dữ liệu. |

---

#### 2.1.3.14. Biểu đồ ca sử dụng quản trị hệ thống

##### a. Biểu đồ ca sử dụng tổng quát phân hệ Quản trị hệ thống

```mermaid
flowchart LR
    Admin(["Quản trị viên"])

    subgraph Sys["Phân hệ Quản trị hệ thống StudyPrep"]
        UC1["Xem tổng quan Dashboard"]
        UC2["Quản lý người dùng"]
        UC3["Quản lý ngân hàng câu hỏi"]
        UC4["Quản lý đề thi"]
        UC5["Quản lý từ vựng hệ thống"]
        UC6["Nhập câu hỏi hàng loạt"]
    end

    Admin --> UC1
    Admin --> UC2
    Admin --> UC3
    Admin --> UC4
    Admin --> UC5
    Admin --> UC6
```

##### b. Biểu đồ ca sử dụng phân rã và bảng đặc tả chi tiết

###### 1. Quản lý người dùng

```mermaid
flowchart LR
    Admin(["Quản trị viên"])

    subgraph UserMod["Quản lý người dùng"]
        U1["Tìm kiếm và lọc người dùng"]
        U2["Thêm mới và phân quyền tài khoản"]
        U3["Cập nhật thông tin tài khoản"]
        U4["Khóa / Mở khóa tài khoản"]
        U5["Đặt lại mật khẩu"]
        U6["Xóa tài khoản"]
        U7["Thao tác hàng loạt"]
        U8["Nhập / Xuất danh sách CSV"]
    end

    Admin --> U1
    Admin --> U2
    Admin --> U3
    Admin --> U4
    Admin --> U5
    Admin --> U6
    Admin --> U7
    Admin --> U8
```

**Bảng 2.1: Đặc tả ca sử dụng Quản lý người dùng**

| Thành phần | Nội dung đặc tả |
| :--- | :--- |
| **Tên ca sử dụng** | Quản lý người dùng |
| **Tác nhân chính / phụ** | Tác nhân chính: Quản trị viên. Tác nhân phụ: Không có. |
| **Mô tả tóm tắt** | Cho phép quản trị viên tìm kiếm, lọc, tạo mới, phân quyền, chỉnh sửa thông tin, khóa/mở khóa, đặt lại mật khẩu, xóa tài khoản và nhập/xuất danh sách người dùng qua CSV. |
| **Điều kiện tiên quyết** | Quản trị viên đã đăng nhập bằng tài khoản có quyền quản trị hợp lệ. |
| **Luồng sự kiện chính** | 1. Quản trị viên mở trang Quản lý người dùng.<br>2. Hệ thống hiển thị thẻ thống kê và bảng danh sách người dùng có phân trang.<br>3. Quản trị viên tìm kiếm theo từ khóa hoặc lọc theo vai trò, trạng thái, thời gian.<br>4. Quản trị viên thực hiện thêm mới, sửa thông tin, khóa/mở khóa, đặt lại mật khẩu, xóa, thao tác hàng loạt hoặc nhập/xuất CSV.<br>5. Hệ thống kiểm tra hợp lệ dữ liệu, cập nhật cơ sở dữ liệu, ghi nhật ký hoạt động và thông báo kết quả. |
| **Luồng sự kiện thay thế / ngoại lệ** | - Thư điện tử hoặc tên đăng nhập trùng/sai định dạng: hệ thống từ chối lưu và báo lỗi.<br>- Quản trị viên tự khóa, tự hạ quyền hoặc tự xóa chính mình: hệ thống chặn thao tác và cảnh báo.<br>- Xóa tài khoản quản trị cuối cùng: hệ thống hủy thao tác và báo lỗi.<br>- Tệp CSV có dòng sai định dạng hoặc trùng thư điện tử: hệ thống bỏ qua dòng lỗi và thống kê số dòng bỏ qua. |
| **Hậu điều kiện** | Dữ liệu tài khoản và phân quyền được cập nhật chính xác; nhật ký thao tác được lưu vết đầy đủ. |

---

###### 2. Quản lý ngân hàng câu hỏi

```mermaid
flowchart LR
    Admin(["Quản trị viên"])
    TTS(["Dịch vụ chuyển văn bản thành giọng nói"])

    subgraph QMod["Quản lý ngân hàng câu hỏi"]
        Q1["Tìm kiếm và lọc 5 tiêu chí"]
        Q2["Tạo câu hỏi đơn / nhóm câu hỏi"]
        Q3["Xem trước giao diện phòng thi"]
        Q4["Cập nhật nội dung và tài nguyên"]
        Q5["Phê duyệt / Đổi trạng thái / Xóa"]
        Q6["Thao tác hàng loạt"]
        Q7["Sinh âm thanh MP3 tự động"]
        Q8["Xuất danh sách câu hỏi CSV"]
    end

    Admin --> Q1
    Admin --> Q2
    Admin --> Q3
    Admin --> Q4
    Admin --> Q5
    Admin --> Q6
    Admin --> Q7
    Admin --> Q8
    Q7 -.-> TTS
```

**Bảng 2.2: Đặc tả ca sử dụng Quản lý ngân hàng câu hỏi**

| Thành phần | Nội dung đặc tả |
| :--- | :--- |
| **Tên ca sử dụng** | Quản lý ngân hàng câu hỏi |
| **Tác nhân chính / phụ** | Tác nhân chính: Quản trị viên. Tác nhân phụ: Dịch vụ chuyển văn bản thành giọng nói. |
| **Mô tả tóm tắt** | Cho phép quản trị viên quản lý kho câu hỏi 4 kỹ năng TOEIC (câu đơn và câu chùm), tìm kiếm, lọc, xem trước, duyệt, sinh âm thanh MP3, gắn vào đề thi và xuất dữ liệu. |
| **Điều kiện tiên quyết** | Quản trị viên đã đăng nhập; danh mục kỹ năng và các phần thi chuẩn ETS đã tồn tại. |
| **Luồng sự kiện chính** | 1. Quản trị viên mở trang Ngân hàng câu hỏi.<br>2. Hệ thống hiển thị thống kê chỉ số và danh sách câu hỏi theo 5 bộ lọc.<br>3. Quản trị viên tạo mới câu hỏi đơn hoặc nhóm câu hỏi kèm nội dung, đáp án, giải thích và hình ảnh/âm thanh/lời thoại.<br>4. Quản trị viên xem trước giao diện phòng thi, chỉnh sửa, đổi trạng thái hoặc xóa câu hỏi.<br>5. Quản trị viên chọn nhiều câu hỏi để duyệt nhanh, xóa lô, gắn vào đề thi hoặc sinh âm thanh MP3 tự động.<br>6. Hệ thống ghi nhận dữ liệu trong giao dịch nguyên tử và thông báo kết quả. |
| **Luồng sự kiện thay thế / ngoại lệ** | - Tệp ảnh/âm thanh sai định dạng hoặc vượt dung lượng cho phép: hệ thống từ chối lưu và báo lỗi.<br>- Gắn hàng loạt vào đề thi có câu trùng, sai kỹ năng hoặc vượt chỉ tiêu: hệ thống chỉ gắn câu hợp lệ và báo số câu bị chặn.<br>- Lời thoại trống hoặc dịch vụ âm thanh gián đoạn: hệ thống báo lỗi riêng cho câu đó mà không ảnh hưởng các câu khác. |
| **Hậu điều kiện** | Câu hỏi, ngữ liệu và phương án trả lời được lưu đồng bộ; tệp media được lưu tại thư mục lưu trữ công khai. |

---

###### 3. Quản lý đề thi

```mermaid
flowchart LR
    Admin(["Quản trị viên"])

    subgraph TMod["Quản lý đề thi"]
        T1["Tìm kiếm và lọc đề thi"]
        T2["Tạo đề thi theo 6 cấu trúc ETS"]
        T3["Cập nhật thông tin đề thi"]
        T4["Gắn / Gỡ / Sửa câu hỏi trong đề"]
        T5["Kiểm định chất lượng và dọn câu lỗi"]
        T6["Xem trước và Duyệt xuất bản"]
        T7["Xóa đề thi"]
    end

    Admin --> T1
    Admin --> T2
    Admin --> T3
    Admin --> T4
    Admin --> T5
    Admin --> T6
    Admin --> T7
```

**Bảng 2.3: Đặc tả ca sử dụng Quản lý đề thi**

| Thành phần | Nội dung đặc tả |
| :--- | :--- |
| **Tên ca sử dụng** | Quản lý đề thi |
| **Tác nhân chính / phụ** | Tác nhân chính: Quản trị viên. Tác nhân phụ: Không có. |
| **Mô tả tóm tắt** | Cho phép quản trị viên tạo khung đề theo 6 cấu trúc chuẩn ETS, gắn/gỡ câu hỏi theo chỉ tiêu từng phần, kiểm định chất lượng, xuất bản và xóa đề thi an toàn. |
| **Điều kiện tiên quyết** | Quản trị viên đã đăng nhập; ngân hàng câu hỏi đã có dữ liệu để gắn vào đề hoặc tạo mới trực tiếp. |
| **Luồng sự kiện chính** | 1. Quản trị viên mở trang Quản lý đề thi để xem danh sách và tiến độ hoàn thiện.<br>2. Quản trị viên tạo đề thi mới với tên đề duy nhất và chọn 1 trong 6 cấu trúc ETS.<br>3. Tại màn hình chi tiết đề, quản trị viên gắn câu hỏi từ ngân hàng hoặc tạo mới vào từng phần thi.<br>4. Hệ thống tự động kiểm định chất lượng (chỉ tiêu, kỹ năng, định dạng, trùng lặp); quản trị viên có thể nhấn nút dọn nhanh câu trùng lặp/sai kỹ năng.<br>5. Quản trị viên xem trước đề thi và nhấn Duyệt & Xuất bản để kích hoạt toàn bộ câu hỏi trong đề. |
| **Luồng sự kiện thay thế / ngoại lệ** | - Đề thi đã có lượt làm bài của học viên: hệ thống khóa thao tác xóa và thông báo số lượt thi cần bảo toàn.<br>- Câu hỏi gắn vào đề sai kỹ năng hoặc vượt chỉ tiêu phần thi: hệ thống tự động chặn và báo rõ lý do.<br>- Đổi loại cấu trúc đề khi đã có câu hỏi: hệ thống tự động gỡ các câu hỏi không phù hợp với cấu trúc mới. |
| **Hậu điều kiện** | Đề thi đảm bảo đúng cấu trúc chuẩn ETS, toàn vẹn dữ liệu và sẵn sàng cho học viên làm bài. |

---

###### 4. Quản lý từ vựng hệ thống

```mermaid
flowchart LR
    Admin(["Quản trị viên"])
    TTS(["Dịch vụ chuyển văn bản thành giọng nói"])

    subgraph VMod["Quản lý từ vựng hệ thống"]
        V1["Tìm kiếm và lọc từ vựng"]
        V2["Quản lý bộ thẻ hệ thống"]
        V3["Thêm / Sửa / Xóa từ vựng"]
        V4["Xem trước thẻ học 2 mặt"]
        V5["Thao tác hàng loạt"]
        V6["Nhập / Xuất từ vựng CSV và Excel"]
    end

    Admin --> V1
    Admin --> V2
    Admin --> V3
    Admin --> V4
    Admin --> V5
    Admin --> V6
    V5 -.-> TTS
```

**Bảng 2.4: Đặc tả ca sử dụng Quản lý từ vựng hệ thống**

| Thành phần | Nội dung đặc tả |
| :--- | :--- |
| **Tên ca sử dụng** | Quản lý từ vựng hệ thống |
| **Tác nhân chính / phụ** | Tác nhân chính: Quản trị viên. Tác nhân phụ: Dịch vụ chuyển văn bản thành giọng nói. |
| **Mô tả tóm tắt** | Cho phép quản trị viên quản lý bộ thẻ dùng chung của hệ thống, thêm/sửa/xóa từ vựng có bắt trùng, xem trước thẻ học 2 mặt, thao tác hàng loạt và nhập/xuất CSV/Excel. |
| **Điều kiện tiên quyết** | Quản trị viên đã đăng nhập với quyền quản trị. |
| **Luồng sự kiện chính** | 1. Quản trị viên mở trang Từ vựng & Flashcards.<br>2. Hệ thống hiển thị thống kê, bộ lọc, bảng từ vựng và khung mô phỏng thẻ học 2 mặt.<br>3. Quản trị viên tạo/sửa bộ thẻ hệ thống hoặc thêm/sửa thông tin từ vựng.<br>4. Hệ thống kiểm tra trùng lặp từ trong cùng bộ thẻ trước khi lưu.<br>5. Quản trị viên lật xem trước thẻ học 2 mặt, thao tác hàng loạt (sinh âm thanh, chuyển bộ thẻ, xóa) hoặc nhập/xuất tệp CSV/Excel. |
| **Luồng sự kiện thay thế / ngoại lệ** | - Từ vựng trùng với từ đã có trong cùng bộ thẻ: hệ thống từ chối lưu và báo lỗi.<br>- Xóa bộ thẻ đang chứa từ vựng: hệ thống tự động chuyển từ vựng sang bộ thẻ mặc định khác trước khi xóa.<br>- Xóa từ vựng đã có tiến độ học của học viên: hệ thống tự động dọn dẹp liên kết tiến độ trong giao dịch nguyên tử. |
| **Hậu điều kiện** | Kho từ vựng và bộ thẻ dùng chung được cập nhật nhất quán, không trùng lặp trong cùng bộ thẻ. |

---

###### 5. Nhập câu hỏi hàng loạt

```mermaid
flowchart LR
    Admin(["Quản trị viên"])
    TTS(["Dịch vụ chuyển văn bản thành giọng nói"])

    subgraph BMod["Nhập câu hỏi hàng loạt"]
        B1["Tải tệp đề thi chính"]
        B2["Đính kèm tệp đáp án hoặc media rời"]
        B3["Phân tích và bóc tách sang vùng đệm"]
        B4["Đối chiếu 2 cột và chỉnh sửa"]
        B5["Dán ảnh bảng biểu và nghe thử âm thanh"]
        B6["Kiểm định và lưu nguyên tử vào CSDL"]
    end

    Admin --> B1
    Admin --> B2
    B1 --> B3
    B2 -.-> B3
    Admin --> B4
    Admin --> B5
    Admin --> B6
    B5 -.-> TTS
```

**Bảng 2.5: Đặc tả ca sử dụng Nhập câu hỏi hàng loạt**

| Thành phần | Nội dung đặc tả |
| :--- | :--- |
| **Tên ca sử dụng** | Nhập câu hỏi hàng loạt |
| **Tác nhân chính / phụ** | Tác nhân chính: Quản trị viên. Tác nhân phụ: Dịch vụ chuyển văn bản thành giọng nói (Web Speech API trên trình duyệt). |
| **Mô tả tóm tắt** | Cho phép quản trị viên tải lên tệp đề thi (Word, Excel, CSV, PDF) kèm tệp đáp án rời, bóc tách sang vùng đệm, đối chiếu chỉnh sửa trên giao diện 2 cột và lưu nguyên tử vào cơ sở dữ liệu (hoặc gắn/thay thế vào đề thi đích). |
| **Điều kiện tiên quyết** | Quản trị viên đã đăng nhập; tệp đề thi đúng định dạng hỗ trợ và dung lượng tối đa 30 MB. |
| **Luồng sự kiện chính** | 1. Quản trị viên mở màn hình Nhập câu hỏi hàng loạt.<br>2. Quản trị viên chọn tệp đề thi chính, tùy chọn tệp đáp án hoặc tệp nén media, cấu hình phạm vi nhận diện, đề thi đích và trạng thái.<br>3. Hệ thống tự động bóc tách dữ liệu, hợp nhất đáp án và chuyển sang màn hình Đối chiếu & Kiểm duyệt 2 cột.<br>4. Quản trị viên lọc câu lỗi hoặc nhảy nhanh qua bản đồ câu hỏi, sửa nội dung/đáp án, xem trước giao diện phòng thi, dán ảnh (`Ctrl+V`), nghe thử lời thoại 2 giọng Nam/Nữ và chọn chế độ gắn vào đề thi đích (thay câu cũ cùng Part, thay toàn bộ đề hoặc chỉ gắn thêm).<br>5. Quản trị viên nhấn Duyệt & Lưu; hệ thống kiểm định chặt chẽ, chuyển ảnh chính thức và ghi đồng bộ vào cơ sở dữ liệu (cùng bảng liên kết đề thi đích nếu có). |
| **Luồng sự kiện thay thế / ngoại lệ** | - Tệp PDF ảnh quét không có lớp văn bản hoặc tệp rỗng: hệ thống hỗ trợ nhận diện bổ sung hoặc báo lỗi và gợi ý chuyển sang Word/Excel hoặc đính kèm tệp đáp án.<br>- Phiên đối chiếu hết hạn: hệ thống điều hướng về trang tải tệp.<br>- Dữ liệu còn cụm câu thiếu sĩ số, trùng lặp hoặc thiếu đáp án bắt buộc: hệ thống chặn lưu và liệt kê lỗi cần sửa.<br>- Đề thi đích đã đủ chỉ tiêu câu hỏi ở chế độ *Chỉ gắn thêm*: hệ thống bỏ qua các câu vượt chỉ tiêu và thông báo rõ số lượng đã gắn/bỏ qua. |
| **Hậu điều kiện** | Câu hỏi, ngữ liệu và tài nguyên media được lưu nguyên tử vào ngân hàng đề (và gắn vào đề thi đích nếu có); dữ liệu tạm được dọn dẹp. |

---

## 2.4. Giao diện hệ thống

Các màn hình quản trị đều sử dụng chung khung bố cục gồm thanh điều hướng bên trái (chia 3 nhóm: Tổng quan, Quản lý đào tạo, Quản trị hệ thống) và thanh tiêu đề phía trên hiển thị đường dẫn phân cấp, tên quản trị viên cùng nút đăng xuất.

### 2.4.14. Giao diện tổng quan quản trị

- **Đường dẫn truy cập:** `/admin/dashboard`
- **Mục đích sử dụng:** Cung cấp số liệu vận hành theo thời gian thực về người dùng, lượt làm bài và danh sách phản ánh câu hỏi cần kiểm duyệt.
- **Các thành phần chức năng trên màn hình:**
  - **Thẻ chào mừng:** Hiển thị lời chào theo buổi trong ngày kèm tên quản trị viên.
  - **Lưới 2 thẻ KPI:** Thống kê *Người dùng hoạt động* và *Lượt làm bài hôm nay*.
  - **Biểu đồ xu hướng luyện thi:** Biểu đồ vùng theo từng ngày trong tuần so sánh lượt nộp bài giữa *Listening & Reading* và *Writing & Speaking*.
  - **Hàng đợi kiểm duyệt & Chấm bài:** Liệt kê tối đa 5 phản ánh câu hỏi đang chờ duyệt kèm nút *Xem câu hỏi* để xử lý nhanh.

```text
[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Tổng quan Dashboard tại /admin/dashboard]
```
*Hình 2.14: Giao diện tổng quan quản trị (`/admin/dashboard`)*

---

### 2.4.15. Giao diện quản lý người dùng

- **Đường dẫn truy cập:** `/admin/users`
- **Mục đích sử dụng:** Tra cứu, thêm mới, phân quyền, khóa/mở khóa tài khoản, đặt lại mật khẩu và nhập/xuất danh sách người dùng.
- **Các thành phần chức năng trên màn hình:**
  - **Thanh tiêu đề:** Hiển thị tổng số người dùng cùng 3 nút *Xuất CSV*, *Nhập CSV* và *Thêm người dùng*.
  - **Dãy 3 thẻ KPI:** Tổng số người dùng, Giảng viên & Nhân sự, và Tài khoản bị khóa.
  - **Thanh tìm kiếm và bộ lọc:** Ô tìm kiếm từ khóa và 3 bộ lọc theo vai trò, trạng thái, thời gian tạo.
  - **Thanh thao tác hàng loạt:** Tự động hiện khi chọn dòng, gồm các nút *Khóa đã chọn*, *Mở khóa đã chọn* và *Xóa đã chọn*.
  - **Bảng danh sách người dùng:** Hiển thị mã người dùng, họ tên, email, vai trò, trạng thái, số lượt thi, ngày tạo và cột nút thao tác nhanh kèm phân trang.

```text
[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Quản lý người dùng tại /admin/users]
```
*Hình 2.15: Giao diện quản lý người dùng (`/admin/users`)*

---

### 2.4.16. Giao diện quản lý câu hỏi

- **Đường dẫn truy cập:** `/admin/questions`
- **Mục đích sử dụng:** Quản lý kho câu hỏi TOEIC 4 kỹ năng, tìm kiếm, lọc đa chiều, xem trước theo giao diện thi, duyệt câu hỏi, gắn vào đề thi và sinh âm thanh MP3.
- **Các thành phần chức năng trên màn hình:**
  - **Thanh tiêu đề:** Nút *Thêm câu hỏi mới* và menu *Thao tác khác* (Import hàng loạt, Tạo nhóm câu hỏi, Tải Word mẫu, Xuất Excel/CSV); hiển thị thêm biểu ngữ ngữ cảnh khi đang chọn câu gắn vào đề thi.
  - **Dãy 4 thẻ KPI:** Tổng số câu hỏi, TOEIC Listening & Reading, TOEIC Speaking & Writing, và Cần kiểm duyệt & Báo lỗi.
  - **Khung tìm kiếm và 5 bộ lọc:** Tìm kiếm theo mã, nội dung, giải thích, lời thoại; lọc theo kỹ năng, phần thi, độ khó, trạng thái và bộ đề thi.
  - **Thanh thao tác hàng loạt và bảng dữ liệu:** Hỗ trợ duyệt nhanh, xóa lô, gắn vào đề thi hoặc sinh âm thanh MP3 theo lô; mỗi dòng có nút xem trước phòng thi, sửa (hỗ trợ tải lên/thay đổi trực tiếp ảnh minh họa), duyệt, sinh âm thanh đơn lẻ và xóa.

```text
[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Quản lý ngân hàng câu hỏi tại /admin/questions]
```
*Hình 2.16: Giao diện quản lý câu hỏi (`/admin/questions`)*

---

### 2.4.17. Giao diện quản lý đề thi

- **Đường dẫn truy cập:** `/admin/tests` (danh sách đề thi) và `/admin/tests/{id}` (chi tiết và soạn đề thi)
- **Mục đích sử dụng:** Quản lý danh mục đề thi theo 6 cấu trúc chuẩn ETS, theo dõi tỷ lệ hoàn thiện, kiểm định chất lượng và biên soạn câu hỏi từng phần.
- **Các thành phần chức năng trên màn hình:**
  - **Màn hình danh sách (`/admin/tests`):**
    - Nút *Thêm đề thi* mở hộp thoại nhập tên đề và chọn cấu trúc ETS.
    - Dãy 4 thẻ KPI (Tổng số đề, Listening & Reading, Speaking & Writing, Đã hoàn thiện 100%).
    - Thanh tìm kiếm, lọc theo loại đề/trạng thái và bảng tiến độ hoàn thiện kèm nút soạn đề, sửa, xóa.
  - **Màn hình chi tiết (`/admin/tests/{id}`):**
    - Thanh điều khiển gồm trạng thái lưu và các nút *Sinh Audio TTS hàng loạt*, *Xem trước Đề thi*, *Chọn từ Ngân hàng*, *Tạo câu hỏi mới*, *Lưu đề thi*, *Duyệt & Xuất bản*.
    - Thẻ tiến độ tổng quan và khung cảnh báo kiểm định chất lượng kèm nút *Xóa nhanh câu trùng / sai kỹ năng*.
    - Danh sách từng phần thi chuẩn ETS hiển thị thanh tiến độ riêng và các câu hỏi đơn/cụm câu hỏi kèm nút sửa hoặc gỡ khỏi đề.

```text
[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Danh sách đề thi tại /admin/tests]
```
*Hình 2.17a: Giao diện danh sách đề thi (`/admin/tests`)*

```text
[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Chi tiết & Soạn đề thi tại /admin/tests/{id}]
```
*Hình 2.17b: Giao diện chi tiết và soạn đề thi (`/admin/tests/{id}`)*

---

### 2.4.18. Giao diện quản lý từ vựng hệ thống

- **Đường dẫn truy cập:** `/admin/vocabularies` (và `/admin/vocabularies/import`)
- **Mục đích sử dụng:** Quản lý kho từ vựng và bộ thẻ Flashcard dùng chung của hệ thống, xem trước thẻ học 2 mặt và nhập/xuất dữ liệu hàng loạt.
- **Các thành phần chức năng trên màn hình:**
  - **Thanh tiêu đề:** Hiển thị tổng số từ, số bộ thẻ, nút *Thêm từ vựng* và menu *Thao tác khác* (Xuất Excel/CSV, Nhập file, Quản lý bộ thẻ, Tạo bộ thẻ mới, bật/tắt khung Flashcard).
  - **Dãy 4 thẻ KPI:** Tổng số từ vựng, Bộ thẻ Flashcards mở, Từ vựng đã thuộc và Lượt tương tác học tập.
  - **Khung tìm kiếm và 3 bộ lọc:** Tìm theo từ, phiên âm, nghĩa, định nghĩa; lọc theo từ loại, mức điểm và bộ thẻ.
  - **Bố cục 2 cột chính:** Cột trái chứa thanh thao tác hàng loạt (sinh âm thanh, gán bộ thẻ, xóa lô) và bảng từ vựng; cột phải là khung xem trước thẻ học 2 mặt cho phép lật thẻ và nghe phát âm.
  - **Màn hình nhập hàng loạt (`/admin/vocabularies/import`):** Vùng tải tệp CSV/Excel/TXT, bảng quy chuẩn 8 cột kèm nút tải tệp mẫu, và cấu hình bộ thẻ đích cùng chế độ xử lý trùng lặp.

```text
[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Quản lý Từ vựng & Flashcards tại /admin/vocabularies]
```
*Hình 2.18: Giao diện quản lý từ vựng hệ thống (`/admin/vocabularies`)*

---

### 2.4.19. Giao diện nhập câu hỏi hàng loạt

- **Đường dẫn truy cập:** `/admin/questions/bulk-import` (tải tệp) và `/admin/questions/import/review/{batchId}` (đối chiếu kiểm duyệt)
- **Mục đích sử dụng:** Tải lên tệp đề thi đa định dạng, đối chiếu kết quả bóc tách với ngữ liệu gốc và chỉnh sửa trước khi lưu chính thức vào ngân hàng câu hỏi.
- **Các thành phần chức năng trên màn hình:**
  - **Màn hình tải tệp (`/admin/questions/bulk-import`):**
    - Thanh tiêu đề có nút *Tải file mẫu* theo từng kỹ năng và nút quay lại danh sách.
    - Bố cục 2 cột: cột trái gồm 2 vùng kéo thả (*Tệp đề thi chính* và *Tệp Đáp án & Lời giải*); cột phải gồm tùy chọn phạm vi nhận diện, đề thi đích, trạng thái xuất bản và nút phân tích.
  - **Màn hình đối chiếu kiểm duyệt (`/admin/questions/import/review/{batchId}`):**
    - Thanh điều khiển cố định hiển thị tên tệp, chỉ số thống kê (tổng câu, hợp lệ, lỗi, ảnh, lời thoại), nút lọc nhanh (tất cả, chỉ câu lỗi, mở rộng tất cả, theo phần thi), nút tải gói dữ liệu XML, nút *Duyệt & Lưu vào Ngân hàng đề*, tùy chọn trạng thái xuất bản, đề thi đích kèm chế độ gắn đề (*Thay câu cũ cùng Part*, *Thay toàn bộ câu của đề*, *Chỉ gắn thêm vào chỗ trống*) và thanh đối soát chỉ tiêu ETS.
    - Bố cục chính gồm khung đối chiếu 2 cột cho từng cụm câu hỏi và **bản đồ điều hướng câu hỏi** bên phải (tô màu trạng thái hợp lệ/lỗi để nhảy nhanh tới từng câu): cột trái (40%) hiển thị ngữ liệu gốc; cột phải (60%) cho phép sửa mã phần thi, đoạn văn, ảnh minh họa (hỗ trợ dán ảnh từ bộ nhớ tạm `Ctrl+V` và tự động tải lên vùng đệm), lời thoại (có nút nghe thử bằng Web Speech API 2 giọng Nam/Nữ), câu hỏi, 4 phương án A/B/C/D, đáp án đúng, giải thích và nút *Xem trước* theo giao diện phòng thi. Các câu lỗi được đánh dấu viền đỏ nổi bật.

```text
[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Tải lên tệp Nhập câu hỏi hàng loạt tại /admin/questions/bulk-import]
```
*Hình 2.19a: Giao diện tải lên tệp nhập câu hỏi hàng loạt (`/admin/questions/bulk-import`)*

```text
[CHÈN ẢNH CHỤP MÀN HÌNH: Giao diện Đối chiếu & Kiểm duyệt 2 cột tại /admin/questions/import/review/{batchId}]
```
*Hình 2.19b: Giao diện đối chiếu và kiểm duyệt dữ liệu nhập hàng loạt (`/admin/questions/import/review/{batchId}`)*
