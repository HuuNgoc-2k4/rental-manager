# Quản lý nhà cho thuê, có đọc chỉ số điện nước từ ảnh

**Tên đề tài:** Xây dựng hệ thống quản lý nhà cho thuê tích hợp nhận dạng chỉ số điện nước từ ảnh chụp bằng mô hình YOLO

*Rental property management with YOLO-based utility meter reading*

| | |
|---|---|
| Nghiệp vụ chính | 8 module |
| Mô hình AI | YOLO tự huấn luyện, 2 tầng |
| Dữ liệu | Dataset công khai có nhãn + tự chụp bổ sung |
| Dùng được từ | Tuần 4 (chưa cần AI) |
| Thời lượng | 8 tuần / 1 người |

Nghiệp vụ bình thường, ai cũng hiểu ngay: phòng, khách thuê, hợp đồng, chốt số hàng tháng, phiếu thu, thu tiền, công nợ. Phần AI nằm đúng một chỗ — chụp ảnh đồng hồ điện nước, mô hình đọc dãy số rồi điền sẵn vào phiếu chốt.

---

## 1. Bối cảnh

Chủ nhà trọ ở Việt Nam vẫn đang làm việc này bằng sổ tay và Excel: cuối tháng đi từng phòng, ghi số đồng hồ vào giấy, về nhà nhập lại, trừ tay ra số tiêu thụ, cộng tiền phòng với tiền rác tiền xe, nhắn từng người. Sai một chữ số là tranh chấp với khách. Đề tài này số hoá đúng vòng đó, và bỏ bớt bước nhập lại bằng tay.

**Vì sao đề tài này vừa sức và vẫn đủ nặng:** phần nghiệp vụ có chu kỳ tính tiền, công nợ, thu từng phần, cọc và tất toán — đủ dày để chấm khối lượng chức năng. Phần AI là một mô hình tự huấn luyện, có tập dữ liệu công khai và có chỉ số đo được, đủ để viết một chương thực nghiệm tử tế.

---

## 2. Xương sống nghiệp vụ — vòng một tháng

Toàn bộ hệ thống chạy quanh vòng này. Làm xong vòng này là đã có sản phẩm dùng được, phần còn lại là bổ trợ.

```
Hợp đồng  →  Chốt chỉ số  →  Phiếu thu kỳ  →  Thu tiền  →  Công nợ
(đầu kỳ)     (cuối tháng)     (tự sinh)      (thu dần)    (theo dõi)
```

| Bước | Nội dung |
|---|---|
| **Hợp đồng** — đầu kỳ | Giá thuê, đơn giá điện nước, phí cố định, cọc |
| **Chốt chỉ số** — cuối tháng | Số điện, số nước từng phòng |
| **Phiếu thu kỳ** — tự sinh | Tiền phòng + điện + nước + phí + phát sinh |
| **Phiếu thu** — thu dần | Thu từng phần, còn nợ bao nhiêu |
| **Công nợ** — theo dõi | Quá hạn, nhắc tự động |

---

## 3. Khối lượng chức năng — tám module

### 01. Nhà & phòng
Nhiều khu trọ, mỗi khu nhiều phòng: giá thuê mặc định, diện tích, loại phòng, checklist nội thất kèm hiện trạng từng món (tốt / cũ / hỏng), trạng thái trống / đã thuê / đang sửa. Không chia tầng (số phòng đã thể hiện tầng) và không giới hạn số người ở. Sơ đồ phòng nhìn một phát thấy phòng nào trống.

**Đã làm — menu "Phòng trọ"** (admin). Menu admin chỉ còn 2 mục nghiệp vụ: **Phòng trọ** và **Thành viên** (cộng Tổng quan, Người dùng).

| Trang | Route | Nội dung |
|---|---|---|
| Danh sách phòng | `manage.rooms.index` | Mọi phòng, gom theo khu, mỗi phòng một dòng (không chia tầng); lọc trạng thái và lọc khu (phía client). Cột: phòng, loại phòng, diện tích, trạng thái, người thuê, số người ở (chỉ hiện khi có hợp đồng), tình trạng văn bản HĐ, nội thất (số món + số món hỏng), giá niêm yết. Thêm / sửa / xóa khu và thêm phòng cũng ở đây (không còn trang khu riêng). |
| Chi tiết phòng | `manage.rooms.show` | Đầu trang: 4 ô số liệu (công nợ, giá thuê, người ở, hạn hợp đồng, phòng trống thì giá niêm yết, diện tích, loại phòng, nội thất) và các cảnh báo cần xử lý (chưa lập HĐ, HĐ chờ duyệt hoặc bị yêu cầu sửa, người ở chờ duyệt, HĐ sắp hết hạn trong 30 ngày, thiếu phiếu thu kỳ trước). Cột chính: biểu đồ cột chồng chi phí 6 kỳ gần nhất (`InvoiceService::getTrend`), phiếu thu, điện nước (chỉ số mới nhất, biểu đồ tiêu thụ, thay đồng hồ). Cột phụ: người ở (thêm, cấp TK, rời đi), hợp đồng (lập / xem / sửa / tải PDF-Word), thông tin phòng và nội thất, thao tác (sửa phòng, đổi phòng, trả phòng, xóa). Phòng trống thì có "Cho thuê phòng". |

Khối **Thông tin phòng** (`partials/room-info`) dùng chung cho admin và cổng hộ thuê. Giá thuê, cọc, đơn giá điện nước, dịch vụ chỉ có trên văn bản hợp đồng (phòng chỉ có `base_rent`), nên: có văn bản người xem được thấy → lấy theo văn bản; chưa có → giá niêm yết. Người thuê không có danh sách phòng: "Phòng của tôi" chỉ hiện phòng suy ra từ tài khoản đăng nhập.

### 02. Khách thuê
Thông tin liên hệ, giấy tờ, người ở cùng, lịch sử từng thuê phòng nào. Một khách có thể thuê lại nhiều lần.

**Đã làm — menu "Thành viên"** (`manage.tenants.*`, tên route giữ nguyên). Mỗi người hiện vai trò suy từ chỗ ở hiện tại (`contract_tenants` chưa rời): Chủ hộ / Thành viên / Chờ duyệt vào phòng / Chưa ở phòng nào — không lấy `users.role` vì người chưa có tài khoản vẫn có vai trò. Kèm phòng đang ở (link sang chi tiết phòng), liên hệ, CCCD che, trạng thái khai báo, tài khoản. Việc chờ duyệt (người ở cùng do chủ hộ đề xuất, khai báo thông tin) hiện ở đầu trang này; badge số việc chờ gắn vào mục menu Thành viên.

### 03. Hợp đồng thuê
Ngày bắt đầu / kết thúc, tiền cọc, giá thuê chốt riêng cho hợp đồng này, đơn giá điện nước, danh sách phí cố định (rác, xe, internet), chu kỳ thanh toán. Gia hạn, kết thúc sớm, đổi phòng. In hợp đồng ra PDF.

**Đã làm — văn bản hợp đồng** (bảng `contract_documents`, 1 văn bản / hợp đồng):

| Bước | Ai | Nội dung |
|---|---|---|
| Lập | Admin | Bấm "Lập hợp đồng" ở chi tiết phòng (không còn trang danh sách hợp đồng riêng; tình trạng HĐ hiện trên dòng phòng). Tự điền Bên B = chủ hộ, người ở cùng = thành viên đã duyệt và đang ở, phòng + giá thuê từ phòng, cọc = 1 tháng tiền thuê. Bên A, đơn giá điện nước, phí cố định, hạn thanh toán lấy lại từ văn bản gần nhất (văn bản đầu tiên dùng mặc định trong `ContractDocumentService`). |
| Sửa | Admin | Sửa tại chỗ ngay trên trang xem hợp đồng (không còn trang sửa riêng). Mặc định chỉ đọc, bấm **Sửa nội dung** (`?edit=1`) mới bật chế độ sửa, có nút Hủy, để tránh sửa nhầm: cùng template `contracts/document` với `editable = true`, chỗ điền là vùng gõ nền tím, ngày chọn bằng ô ngày, bảng người ở cùng và phí dịch vụ thêm / xóa dòng ngay trong bảng. Văn bản chưa duyệt **tự cập nhật theo hồ sơ** mỗi lần mở (`ContractDocumentService::syncWithProfile`, mốc lưu ở `contract_documents.profile_snapshot`): chỉ chỗ nào hồ sơ vừa đổi (Bên B, người ở cùng, địa chỉ, số phòng, diện tích, số người, nội thất) mới ghi đè, chỗ admin đã sửa tay mà hồ sơ không đổi được giữ nguyên, giá và điều khoản không đụng tới. Mỗi lần sửa hoặc tự cập nhật đưa văn bản về **nháp**. Đã duyệt thì chỉ đọc. |
| Duyệt | Chủ hộ | Thấy văn bản từ khi được gửi (chờ duyệt). Đồng ý → **đã duyệt**, khóa sửa; hoặc yêu cầu sửa kèm lý do → admin sửa và gửi lại. Duyệt kèm phiên bản (`updated_at`) đã xem: admin sửa trong lúc đó thì bị chặn. |
| In / xem | Admin / thành viên | Chỉ bản đã duyệt mới tải PDF (mPDF, font FreeSerif) và Word (HTML đuôi `.doc`, cùng template `contracts/document`). Thành viên chỉ xem bản đã duyệt. |

**Đã làm — gia hạn và đổi phòng** (nút ở thẻ "Hộ đang thuê" của chi tiết phòng, chỉ admin):

- **Gia hạn** (`manage.contracts.extend`): hợp đồng đang hiệu lực có ngày hết hạn; ngày mới phải sau ngày cũ và sau hôm nay. Đổi `contracts.end_date` và `end_date` trên văn bản hợp đồng (kể cả bản đã duyệt, trạng thái giữ nguyên) để bản in khớp. Hợp đồng không thời hạn không cần gia hạn. Khóa chống trùng của nhắc "sắp hết hạn" có kèm ngày hết hạn nên sau khi gia hạn hợp đồng được nhắc lại ở hạn mới.
- **Đổi phòng** (`manage.contracts.transfer`): chọn phòng trống + ngày chuyển (không trước ngày vào ở, không ở tương lai). Hợp đồng cũ **kết thúc** vào ngày chuyển, phòng cũ về Trống; lập **hợp đồng mới** ở phòng mới (`previous_contract_id` trỏ về hợp đồng cũ, giữ ngày hết hạn) với cùng chủ hộ + người ở cùng. Tách hai hợp đồng để phiếu thu, chỉ số điện nước và tiền theo ngày ở của mỗi phòng tính đúng; công nợ và cọc của hợp đồng cũ giữ nguyên để tất toán riêng. Hợp đồng mới chưa có văn bản: admin lập ở trang phòng mới trước khi lập phiếu thu. Tài khoản của hộ không bị đổi.

Văn bản là **bản chụp**: đổi hồ sơ khách hay giá phòng về sau không đổi văn bản đã lập. Không xóa văn bản; sai thì sửa (khi chưa duyệt). Đơn giá điện nước, phí cố định trên văn bản đã duyệt là nguồn tính phiếu thu kỳ (module 05).

### 04. Chốt chỉ số
Mỗi kỳ, mỗi phòng: chỉ số điện và nước đầu kỳ / cuối kỳ, tiêu thụ tự tính. Kèm ảnh đồng hồ làm bằng chứng.

Khai báo **số chữ số của từng đồng hồ** ngay khi setup phòng (mấy chữ số nguyên, mấy chữ số thập phân — đồng hồ nước cơ thường 5 số đen + vài số đỏ, **chỉ khai số đen, số lẻ để 0** vì model bỏ qua số đỏ và tiền nước tính theo m³ chẵn). Đây là chốt chặn quan trọng nhất: mô hình đọc ra số chữ số không khớp khai báo thì chặn ngay, và thế là diệt được nhóm lỗi lệch bậc 10× / 100×.

**Đã làm — menu "Chốt chỉ số"** (`manage.meter-readings.index`, tab "Chốt số" ở thanh dưới mobile):

- Bảng theo kỳ tháng (mặc định tháng trước nếu hôm nay ≤ ngày 10): đầu trang có thanh tiến độ "đã chốt x/y đồng hồ" và nút sang lập phiếu thu khi đủ. Có lọc Tất cả / Chưa chốt / Đã chốt, tìm theo phòng hoặc người thuê, lọc theo khu. Mỗi phòng có hợp đồng chạm vào kỳ (đang thuê hoặc vừa trả phòng trong kỳ) một thẻ, mỗi đồng hồ một ô nhập, nút camera chụp ảnh bằng chứng, tiêu thụ hiện ngay khi gõ kèm cảnh báo khi âm hoặc cao / thấp bất thường so với trung bình 3 kỳ gần nhất (ngưỡng như service nhận dạng ảnh). Enter nhảy sang ô kế tiếp.
- **Lưu cả kỳ một lần** (`POST manage.meter-readings.store`): thanh lưu dính đáy hiện khi có ô đã sửa, trang chỉ gửi những dòng đã đổi. Mỗi đồng hồ một transaction: dòng nào vi phạm chốt chặn thì báo lỗi ngay dưới dòng đó (giữ lại số đã nhập), các dòng hợp lệ vẫn được lưu. Đồng hồ bị khóa (có kỳ sau hoặc phòng đã lập phiếu thu) hiện kèm lý do.
- Bảng `meter_readings`: một dòng / đồng hồ / kỳ (`unique(room_meter_id, period)`), lưu bản chụp `previous_reading`, `reading`, `consumption`, `image_path`.
- Chốt chặn: chỉ số không nhỏ hơn kỳ trước (kỳ đầu so với `initial_reading`), không vượt số chữ số nguyên / thập phân đã khai báo, không chốt kỳ tương lai, chỉ nhập / sửa được **kỳ mới nhất** của đồng hồ (để bản chụp kỳ trước của kỳ sau không lệch). So sánh bằng số nguyên phần nghìn, không dùng float.
- Thay đồng hồ giữa kỳ: form "Thay đồng hồ" bắt buộc nhập chỉ số cuối của đồng hồ cũ, lưu như chỉ số của tháng thay; tiêu thụ của kỳ = tổng đoạn đồng hồ cũ + đoạn đồng hồ mới. Đồng hồ cũ vẫn hiện trong bảng chốt số của tháng thay.
- Ảnh lưu ở disk private, chỉ admin xem qua `manage.meter-readings.image`.

### 05. Phiếu thu kỳ
Sinh tự động từ hợp đồng + chỉ số: tiền phòng, điện, nước, phí cố định, phát sinh, giảm trừ. Tính theo ngày cho tháng ở lẻ (vào giữa tháng, trả phòng giữa tháng). Xuất PDF, xuất Excel cả khu.

**Đã làm — menu "Phiếu thu"** (`manage.invoices.*`; thẻ "Phiếu thu" ở chi tiết phòng):

- Bảng `invoices` (gắn `contract_id`, kèm `room_id` để lọc) + `invoice_items` (từng dòng: loại, diễn giải, số lượng, đơn giá, thành tiền; đơn giá có thể âm = giảm trừ). Phiếu thu không bao giờ bị xóa, lập sai thì **hủy** (giữ để đối soát) rồi lập lại.
- Quy ước kỳ: kỳ M = tiền phòng M + điện nước M (theo chỉ số chốt kỳ M, đồng hồ thay giữa kỳ cộng hai đoạn) + phí cố định; **hạn thu là ngày `payment_day` của tháng M+1**; hợp đồng đã trả phòng thì hạn thu là ngày trả phòng. Chỉ lập được từ văn bản hợp đồng **đã duyệt** và khi đã chốt đủ chỉ số của kỳ.
- Tháng ở lẻ: tiền phòng = tiền thuê × số ngày thực ở / số ngày của tháng, làm tròn đồng; điện nước theo tiêu thụ thực; phí cố định tính đủ (phí theo "người" nhân số người ở, phí khác nhân 1 — sửa số lượng ở bản nháp, ví dụ nhiều xe).
- Vòng đời: **Nháp** (sửa tự do: số lượng, đơn giá, thêm dòng phát sinh / giảm trừ, hạn thu, ghi chú; "Tính lại từ chỉ số" giữ dòng thêm tay) → **Chốt** (khóa phiếu thu và khóa chỉ số kỳ đó) → **Đã thu đủ**; hủy được khi chưa có tiền thu.
- Lập một hợp đồng (thẻ ở chi tiết phòng) hoặc **hàng loạt cả kỳ** (trang Phiếu thu): phòng thiếu văn bản đã duyệt / thiếu chỉ số được bỏ qua và liệt kê lý do. Lập trùng bị chặn (khóa dòng hợp đồng).
- Xuất **PDF** từng phiếu thu (mPDF) và **Excel** cả kỳ / cả khu (file CSV UTF-8 có BOM, Excel mở trực tiếp — không thêm thư viện).
- **Phiếu thu, không phải hóa đơn doanh nghiệp**: sản phẩm cho cá nhân / hộ kinh doanh nên mỗi phòng mỗi kỳ chỉ có **một phiếu thu gộp** mọi khoản (tiền phòng, điện, nước, phí dịch vụ, phát sinh) kèm tổng tiền và **mã QR thanh toán**; PDF gọn một trang, không bảng STT / đơn giá kiểu kế toán. Chuyển cho khách qua file PDF hoặc cổng "Phiếu thu của tôi".
- **Tài khoản nhận tiền** (Cài đặt, tab Nhận tiền, bảng `payment_accounts`): chọn ngân hàng hoặc ví điện tử (MoMo, ZaloPay) + số tài khoản / SĐT + tên chủ tài khoản. Cả hệ thống chỉ có **một tài khoản nhận tiền** dùng chung cho mọi khu; chưa cài thì phiếu thu không có QR (admin thấy lời nhắc cài đặt). Danh sách ngân hàng + mã BIN ở `config/vietqr.php`.
- **QR VietQR (NAPAS 247)** sinh cục bộ, không gọi dịch vụ ngoài và không thêm thư viện (`PaymentQrService` dựng chuỗi EMVCo + CRC16, `QrEncoder` tự mã hóa QR): số tiền là **số còn phải thu**, nội dung chuyển khoản là mã phiếu + tên phòng không dấu (≤ 25 ký tự) để đối chiếu sao kê. QR chỉ hiện khi phiếu đã chốt và còn nợ; ở trang chi tiết (admin và hộ thuê, có nút sao chép số tài khoản / số tiền / nội dung) và trong PDF. Tiền mặt thì admin ghi nhận ở phiếu thu, chuyển khoản được gạch tự động qua SePay.
- **Đối soát SePay** (`SepayService`), khớp theo mã phiếu trong nội dung chuyển khoản, chống ghi trùng bằng `payments.external_ref`:
  - Có `SEPAY_WEBHOOK_SECRET` (máy chủ có domain): SePay đẩy giao dịch về `POST /webhooks/sepay` (chứng thực kiểu API Key), cron ngừng kéo và **không hiện nút xác nhận chuyển khoản** (phiếu tự cập nhật khi tiền về, trang phiếu thu của khách hỏi lại mỗi 2 giây và tự tải lại nên không cần F5). Lỗi kỹ thuật trả 500 để SePay gửi lại; giao dịch không khớp trả 200 và ghi cảnh báo vào log để đối chiếu tay.
  - Chỉ có `SEPAY_API_TOKEN`: cron `sepay:sync` kéo giao dịch mỗi 2 phút, phiếu thu có nút "Tôi đã chuyển khoản" để kiểm tra ngay. Có cả hai thì chạy như webhook, không dùng API. Trang Cài đặt, tab Nhận tiền ghi rõ đang ở chế độ nào.

### 06. Thu tiền & công nợ
Phiếu thu từng phần, số dư còn nợ, lịch sử thanh toán. Tất toán khi trả phòng: trừ nợ và hư hỏng vào cọc, trả lại phần còn. Bảng công nợ quá hạn theo số ngày.

**Đã làm — thu tiền, công nợ, tất toán, cổng hộ thuê** (`manage.invoices.payments.*`, `manage.debts.index`, `manage.contracts.settlement.*`, `member.invoices.*`):

- Bảng `payments` (biên lai `PT000001`, thu từng phần, hình thức tiền mặt / chuyển khoản / trừ cọc) + `deposit_settlements`. Chỉ thu được phiếu thu đã chốt; thu vượt số còn nợ bị chặn; đủ tiền thì phiếu thu thành **Đã thu đủ**. Biên lai **không xóa**: hủy bằng cờ `voided_at` + lý do, phiếu thu tự mở lại. Xuất biên lai PDF.
- Trang **Công nợ**: tổng nợ, nợ quá hạn, tuổi nợ (chưa đến hạn / 1-30 / 31-60 / trên 60 ngày), theo hợp đồng và lọc theo khu. Danh sách phòng gắn badge `Nợ {n}n`, chi tiết phòng có banner nợ.
- **Trả phòng = tất toán** (`manage.contracts.settlement.*`, đường duy nhất để kết thúc hợp đồng khi khách trả phòng): chọn ngày trả → chốt điện nước, lập phiếu kỳ cuối tính đến ngày trả → xác nhận thì tất toán và kết thúc hợp đồng trong cùng một transaction. Bị chặn nếu phiếu kỳ cuối chưa tính đến ngày trả, còn phiếu nháp hoặc có phiếu của kỳ sau ngày trả. Hợp đồng chưa có văn bản duyệt thì không cần phiếu kỳ cuối. Khách đổi ý ở lại thì bấm "Tính lại" ở phiếu thu để về đủ tháng.
- **Tất toán** (một lần / hợp đồng): tiền cọc lấy từ văn bản hợp đồng đã duyệt → trừ nợ (phiếu thu cũ nhất trước, sinh biên lai hình thức "trừ cọc") → trừ tiền hư hỏng → hoàn phần còn. Cọc không đủ thì ghi nhận **phần thiếu**, phiếu thu vẫn còn nợ. Tùy chọn khóa tài khoản cả hộ (bỏ qua người đang ở phòng khác). Hư hỏng vượt quá cọc được cộng thành dòng phát sinh "Hư hỏng vượt tiền cọc" ở phiếu thu kỳ trả phòng (chưa có phiếu thì lập phiếu riêng), nên vào Công nợ, có QR và thu như nợ thường. Riêng hợp đồng cũ khi **đổi phòng** vẫn tất toán sau.
- Cổng hộ thuê: "Phiếu thu của tôi" + thẻ công nợ ở Phòng của tôi, chỉ đọc, chỉ phiếu thu đã chốt của hợp đồng mình đang ở (hoặc đã rời cùng ngày hợp đồng kết thúc); phiếu thu người khác / bản nháp trả 404.
- Giả định: cọc coi như đã thu đủ theo văn bản hợp đồng (chưa có sổ thu cọc).

**Hướng gắn công nợ vào chi tiết phòng (giai đoạn sau):**
- Phiếu thu gắn `contract_id` (không gắn `room_id`): đổi hộ thì công nợ đi theo hộ cũ, phòng sạch nợ cho hộ mới; trả phòng xong hộ vẫn đăng nhập xem nợ (trừ khi admin chọn khóa tài khoản lúc tất toán).
- Nguồn số liệu: đơn giá điện nước + phí cố định lấy từ văn bản hợp đồng **đã duyệt** (`contract_documents`), tiêu thụ lấy từ chốt chỉ số theo `room_meters` (đồng hồ thay giữa kỳ thì cộng 2 đoạn). Chưa có văn bản đã duyệt thì chưa sinh phiếu thu.
- Chỗ chèn: trang `manage/rooms/show` có sẵn vị trí (comment "Công nợ") giữa Đồng hồ và Thao tác khác → thêm partial thẻ công nợ của hợp đồng đang hiệu lực (tổng nợ, phiếu thu chưa thu, nút ghi nhận thanh toán). Ô phòng ở danh sách thêm chấm báo nợ quá hạn. Cổng hộ thuê thay khối "Sắp ra mắt" ở "Phòng của tôi" bằng cùng partial, ẩn nút thao tác.
- Query công nợ đặt ở repository riêng (invoice / payment), nạp kèm khi `RoomRepository::loadDetail`; danh sách phòng chỉ cần một `withSum` số nợ để tránh N+1.

### 07. Nhắc tự động
Cron chạy hàng ngày: tới ngày thu thì gửi thông báo tiền phòng, quá hạn thì nhắc lại, hợp đồng gần hết hạn thì báo trước. Gửi qua Telegram hoặc email, có log để biết ai đã được nhắc.

**Đã làm — menu "Nhắc tự động"** (`manage.reminders.*`, lệnh `php artisan reminders:send`):

- Lịch chạy **8h sáng giờ Việt Nam** hằng ngày (`routes/console.php`, `->timezone('Asia/Ho_Chi_Minh')`; app timezone là UTC nên "hôm nay" cũng tính theo giờ VN). VPS cần cron `* * * * * php artisan schedule:run` — `deploy.sh` tự cài dòng cron này nếu chưa có (chạy lại không nhân đôi).
- Gửi cho chủ hộ qua **email** (email của khách, không có thì email tài khoản) và **Telegram** (khi khách có `tenants.telegram_chat_id` và `.env` có `TELEGRAM_BOT_TOKEN`), gửi đồng bộ (không cần queue worker). Nhắc phiếu thu kèm hướng dẫn chuyển khoản (tài khoản nhận tiền + nội dung) và **file PDF phiếu thu có mã QR** (đính kèm email, gửi dạng tài liệu trên Telegram). Mỗi kênh một dòng nhật ký; một kênh gửi được là nhắc coi như đã gửi. Loại nhắc: phiếu thu sắp đến hạn (còn ≤ 3 ngày, 1 lần), phiếu thu quá hạn (nhắc lại mỗi 7 ngày đến khi thu đủ), hợp đồng sắp hết hạn (mốc 30 và 7 ngày, mỗi mốc 1 lần).
- Bảng `reminders` là nhật ký và là khóa chống trùng (`dedupe_key` + người nhận, chỉ dòng `sent` chặn gửi lại; gửi lỗi thì lần quét sau thử lại). Trang nhật ký có lọc loại / kết quả và nút "Quét & gửi ngay" (an toàn khi bấm nhiều lần).
- Chủ hộ không có kênh nào (chưa có email, chưa có chat ID hoặc chưa cài bot token) thì bỏ qua (chỉ báo số lượng, không ghi nhật ký). Chat ID nhập ở hồ sơ Thành viên (khách nhắn /start cho bot, lấy ID qua @userinfobot); chưa tự liên kết bot với khách. Chưa làm SMS.

### 08. Báo cáo & phân quyền
Doanh thu theo tháng và theo khu, tỉ lệ lấp phòng, tiêu thụ điện nước theo phòng, công nợ. Ba vai trò: chủ nhà thấy tất cả, người quản lý chỉ khu mình, khách thuê chỉ xem hoá đơn của mình.

---

**Đã làm — menu "Báo cáo"** (`manage.reports.*`; thẻ "Thực thu tháng này" và "Còn phải thu" ở Tổng quan):

- Bộ lọc khu / tháng / năm (giá trị sai tự về mặc định). Mặc định "Cả năm", khi đó kỳ điện nước chọn riêng. Chọn một tháng thì thẻ thực thu, biến động, cơ cấu nguồn thu, bảng so sánh khu, điện nước và file CSV theo tháng đó, hai biểu đồ 12 tháng giữ nguyên và tô đậm tháng đang chọn. Tỉ lệ thu hồi của một tháng tính trên chính phiếu kỳ đó. Lấp đầy, tiền cọc, nợ luôn là số hiện tại. Doanh thu 12 tháng: **phải thu theo kỳ phiếu thu** (không tính nháp, đã hủy) và **thực thu theo ngày thu** (bỏ biên lai đã hủy và phần trừ cọc) — hai số lệch nhau là bình thường vì kỳ M thu vào tháng M+1. Tỉ lệ lấp đầy hiện tại (tổng và theo khu), tiêu thụ điện / nước theo phòng của kỳ, đường dẫn sang bảng công nợ theo tuổi nợ. Biểu đồ bằng thanh CSS, không thêm thư viện. Xuất doanh thu theo tháng ra CSV.
- **Phân quyền giữ 3 vai trò** (admin / chủ hộ / thành viên): admin quản lý toàn bộ; chủ hộ và thành viên chỉ vào cổng hộ thuê, xem phiếu thu đã chốt của hộ mình; mọi route `manage.*` (kể cả công nợ, nhắc, báo cáo) trả 403 cho họ. Không có vai trò quản lý theo khu.

## 4. Phần AI — mô hình YOLO tự huấn luyện, hai tầng

Đây là chỗ duy nhất có AI, và nó giải quyết đúng bước tốn công nhất của chủ nhà: đi ghi số rồi về nhập lại. Với 30 phòng là 60 lần nhập tay mỗi tháng, mỗi lần đều có thể sai.

### 4.1 Kiến trúc hai tầng

Đây là kiến trúc chuẩn của bài toán đọc đồng hồ tự động (automatic meter reading), và cũng là kiến trúc các bài báo về UFPR-AMR dùng làm baseline:

```
Ảnh chụp cả mặt đồng hồ
        │
        ▼
┌───────────────────────────────┐
│ Tầng 1 — YOLO detect          │   1 lớp: "counter"
│ Khoanh vùng ô số trên đồng hồ │   → cắt (crop) vùng đó ra
└───────────────────────────────┘
        │
        ▼
┌───────────────────────────────┐
│ Tầng 2 — YOLO detect          │   10 lớp: chữ số 0–9
│ Phát hiện + phân loại từng    │   → sắp xếp box theo trục x
│ chữ số trong vùng đã cắt      │   → ghép thành chuỗi số
└───────────────────────────────┘
        │
        ▼
  Chuỗi số + độ tin cậy từng chữ số
```

Tách hai tầng, không làm một tầng, vì hai lý do: chữ số trên ảnh gốc quá nhỏ để YOLO bắt tốt, và cắt vùng ra trước giúp tầng 2 chạy trên ảnh đã chuẩn hoá kích thước, nhanh và chính xác hơn hẳn.

**Phương án dự phòng cho tầng 2** nếu không gom đủ nhãn vị trí từng chữ số: đồng hồ kiểu bánh xe chữ có số chữ số cố định và bố cục đều, nên có thể cắt vùng crop thành N ô bằng nhau rồi phân loại từng ô bằng một CNN nhỏ. Kém linh hoạt hơn nhưng cực rẻ và chạy tốt với loại đồng hồ này.

### 4.2 Luồng nghiệp vụ

1. Người quản lý mở trang chốt số trên điện thoại. **Chọn phòng trước**, màn hình hiện luôn chỉ số kỳ trước để đối chiếu, rồi mới bấm chụp.
2. Ảnh gửi lên server → gọi service nhận dạng → trả về chuỗi số kèm độ tin cậy từng chữ số.
3. Số được **điền sẵn** vào ô nhập, không tự lưu — người vẫn là người xác nhận.
4. Hệ thống **từ chối đọc** khi rơi vào một trong các trường hợp ở mục 4.3, và nói thẳng "không đọc được, chụp lại". Tuyệt đối không đoán.
5. Kiểm tra hợp lý ngay tại đó: số mới ≥ số cũ (có xử lý đồng hồ quay vòng); tiêu thụ nằm trong khoảng hợp lý theo 3–6 kỳ trước của chính phòng đó; tiêu thụ = 0 mà phòng có người thì chặn.
6. Ảnh được lưu kèm phiếu chốt số. Khách thuê thắc mắc thì mở ảnh ra đối chiếu.

### 4.3 Cơ chế từ chối — phần kỹ thuật đáng giá nhất

Đây là chỗ dùng YOLO hơn hẳn gọi mô hình ngôn ngữ thị giác: **độ tin cậy của YOLO là điểm phát hiện thật, đo được và hiệu chỉnh được**, không phải con số mô hình tự khai. Nhờ vậy bốn luật dưới đây đều là logic tường minh:

- Tầng 1 không tìm thấy vùng ô số, hoặc tìm ra nhiều vùng → từ chối.
- Số chữ số phát hiện được **không khớp số chữ số đã khai báo** cho đồng hồ đó → từ chối. Luật này chặn nhóm lỗi nguy hiểm nhất là lệch bậc.
- Có bất kỳ chữ số nào độ tin cậy dưới ngưỡng → từ chối cả chuỗi.
- Các box chữ số không thẳng hàng hoặc chồng lấn bất thường → từ chối (thường là chụp chéo, hoặc đồng hồ đang chuyển số).

> **Điểm cốt lõi khi bảo vệ:** giá trị thật của tính năng không nằm ở chỗ "mô hình đọc được số", mà ở chỗ nó **biết khi nào mình không đọc được**. Một hệ thống đọc sai âm thầm rồi xuất hoá đơn sai còn tệ hơn nhập tay. Ngưỡng từ chối là thứ phải chọn bằng số liệu, không phải chọn bằng cảm tính — xem mục 7.

**Đã làm — service nhận dạng và nối vào trang Chốt chỉ số** (thư mục `meter-reader/`, `MeterRecognitionService`, `POST manage/meter-readings/meters/{meter}/recognize`):

- Service Python (FastAPI + `onnxruntime`, không cần torch / ultralytics khi chạy): `POST /read-meter` nhận ảnh, chạy hai model ONNX (`models/counter.onnx`, `models/digits.onnx`), trả `reading`, từng chữ số kèm độ tin cậy và box, `reject_reason`. Chưa có model thì trả 503 `model_not_ready`, không đoán. Service tự từ chối các lỗi hình học: không thấy ô số, nhiều ô số, chữ số lệch hàng, chữ số chồng nhau (ngưỡng khởi điểm ở `app/pipeline.py`, chỉnh theo tập đánh giá).
- Laravel áp luật nghiệp vụ: số chữ số đọc được phải bằng `integer_digits + decimal_digits` của đồng hồ, mọi chữ số phải đạt `METER_READER_MIN_CONFIDENCE` (mặc định 0.6, chọn theo đường cong ngưỡng). Qua hết thì mới điền sẵn vào ô nhập, kèm **cảnh báo** (không chặn): nhỏ hơn kỳ trước, tiêu thụ 0 mà phòng có người ở, cao gấp đôi hoặc thấp dưới nửa so với 3-6 kỳ trước. Đồ án gốc ghi "chặn" khi tiêu thụ 0, hiện chỉ cảnh báo để không khoá nhầm phòng vắng chủ.
- `meter_readings.suggested_reading` lưu số mô hình đọc, chỉ để đối chiếu với `reading`. Cột này do trình duyệt gửi lên, chỉ phục vụ thống kê sai sót, không tham gia tính tiền.
- Bật bằng `METER_READER_URL` trong `.env` (để trống thì ẩn tính năng, nhập tay như cũ). Ảnh chụp xong tự gửi đi đọc, số điền sẵn và người dùng vẫn bấm Lưu. Ảnh để đọc chỉ nhận JPG / PNG / WEBP.
- Chưa làm: `docker-compose` (chỉ có `meter-reader/Dockerfile`), gọi qua queue, đối chứng với API thương mại. Kết quả đo trên model đã train: `docs/du-lieu-huan-luyen.md` mục 4.1.

**Đã làm: quét trực tiếp bằng camera** (`partials/camera-scanner`, `public/js/pages/meter-camera.js`, `meter-vision.js`):

- Nút "Quét camera" trên trang Thu tiền tháng, và nút máy ảnh ở từng ô (khi trình duyệt cho dùng camera), mở màn hình quét toàn màn hình: chọn phòng (sau tên phòng là ✓ đã chốt hoặc ✗ chưa chốt loại đồng hồ đang quét), Điện/Nước, xem kỳ trước và tiêu thụ, xác nhận ngay trên màn hình camera. Không mở được camera thì nút máy ảnh vẫn chụp ảnh như cũ.
- Lấy khung hình liên tục (cạnh dài tối đa 1280 px, khớp cỡ ảnh lúc train vì tầng chữ số cắt từ khung này), luôn chỉ một lượt nhận diện đang chạy. Box ô số và từng chữ số vẽ đè lên video. Hai khung liên tiếp ra cùng một số hợp lệ thì tự dừng, giữ ảnh và điền số. Nút "Chụp khung này để nhập tay" cho trường hợp model không đọc được. Nút "Chọn ảnh" đọc từ ảnh có sẵn (máy không có camera, bị từ chối quyền, hoặc demo bằng ảnh mẫu trên máy tính).
- Hai nơi chạy nhận diện, chọn ngay trên màn hình quét (nhớ lựa chọn trong trình duyệt):
  - **Máy chủ**: gửi khung JPEG lên `recognize` như cũ, cần `METER_READER_URL`.
  - **Trên máy**: trình duyệt tải `counter.onnx` / `digits.onnx` qua `GET manage/meter-readings/models/{stage}` (chỉ admin, chỉ hai tên này, cache 7 ngày), chạy bằng onnxruntime-web 1.31.1 (WASM 1 luồng, tự host ở `public/vendor/onnxruntime-web/`), rồi gửi kết quả thô lên `POST manage/meter-readings/meters/{meter}/interpret`. Bật khi có đủ hai file trong `METER_READER_MODEL_DIR` (mặc định `meter-reader/models`).
  - Cả hai chế độ trả cùng định dạng `/read-meter`, nên luật từ chối, cảnh báo hợp lý và lời nhắn chỉ nằm ở `MeterRecognitionService::interpret` bên Laravel. `meter-vision.js` là bản port 1-1 của `app/yolo.py` + `app/pipeline.py`, sửa hằng số ở một bên thì sửa cả bên kia (đã so khớp với Python trên 47 ảnh).
- "Đúng, lưu & tiếp" dùng lại hàm lưu của bảng chốt số: ảnh khung hình thành ảnh bằng chứng, số model đọc vào `suggested_reading`, phiếu thu cập nhật như nhập tay. Lưu xong tự sang đồng hồ kế tiếp còn trống.
- Camera trực tiếp chỉ chạy trên HTTPS hoặc `localhost` (giới hạn của trình duyệt), cả hai chế độ đều vậy. Demo bằng điện thoại phải mở qua tên miền có TLS.

### 4.4 Ràng buộc ở tầng dữ liệu

Mô hình **không bao giờ ghi thẳng vào giá trị dùng để tính tiền**. Bảng chốt số có hai cột:

| Cột | Nguồn |
|---|---|
| `suggested_reading` | mô hình đọc ra |
| `reading` | người xác nhận — **chỉ cột này đi vào hoá đơn** |

Đây là quyết định ở tầng schema chứ không phải tầng giao diện, nên không có đường nào để mô hình tự đẩy số vào tiền. Phụ phẩm hay: so hai cột trên dữ liệu đang chạy thật cho bạn số liệu sai sót ngoài thực địa, tốt hơn cả bộ test.

---

## 5. Dữ liệu huấn luyện & đánh giá

Không tự gán nhãn từ đầu — đã có dataset công khai có nhãn sẵn, tiết kiệm được nguyên vài tuần.

| Bộ | Loại | Số ảnh | Nhãn có sẵn | Dùng cho |
|---|---|---|---|---|
| **WMR (Giang Nam)** | Nước, bánh xe chữ | 50.000+ (2,62 GB) | mask vùng số, giá trị đọc 5–6 chữ số, **nhãn điều kiện khó** (mờ / loá / bị che) | Tầng 1 + đánh giá đầu-cuối |
| **UFPR-AMR** | Điện | 2.000 | vùng ô số, giá trị, **vị trí từng chữ số**, chia sẵn train/val/test | Tầng 2 |
| Water Meters (Yandex.Toloka) | Nước | 1.244 | mask + reading | Bổ sung tầng 1 |
| Roboflow Universe (nhiều bộ) | Điện tử 7 đoạn | 121–1.943 mỗi bộ | bbox chữ số | Bổ sung, tải ngay |
| **Tự chụp** | Điện + nước ở VN | 60–80 | tự ghi | **Tập kiểm tra thực địa** |

- **WMR** — DOI `10.5061/dryad.7d7wm3860`, paper *Scientific Data* 13, 479 (2026). Có mask vùng số → chuyển sang bbox cho tầng 1. Nhãn điều kiện khó là thứ để đo cơ chế từ chối ở mục 4.3.
- **UFPR-AMR** — github.com/raysonlaroca/ufpr-amr-dataset. Là bộ duy nhất có **vị trí từng chữ số**, nên là nguồn chính cho tầng 2. Phải ký license agreement bằng email trường, **làm từ tuần 1** vì duyệt mất vài ngày.
- Giả định cần kiểm ở tuần 5: bộ nhận dạng chữ số huấn luyện trên công tơ điện có chuyển tốt sang đồng hồ nước bánh xe chữ không. Cả hai đều là chữ số trên bánh xe quay nên khả năng cao là được; nếu không, tự gán vị trí chữ số cho vài trăm ảnh crop của WMR — ảnh crop nhỏ, gán rất nhanh.
- **Vẫn phải tự chụp 60–80 ảnh đồng hồ ở Việt Nam.** Không bộ công khai nào chụp ở VN. Cố tình đa dạng: đồng hồ cơ và điện tử, ngược sáng, chụp chéo, mặt kính bám bụi, chụp ban đêm. Đây là tập trả lời cho câu hỏi chắc chắn sẽ bị hỏi: "chạy trên đồng hồ Việt Nam thì sao".

**Giấy phép — đọc kỹ và ghi vào chương 3 báo cáo:**
- WMR là **CC0** (không giới hạn). UFPR-AMR và Yandex.Toloka là *academic / non-commercial*, đồ án thì hợp lệ. Nguồn, số liệu đã kiểm chứng và quy trình chạy: `docs/du-lieu-huan-luyen.md`.
- **Đừng commit ảnh dataset vào repo.** Viết script tải, ghi rõ nguồn trong README.
- Bộ Kaggle Yandex.Toloka là CC BY-NC-ND 4.0: được dùng và đánh giá, nhưng không phát hành lại bản đã chỉnh sửa.

---

## 6. Kiến trúc triển khai

Laravel không chạy được YOLO. Tách thành hai service, gọi nhau qua HTTP — **đúng mô hình `cms-manager → ads-tool` bạn đã dựng rồi**, nên phần này không phải học lại gì.

```
┌────────────────────────┐        POST /read-meter          ┌──────────────────────────┐
│  Laravel 12            │  ─────  multipart: ảnh  ───────▶ │  Python service          │
│  (nghiệp vụ, DB, UI)   │                                  │  FastAPI + Ultralytics   │
│                        │ ◀──  JSON: reading, per-digit ── │  2 model YOLO (.pt/.onnx)│
│  MeterReadingService   │       confidence, boxes,         │                          │
│  extends BaseHttpSvc   │       reject_reason              │  stateless, không DB     │
└────────────────────────┘                                  └──────────────────────────┘
        docker-compose: 2 service + MySQL
```

- Service Python **không có database, không có state** — nhận ảnh, trả JSON. Mọi logic nghiệp vụ (ngưỡng từ chối theo loại đồng hồ, kiểm tra hợp lý theo lịch sử) nằm bên Laravel.
- Gọi qua queue nếu ảnh nhiều; chốt số từng phòng thì gọi đồng bộ cho nhanh.
- Xuất model sang **ONNX** để chạy suy luận bằng CPU trên server rẻ — không cần GPU khi vận hành, chỉ cần GPU lúc huấn luyện.

---

## 7. Cách đo

Có mô hình tự huấn luyện thì chương thực nghiệm dày lên đáng kể, và phần lớn số liệu lấy được tự động.

### Chỉ số mô hình
- **Tầng 1:** mAP@0.5 của việc khoanh vùng ô số.
- **Tầng 2:** độ chính xác từng chữ số, **và độ chính xác cả chuỗi** — con số quan trọng hơn hẳn, vì đọc đúng 4/5 chữ số vẫn ra hoá đơn sai.
- So kết quả trên tập test của UFPR-AMR với **số đã công bố trong các bài báo** dùng chính bộ đó. Không nhiều đồ án có được mốc đối chiếu kiểu này.

### Chỉ số vận hành — phần đắt giá nhất
- **Đường cong ngưỡng tin cậy:** trục hoành là ngưỡng, hai đường là *tỉ lệ từ chối* và *tỉ lệ đọc sai trong số đã chấp nhận*. Chọn điểm vận hành trên đường cong này, có lý lẽ. Đây là biểu đồ hay nhất của đồ án.
- Tỉ lệ từ chối trên nhóm ảnh "điều kiện khó" của WMR so với nhóm ảnh sạch — chứng minh cơ chế từ chối hoạt động đúng chỗ.
- Kết quả trên tập tự chụp ở VN so với tập công khai, để nói về khoảng cách miền dữ liệu.
- Tốc độ suy luận: ms/ảnh trên CPU và trên GPU.

### Đối chứng
- **YOLO tự huấn luyện vs gọi API mô hình thị giác thương mại** trên cùng tập test: độ chính xác, độ trễ, chi phí mỗi 1.000 ảnh. Làm một buổi, được nguyên một mục so sánh.
- Thời gian chốt số mỗi phòng: chụp ảnh so với nhập tay, bấm giờ trên 20 phòng.

---

## 8. Kế hoạch 8 tuần

Điểm quan trọng nhất của thứ tự này: **tuần 4 phải có hệ thống hoàn chỉnh dùng được mà chưa có AI**. Nhập chỉ số bằng tay vẫn ra hoá đơn đúng. Mô hình thêm vào từ tuần 5 chỉ để bỏ bước nhập tay — nếu huấn luyện không đạt, đồ án vẫn nguyên vẹn, và bạn có luôn mốc để so thời gian.

| Tuần | Nội dung | Đầu ra kiểm được |
|---|---|---|
| **T1** | ERD, migration, auth, phân quyền ba vai trò. CRUD nhà, phòng, khách thuê. Sơ đồ phòng. **Gửi đơn xin UFPR-AMR ngay ngày đầu.** | Quản lý được phòng và khách |
| **T2** | Hợp đồng thuê: đơn giá riêng, phí cố định, cọc, gia hạn, kết thúc, đổi phòng, in PDF. Chốt chỉ số nhập tay. | Ký và quản lý được hợp đồng |
| **T3** | Sinh hoá đơn kỳ, tính theo ngày cho tháng ở lẻ, xuất PDF/Excel. **Viết test cho phần tính tiền** — chỗ sai là chết. | Ra được hoá đơn đúng số tiền |
| **T4** ◆ | Thu tiền từng phần, công nợ, tất toán trả phòng và trừ cọc. Nhắc tự động qua cron + queue. Báo cáo và dashboard. | **CHỐT: hệ thống hoàn chỉnh, chưa cần AI** |
| **T5** | Tải WMR + UFPR-AMR, chuyển nhãn sang định dạng YOLO, chia train/val/test. Tự chụp 60–80 ảnh ở VN. **Huấn luyện tầng 1** (khoanh vùng ô số). | Tầng 1 đạt mAP chấp nhận được |
| **T6** | **Huấn luyện tầng 2** (chữ số 0–9). Ghép pipeline đọc → chuỗi số. Đóng gói FastAPI + Docker, xuất ONNX. | Service trả đúng chuỗi số qua HTTP |
| **T7** ◆ | Tích hợp Laravel ↔ service. Cài bốn luật từ chối + kiểm tra hợp lý. Chạy đánh giá đầy đủ, vẽ đường cong ngưỡng, chọn điểm vận hành. Đối chứng với API thương mại. Đóng băng tính năng. | **CHỐT: toàn bộ số liệu cho báo cáo** |
| **T8** | Báo cáo, slide, video demo. Dự phòng. **Không code.** | Nộp |

**Máy huấn luyện:** không cần mua GPU. Kaggle Notebooks cho khoảng 30 giờ GPU miễn phí mỗi tuần, đủ thừa cho YOLO cỡ nhỏ trên vài chục nghìn ảnh. Google Colab là phương án hai. Chuẩn bị sẵn script train chạy được không cần sửa, vì phiên notebook bị ngắt giữa chừng là chuyện thường — nhớ lưu checkpoint ra Drive/Kaggle Dataset sau mỗi epoch.

---

## 9. Cạm bẫy làm vỡ kế hoạch

**Đừng huấn luyện từ đầu.**
Luôn fine-tune từ trọng số pretrained (YOLOv8n / YOLO11n là đủ, và đủ nhẹ để chạy CPU). Train from scratch trên vài chục nghìn ảnh là cách chắc chắn nhất để hết tuần 6 vẫn chưa có gì.

**Đừng ôm cả 50.000 ảnh.**
Lấy tập con cân bằng theo nhóm điều kiện là đủ để hội tụ. Tăng dần nếu còn thời gian, đừng bắt đầu bằng bản đầy đủ.

**Đừng cố chạy YOLO trong PHP.**
Service Python riêng, gọi qua HTTP. Bạn đã làm đúng mô hình này ở `cms-manager → ads-tool` rồi.

**Đừng làm app mobile.**
Web responsive là đủ. Chụp ảnh bằng `<input type="file" capture="environment">` — mở thẳng camera trên điện thoại, không cần React Native, không cần Flutter, không mất ba tuần.

**Đừng làm SaaS nhiều chủ nhà.**
Một chủ nhà, nhiều khu trọ là đủ dày rồi. Thêm tầng multi-tenant chỉ làm phình schema và không ai chấm điểm cho nó.

**Đừng tích hợp cổng thanh toán thật.**
Ghi nhận thanh toán thủ công, cho upload ảnh chuyển khoản là xong. Sandbox cổng thanh toán ăn thời gian mà chẳng thêm điểm nào.

---

## 10. Stack

**Web:** `Laravel 12` · `Blade + Tailwind` · `MySQL` · `queue + scheduler` · `spatie/laravel-permission` · `mpdf` hoặc `spatie/laravel-pdf` · `phpoffice/phpspreadsheet` · `laravel-notification-channels/telegram`

**Nhận dạng:** `Python` · `ultralytics` (YOLOv8/YOLO11) · `FastAPI` · `ONNX Runtime` · `OpenCV` · `Docker`

Giữ nguyên nếp Controller → Validator → Service → Repository đang dùng ở `mpub`, và Blade + Tailwind thay vì học một framework admin mới — hai tháng không đủ để trả giá học phí đó.

> **Lưu ý giấy phép:** `ultralytics` phát hành theo **AGPL-3.0**. Với đồ án học thuật có công bố mã nguồn thì hoàn toàn ổn — chỉ cần ghi rõ trong báo cáo. Nếu về sau muốn thương mại hoá mà không mở mã, phải mua giấy phép Enterprise của Ultralytics, hoặc đổi sang mô hình giấy phép nới hơn như YOLOX (Apache-2.0).

---

*Nghiệp vụ bình thường · một mô hình tự huấn luyện · dữ liệu công khai có nhãn + tự chụp bổ sung.*
*Cùng bộ xương này áp được cho quản lý kho tự đọc phiếu nhập, hoặc quản lý xe tự đọc đồng hồ km — nếu domain nhà trọ không hợp.*
