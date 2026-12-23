# Kịch bản demo hệ thống quản lý nhà cho thuê

Dữ liệu mẫu do `ReportDemoSeeder` dựng (2 toà, 15 phòng, 15 hợp đồng, 11 kỳ phiếu thu gần nhất, "hôm nay" = ngày chạy seed). Mọi mốc thời gian tính theo tháng hiện tại nên chạy lúc nào cũng ra đúng 11 kỳ gần nhất; các số tiền bên dưới là số tại thời điểm seed ngày 20/12/2026, số thật xem trên màn hình.

## 0. Chuẩn bị (5 phút trước khi demo)

```bash
php artisan migrate:fresh --seed --seeder=ReportDemoSeeder
```

- Lệnh xóa sạch DB, kể cả tài khoản ngân hàng nhận tiền (seed chỉ tạo số giả `10001234567`). Vào **Cài đặt → Tài khoản nhận tiền** nhập lại số thật để mã QR đúng.
- `MAIL_MAILER=log`: nhắc nợ không gửi mail thật, nội dung ghi vào `storage/logs/laravel.log`.
- Mở sẵn hai cửa sổ: một cửa sổ admin, một cửa sổ ẩn danh cho chủ hộ / thành viên.
- Seed chỉ chạy một lần trên DB trống. Sau mỗi buổi demo chạy lại lệnh trên để về trạng thái ban đầu.

### Tài khoản (mật khẩu chung: `password`)

| Vai trò | Email | Dùng để demo |
| --- | --- | --- |
| Quản trị | `admin@gmail.com` | Toàn bộ phần quản lý |
| Chủ hộ A101 | `an.nguyen@example.com` | Hộ trả đúng hạn, không nợ |
| Thành viên A101 | `bich.tran@example.com` | Thành viên chỉ được xem |
| Chủ hộ A102 | `cuong.le@example.com` | Hộ nợ quá hạn 2 kỳ |
| Chủ hộ A103 | `ha.dang@example.com` | Khai báo CCCD bị trả lại, phải sửa gửi lại |
| Chủ hộ A303 | `tuan.kieu@example.com` | Hộ 4 người, có vợ chưa có tài khoản để chủ hộ tự cấp |
| Chủ hộ B202 | `thanh.cao@example.com` | Hộ nợ quá hạn |
| Chủ hộ B201 | `hai.do@example.com` | Hộ đổi phòng, đang trả góp phiếu tháng trước |
| Đã khóa | `anh.vu@example.com` | Khách đã trả phòng còn nợ, đăng nhập bị chặn |

Còn lại cùng quy ước `tên.họ@example.com`: `hoa.vu` (A201), `minh.dinh` (A301), `bao.trinh` (B101), `mai.ngo` (B102). Chưa có tài khoản (để demo cấp tài khoản): Mai Xuân Trường và Lương Thị Hoa (B203), Nguyễn Thị Dung (A102), Hồ Thị Phương (A301), Lê Mai Hương (A303), Vương Thảo Nhi (B102).

## 1. Thứ tự demo gợi ý (khoảng 25 phút)

### Bước 1. Tổng quan và báo cáo (admin, 3 phút)
- Đăng nhập `admin@gmail.com`. Trang **Tổng quan**: tỷ lệ lấp đầy (11/15 phòng), doanh thu phát hành và thực thu 12 tháng, công nợ còn phải thu (khoảng 13,9 triệu), thực thu tháng này (khoảng 27 triệu).
- Đổi năm / khoảng lọc, bấm xuất CSV doanh thu.
- Nói rõ cách tính: phát hành theo phiếu đã chốt, thực thu theo biên lai không hủy và không tính khoản trừ cọc.

### Bước 2. Phòng trọ (2 phút)
- **Phòng trọ**: hai toà, mã phòng có tiền tố toà (A101, B203...). Ba phòng trống (A202, A302, B103), một phòng đang bảo trì (A203, chống thấm).
- Mở **A101**: nội thất, xu hướng phiếu thu, lịch sử chỉ số. Đồng hồ điện được thay ngày 12/08 nên kỳ đó có hai đoạn chỉ số.
- Mở **B201**: hợp đồng chuyển từ B103 (đổi phòng, cùng nhóm người ở).

### Bước 3. Duyệt thành viên và khai báo (admin, 3 phút)
Vào **Thành viên** (huy hiệu đỏ là số mục chờ):
- Duyệt **Lê Hoàng Nam** xin vào ở phòng A102.
- Xem khai báo **Mai Xuân Trường**, **Lương Thị Hoa** (B203) trạng thái "đã gửi" → xác nhận hồ sơ.
- **Đặng Thu Hà** (A103) đang ở trạng thái bị trả lại, lý do "ảnh CCCD bị mờ" (dùng ở bước 9).

### Bước 4. Hợp đồng chờ duyệt, cấp tài khoản chủ hộ (4 phút)
Phòng **B203** có hợp đồng mới từ 15/12 nhưng văn bản đang chờ chủ hộ duyệt, nên chưa lập được phiếu thu.
- Admin cấp tài khoản cho **Mai Xuân Trường** (ở danh sách Thành viên), ghi lại mật khẩu tạm.
- Cửa sổ ẩn danh: đăng nhập anh Trường, hệ thống bắt đổi mật khẩu → vào **Hợp đồng thuê** → duyệt hợp đồng.
- Quay lại admin: văn bản hợp đồng đã ở trạng thái duyệt, xuất PDF / Word.

### Bước 5. Chốt chỉ số và lập phiếu thu tháng này (admin, 5 phút)
- Vào **Thu tiền → Phiếu thu**, chọn kỳ tháng hiện tại, bấm lập phiếu hàng loạt. Danh sách bỏ qua nêu lý do: **A301** và **B101** chưa chốt chỉ số.
- Sang tab **Chốt chỉ số**: nhập chỉ số cho A301, B101 (nhập số nhỏ hơn kỳ trước để thấy cảnh báo âm). Nếu đã cấu hình dịch vụ nhận dạng ảnh đồng hồ thì chụp / tải ảnh để hệ thống gợi ý số.
- Lập phiếu lại: giờ có đủ phiếu nháp. Mở một phiếu: dòng tiền phòng, điện, nước, dịch vụ; sửa / thêm dòng phát sinh, chốt phiếu.
- Phiếu nháp kỳ trước của **A201** (`HD202611-0104`) còn chưa chốt: chốt ở đây.

### Bước 6. Thu tiền (admin, 3 phút)
- **B201**, phiếu `HD202611-0109`: đã thu 2.146.000, còn 2.145.000 → ghi đợt thu thứ hai, in biên lai PDF.
- Mở phiếu bất kỳ để xem mã QR chuyển khoản theo tài khoản đã cài.
- Biên lai `PT000036` là khoản thu nhập nhầm đã hủy và thu lại: dùng để nói về hủy biên lai (phiếu vẫn nhận lại đúng số tiền).
- Phiếu `HD202606-0050` (A201) đã hủy do nhập sai chỉ số điện, kỳ đó đã lập lại phiếu đúng.

### Bước 7. Công nợ và nhắc nợ (admin, 3 phút)
- Tab **Công nợ**: **A102** nợ 2 kỳ (10 và 11), **B202** nợ kỳ 11, **B201** nợ một phần, **A202** (đã trả phòng) còn nợ sau khi trừ cọc.
- **Cài đặt → Nhắc nợ**: nhật ký 34 lần nhắc (sắp đến hạn, quá hạn theo tuần, hợp đồng sắp hết hạn), có một dòng gửi lỗi. Bấm chạy nhắc ngay, mở `storage/logs/laravel.log` để cho xem nội dung thư.

### Bước 8. Gia hạn, trả phòng và tất toán cọc (admin, 3 phút)
- **A102** hết hạn 10/01/2027 và **B102** hết hạn 31/12/2026: hai hợp đồng sắp hết hạn (đã có thư nhắc). Gia hạn A102.
- Phòng **B102** → Thao tác → **Trả phòng và tất toán**: chọn ngày trả, chốt điện nước, lập phiếu kỳ cuối, rồi tất toán (hợp đồng kết thúc cùng lúc): trừ nợ cũ nhất trước, rồi hư hỏng, còn lại hoàn khách.
- Các biên bản tất toán có sẵn để so sánh: A103 (hỏng khóa trừ 300.000, hoàn 3.500.000), A203 và B103 (hoàn đủ), A202 (cọc trừ hết vẫn thiếu 823.500).

### Bước 9. Cổng chủ hộ và thành viên (cửa sổ ẩn danh, 4 phút)
- `an.nguyen@example.com`: **Phòng của tôi**, phiếu thu có QR + tải PDF, hợp đồng, hồ sơ. Không có nợ.
- `bich.tran@example.com` (thành viên): chỉ xem, không có quyền thêm người.
- `cuong.le@example.com`: phiếu quá hạn hiển thị rõ; người ở cùng đang chờ duyệt (hoặc đã duyệt nếu bạn làm bước 3).
- `ha.dang@example.com`: thấy lý do hồ sơ bị trả lại → chụp lại CCCD, gửi lại → admin xác nhận.
- `tuan.kieu@example.com`: hộ 4 người (2 trẻ em chưa có CCCD); chủ hộ tự cấp tài khoản cho vợ **Lê Mai Hương** và đặt lại mật khẩu.
- `anh.vu@example.com`: đăng nhập bị chặn do tài khoản khóa; admin mở khóa ở **Cài đặt → Người dùng**.

## 2. Bản đồ tình huống trong dữ liệu

| Tình huống | Ở đâu | Ghi chú |
| --- | --- | --- |
| Hộ trả đúng hạn, chuyển khoản | A101, A301 | Không nợ |
| Hộ trả muộn, nợ quá hạn nhiều kỳ | A102 (2 kỳ), B202 | Có nhắc nợ theo tuần |
| Trả hai đợt | A303, B102, B201 | B201 còn một đợt chưa trả |
| Tiền mặt / hỗn hợp | A201, A103 cũ, B101, A203 | Thu theo cả hai hình thức |
| Phiếu nháp chưa chốt | A201 kỳ trước | `HD202611-0104` |
| Phiếu đã hủy | A201 tháng 6 | Nhập sai chỉ số điện |
| Biên lai đã hủy | `PT000036` (B101) | Nhập nhầm số tiền |
| Thay đồng hồ giữa kỳ | A101 điện, tháng 8 | Hai đoạn chỉ số trong một phiếu |
| Thiếu chỉ số tháng này | A301, B101 | Demo nhập chỉ số, lập phiếu |
| Tiền phòng ở lẻ ngày | Hợp đồng bắt đầu / kết thúc giữa tháng | Chia theo số ngày |
| Hợp đồng sắp hết hạn | A102, B102 | Thư nhắc 30 và 7 ngày |
| Trả phòng + tất toán cọc | A103, A202, A203, B103 | Hoàn đủ / trừ hư hỏng / thiếu |
| Đổi phòng, giữ nhóm người ở | B103 → B201 | Hợp đồng liên kết `previous` |
| Hợp đồng chờ chủ hộ duyệt | B203 | Chưa lập được phiếu thu |
| Thành viên chờ duyệt vào ở | Lê Hoàng Nam (A102) | |
| Khai báo đã gửi / bị trả lại | B203 / Đặng Thu Hà | |
| Trẻ em chưa có CCCD | A201, A303, B103 | Chỉ tính vào số người ở |
| Phòng bảo trì, phòng trống | A203; A202, A302, B103 | |
| Tài khoản bị khóa | `anh.vu@example.com` | Khách đã trả phòng |
| Người ở chưa có tài khoản | Dung, Phương, Hương, Nhi, B203 | Demo cấp tài khoản |

## 3. Lưu ý

- Kịch bản bám theo nhãn menu trong code (Tổng quan, Phòng trọ, Thành viên, Thu tiền → Chốt chỉ số / Phiếu thu / Công nợ, Cài đặt); tên nút cụ thể có thể lệch đôi chút, hãy chạy thử một lượt trước khi demo.
- Bước 5 dùng dịch vụ nhận dạng ảnh đồng hồ chỉ khi đã khai báo khóa dịch vụ trong `.env`; nếu chưa, nhập tay.
- Các bước ghi dữ liệu (duyệt, thu tiền, trả phòng) làm đổi số liệu báo cáo; chạy lại seed để quay về ban đầu.
