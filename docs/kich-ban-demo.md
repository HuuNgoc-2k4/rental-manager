# Kịch bản demo 5 phút

Một mạch xuyên suốt ở phòng **A303**: ký hợp đồng → chốt số bằng ảnh → phiếu thu tự lập → khách trả tiền. Sau đó xem công nợ và trả phòng. Dữ liệu đã có sẵn, chỉ bấm.

## Chuẩn bị

```bash
php artisan demo:reset
```

- Lệnh **xóa toàn bộ dữ liệu** của database trong `.env` rồi dựng lại dữ liệu demo, có hỏi lại trước khi chạy (`--force` để bỏ qua). Tài khoản nhận tiền đã cài được giữ nguyên. Chạy lại trước mỗi buổi demo.
- Mở sẵn và đăng nhập trước 3 cửa sổ, mật khẩu chung là `password`:

| Cửa sổ | Tài khoản | Trang mở sẵn |
| --- | --- | --- |
| Thường | `admin@gmail.com` | Tổng quan |
| Ẩn danh | `chuho2@gmail.com` (Kiều Anh Tuấn, chủ hộ A303) | Hợp đồng |
| Trình duyệt khác | `chuho1@gmail.com` (Nguyễn Văn An, chủ hộ A101) | Phiếu thu |

- Để sẵn ảnh công tơ `meter-reader/data/eval-real/vn3.jpg` trên máy trình chiếu. Quét thử một lần trước buổi demo rồi đóng lại, không lưu.

## Trình bày

### 1. Tổng quan và báo cáo (45 giây)
- **Tổng quan**: việc cần xử lý, tiến độ thu tiền trong kỳ.
- **Báo cáo**: 12/15 phòng đang thuê, doanh thu từng tháng. Chọn một **tháng** để xem riêng tháng đó.

### 2. Hợp đồng (1 phút)
Mở **Hợp đồng**, danh sách có đủ 3 trạng thái:

| Trạng thái | Phòng | Thao tác |
| --- | --- | --- |
| Chưa lập | A302, Tạ Đình Phong | Chỉ vào trạng thái, nói hệ thống tự điền hợp đồng từ hồ sơ |
| Bản nháp đã nhập đủ | **A303, Kiều Anh Tuấn** | Mở văn bản → **Gửi duyệt** |
| Đã duyệt | A101, Nguyễn Văn An | Nói văn bản đã khóa, tải được PDF và Word |

Sang cửa sổ ẩn danh, tải lại trang **Hợp đồng** → **Đồng ý hợp đồng**.

### 3. Chốt số bằng ảnh, phiếu thu tự lập (1 phút)
- Admin: **Thu tiền tháng → Chốt số & AI** → **Quét camera** → phòng A303, Điện → **Chọn ảnh** → `vn3.jpg`. Hệ thống đọc ra **9795**. Không đọc được thì nhập tay số này.
- Lưu. Phiếu thu của A303 tự lập ngay, không phải tính tay.

### 4. Khách xem và trả tiền (1 phút)
- Cửa sổ ẩn danh: **Phiếu thu** → mở phiếu vừa lập, có chi tiết điện nước và mã QR chuyển khoản.
- Admin: **Sổ phiếu thu** → mở phiếu A303 → ghi nhận tiền mặt, **Lưu khoản thu**. Phiếu chuyển sang đã thu.
- Chuyển khoản thật, chỉ **50.000 đ**: cửa sổ `chuho1` → mở phiếu tháng này của **A101** (đã trả gần đủ, còn thiếu 50.000) → quét mã QR bằng app ngân hàng rồi chuyển. Giữ nguyên trang, đợi vài giây: SePay tự gạch, phiếu tự chuyển sang đã thu đủ.
- Không tiện chuyển thì mở phiếu A201 ở cửa sổ admin, khoản này đã được SePay tự gạch sẵn.

### 5. Công nợ và trả phòng (1 phút)
- **Công nợ & Tất toán**: chỉ **A102** quá hạn, đúng một phiếu gần nhất. Hệ thống tự gửi nhắc.
- Phòng **B102** sắp hết hạn: Thao tác → **Trả phòng và tất toán** → **Tính lại đến ngày ...** → nhập hư hỏng `200000` → **Tất toán và trả phòng**. Cọc tự trừ phiếu cuối và hư hỏng, còn lại hoàn cho khách.
- Demo từ ngày 1 đến 10: chọn ngày trả là ngày cuối tháng trước. Từ ngày 6 đến 10 thì phiếu của A101 và B102 cũng vừa quá hạn.

### 6. Kết (15 giây)
Quay lại **Tổng quan**: tiền thu và số phòng trống đã thay đổi theo những gì vừa làm.

## Nếu được hỏi thêm

| Hỏi về | Mở |
| --- | --- |
| Lập hợp đồng từ đầu | A302 → **Lập hợp đồng** |
| Cho thuê phòng trống | A202 → **Cho thuê phòng** → chọn **Phùng Thu Trang** |
| Gia hạn | B102 → Thao tác → **Gia hạn hợp đồng** (trước khi làm mục 5) |
| Biên bản tất toán cũ | A202, khách cũ Vũ Đức Anh: trừ 300.000, hoàn phần còn lại |
| Nhắc nợ, tài khoản nhận tiền, phân quyền | **Cài đặt** |
| Quyền của người ở cùng | Đăng nhập `thanhvien1@gmail.com` (A101), chỉ được xem |
| Lịch sử điện nước, phiếu thu của khách | Đăng nhập `chuho1@gmail.com` (A101) |

## Lưu ý

- Làm đúng thứ tự 2 → 3 → 4: hợp đồng A303 chưa được duyệt thì phiếu thu không tự lập.
- Email `chuho...@gmail.com`, `thanhvien...@gmail.com` có thể là hộp thư thật của người khác, nên **bắt buộc để `MAIL_MAILER=log`**, kể cả trên VPS vì lịch nhắc nợ tự gửi lúc 08:00.
- Trên VPS cần chép riêng ảnh `vn3.jpg` và hai file trong `meter-reader/models/`, chúng không nằm trong git.
- Chuyển khoản thật phải demo trên VPS: SePay gửi webhook về domain, máy local không nhận được. Trên VPS cài sẵn đúng tài khoản nhận tiền đã liên kết SePay.
- SePay chế độ API: nếu lần demo trước đã chuyển khoản thật, sau khi reset giao dịch cũ có thể tự gạch vào phiếu mới trùng mã. Chế độ webhook không bị.
- Dữ liệu nằm ở `database/seeders/ReportDemoSeeder.php`, hàm `scenario()`.
