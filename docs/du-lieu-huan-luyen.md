# Dữ liệu huấn luyện và đánh giá mô hình nhận dạng

Tài liệu ghi nguồn và số liệu để chép vào báo cáo. Quy ước: mục **Đã kiểm chứng** là thông tin đã đọc được từ trang gốc, mục **Điền sau** là số chỉ có khi chạy script trên dữ liệu thật (script tự ghi vào `stats.json`, không điền tay từ trí nhớ).

## 1. Có phải tự xử lý dữ liệu không

Phải tải và chạy script chuyển đổi, nhưng **không phải gán nhãn từ đầu**.

| Việc | Ai làm | Ghi chú |
|---|---|---|
| Tải WMR (2,6 GB) | Bạn, bằng trình duyệt | Dryad chặn tải bằng script (API trả 401, tải trực tiếp trả 403) |
| Xin UFPR-AMR | Bạn, ký license bằng email trường | Duyệt mất vài ngày, nên gửi sớm |
| Đổi nhãn sang định dạng YOLO, chia train/val/test, lấy mẫu, thống kê | Script `meter-reader/training/prepare_*.py` | Cố định theo `--seed` để chạy lại ra đúng tập cũ |
| Chụp 60-80 ảnh đồng hồ ở Việt Nam và ghi `labels.csv` | Bạn | Phần duy nhất phải gán nhãn tay, dùng làm tập kiểm tra thực địa |
| Huấn luyện, xuất ONNX | Script `train.py` trên Kaggle/Colab hoặc máy có GPU | |

## 2. Nguồn dữ liệu

### WMR (Word-Wheel Water Meter), tầng 1
**Đã kiểm chứng** (từ Dryad):
- Tên: *A comprehensive dataset for word-wheel water meter reading under challenging conditions* (Zhao, Gao, Liu và cộng sự, Đại học Giang Nam).
- DOI dữ liệu `10.5061/dryad.7d7wm3860`, giấy phép **CC0 1.0** (không giới hạn thương mại). Bài báo: *Scientific Data*, DOI `10.1038/s41597-026-06809-z`.
- Mô tả: hơn 50.000 ảnh đồng hồ nước, có mặt nạ phân đoạn, nhãn nhận dạng và nhãn phân loại multi-hot theo điều kiện (rõ, mờ, loá, bị che).
- Dung lượng 2.615.257.392 byte, 4 file:

| File | Byte | SHA-256 |
|---|---|---|
| `Word-Wheel_Water_Meter_Dataset.zip` | 2.613.710.367 | `3b7d3d8168ab924314a7c71987ce09f54dec95818a9cb484b46ea804fc1d90e6` |
| `revised_recognition_5-digit_train_label.zip` | 248.854 | `e36206809a1507bd3d4a56ec16b97ae09938d63091df0572a4c3862805836a8e` |
| `README.md` | 4.025 | `d6859c8db0772920ef3732aa4bb666bbf9f755005e4c89ddeb66e33dda3f385f` |
| `datacontent.png` | 1.294.146 | `f3871b06c1a170be59c4ab4b7ee47db31c6bc612275654adcfc9d28f9c1c0668` |

Dùng băm này để kiểm tra file tải về (`sha256sum`).
- Mã nguồn kiểm chứng của tác giả: github.com/100000000Bo/water_meter_dataset_technical_validation_python_project.
- **Hạn chế khi dùng:** WMR chỉ có mặt nạ vùng số và giá trị đọc, **không có box từng chữ số**, nên chỉ làm tầng 1 và đánh giá đầu-cuối. Tầng 2 cần UFPR-AMR.

**Điền sau:** số ảnh theo từng điều kiện, độ phân giải, cách chia tập, cấu trúc thư mục. Chưa đọc được nội dung bài báo (Nature yêu cầu đăng nhập) và chưa mở file zip. Lấy từ `README.md` trong bộ dữ liệu, bài báo, và `python -m training.prepare_wmr inspect <zip>`.

### UFPR-AMR, tầng 2 (và bổ sung tầng 1)
**Đã kiểm chứng** (README trên GitHub):
- 2.000 ảnh công tơ điện chụp trong kho của Copel (Paraná, Brazil), 3 điện thoại (LG G3 D855, Samsung Galaxy J7 Prime, iPhone 6s), JPG từ 2.340x4.160 đến 3.120x4.160.
- Chia sẵn: train 800, validation 400, test 800. Mọi công tơ có 5 chữ số, 10.000 chữ số đã gán vị trí tay.
- Giấy phép: chỉ nghiên cứu học thuật, phi thương mại, phải ký thoả thuận qua https://github.com/raysonlaroca/ufpr-amr-dataset.
- Trích dẫn: R. Laroca và cộng sự, "Convolutional Neural Networks for Automatic Meter Reading", Journal of Electronic Imaging 28(1), 013023, 2019, doi:10.1117/1.JEI.28.1.013023.

### Copel-AMR, ảnh thật ngoài hiện trường (nhiều loại công tơ, có công tơ cơ tròn)
**Đã kiểm chứng** (README GitHub raysonlaroca/copel-amr-dataset và bài IEEE Access 2021, arXiv 2009.10181):
- 12.500 ảnh công tơ điện do nhân viên Copel chụp ngoài hiện trường ở bang Paraná (Brazil), 395 thành phố, độ phân giải 480x640 hoặc 640x480. Trong đó 10.000 ảnh đọc được (5 chữ số, 50.000 chữ số đã gán nhãn tay) và 2.500 ảnh hỏng hoặc bị che, không đọc được.
- Nhãn mỗi ảnh: số đọc, toạ độ 4 góc ô số (đổi được thành box) và box từng chữ số. Chia sẵn: train 5.000, test 5.000, validation 2.500.
- Có nhiều đời công tơ: công tơ cơ tròn có bánh số (Elster và loại tương tự), công tơ cơ chữ nhật, và công tơ điện tử màn hình LCD. Ảnh bẩn, mờ, chói, nghiêng, bị che. Đã xem ảnh mẫu trên README.
- Giấy phép: chỉ cho nhà nghiên cứu ở trường hoặc viện nghiên cứu, phi thương mại. Phải điền thoả thuận (PDF trong repo), do đại diện đơn vị ký, gửi Prof. David Menotti (menotti@inf.ufpr.br), thường nhận link tải sau 1 đến 5 ngày làm việc.
- Chưa kiểm chứng: định dạng file nhãn (cần xem mẫu thật trước khi viết bộ chuyển đổi), và tỉ lệ công tơ tròn giống công tơ Việt Nam.

### Roboflow "Automatic meter reading" (đã tải, ảnh thật)
**Đã kiểm chứng** (xem `data.yaml`, `README.roboflow.txt`, ảnh mẫu trong bản xuất):
- Bản xuất YOLOv8 từ workspace Roboflow của người dùng (project `automatic-meter-reading-0dk6k`, version 1, không tiền xử lý, không tăng cường): 2.198 ảnh chia sẵn train 1.458, valid 420, test 320. Giấy phép ghi trong `data.yaml`: CC BY 4.0.
- Hai lớp: `kwh-rating` (khung ô số, 2.225 box) và `serial no.` (số seri, 2.066 box). Không có nhãn từng chữ số.
- Ảnh thật, nhiều loại công tơ: công tơ cơ tròn có bánh số (Elster, Schlumberger), công tơ cơ vuông (FAE Cronos, Nansen), công tơ điện tử (ELO). Ảnh bẩn, kính phản chiếu, chụp nghiêng.
- **Lưu ý nguồn gốc và giấy phép:** gần 2.000 ảnh có cạnh dài trên 4.000 px, nhiều ảnh cỡ 2.340x4.160 và 3.120x4.160, trùng cỡ ảnh của UFPR-AMR, và ảnh mẫu cũng giống công tơ Copel. Có thể bộ này chứa ảnh UFPR-AMR do người khác đăng lại. Nhãn CC BY 4.0 trên Roboflow chưa chắc thay được điều khoản UFPR-AMR (học thuật phi thương mại). Chưa xác minh được, báo cáo nên ghi thận trọng và không phát hành lại ảnh.

### Ảnh công tơ Việt Nam đã có (archive.zip, 7 ảnh, chưa nhãn)
7 ảnh JPG (cạnh từ 469 đến 893 px) công tơ cơ tròn 1 pha 2 dây của EMIC và Gelex, có chữ "Công tơ điện 1 pha 2 dây", ô số 5 chữ số đen và 1 chữ số đỏ cuối. Tên file kiểu ảnh tải từ mạng xã hội, nguồn và quyền sử dụng chưa rõ, không có file nhãn. Chỉ nên dùng làm ví dụ minh hoạ và kiểm tra định tính, không dùng để huấn luyện và không đưa nguyên ảnh vào báo cáo trước khi biết nguồn. Số ảnh quá ít để đo độ chính xác.

### Nguồn bổ sung tải được không cần đăng ký (chỉ ảnh từng chữ số, không có box)

**Meter Digit Image Dataset** (Zenodo), đã tải về và kiểm tra: MD5 khớp `4e59580b5df1ffcc70ed0fc5d9ac25c1`, giải nén được 22.286 ảnh, đều là ảnh xám 80x100:
- DOI `10.5281/zenodo.24287729`, CC BY 4.0, đăng 16/11/2026, nhóm tác giả Nikić, Bortnik, Lukic, Vukobratovic, Mezei. Trang Zenodo không có mô tả nên loại đồng hồ và nơi chụp **chưa rõ**.
- File `digitsDataset.zip`, 93.604.223 byte, MD5 `4e59580b5df1ffcc70ed0fc5d9ac25c1`. Tải bằng `curl` được, không cần tài khoản.
- 22.286 ảnh PNG 80x100, mỗi chữ số một thư mục `0`-`9`: 2.443 / 2.600 / 2.600 / 2.600 / 2.657 / 2.643 / 1.700 / 1.700 / 1.700 / 1.643. Xem mẫu thấy là chữ số bánh xe cơ, còn lộ mép chữ số bên cạnh.
- Không có vị trí chữ số trong ảnh cả đồng hồ (nhãn chỉ là tên thư mục), nên dùng cho bộ phân loại chữ số của phương án dự phòng tầng 2 (cắt ô số thành N ô đều, phần 4.1), hoặc ghép nhiều ảnh thành hàng chữ số giả lập để huấn luyện YOLO tầng 2 (có box biết trước, lệch miền so với ảnh thật).

Đã xem nhưng **không dùng**:

| Bộ | Lý do |
|---|---|
| NRC-GAMMA (CC BY 4.0, 28.883 ảnh + 57.766 ảnh cắt 160x160) | Một đồng hồ gas Itron 400A duy nhất, nhãn là kim đồng hồ, không phải số bánh xe |
| `S3CUR/badger-55-watermeter` trên Hugging Face (CC BY 4.0, 4.548 ảnh chữ số + 2.506 ảnh cả mặt) | Một đồng hồ nước của một hộ, nhãn một phần do mô hình dự đoán, không có box |
| `goodcoffee/Meter_Reading` trên Hugging Face | Là bộ hỏi đáp (VQA), không phải nhãn vị trí |
| `Liza7941/Water_meter`, `rsnogueira/Watermeter` và các bản sao Yandex.Toloka khác trên Hugging Face | Không ghi giấy phép, không rõ nguồn gốc |
| `lonlonago/water-meter-number-recognition-dataset-in-yolo-format` trên GitHub | Phải tài trợ mới lấy được dữ liệu |
| Roboflow Universe | Cần tài khoản để tải. Bản "utility-meter-reading-dataset-for-automatic-reading-yolo" (1.943 ảnh) trùng tên UFPR-AMR, có thể là bản chép lại, chưa kiểm giấy phép |

Chưa có nguồn công khai nào khác có box từng chữ số mà tải thẳng được. UFPR-AMR vẫn là nguồn chính cho tầng 2.

### Chưa kiểm chứng
Water Meters (Yandex.Toloka, 1.244 ảnh, CC BY-NC-ND 4.0) và các bộ Roboflow Universe chỉ có trong đề cương, chưa mở trang gốc. Không đưa vào báo cáo trước khi kiểm.

Ứng viên công tơ điện trên Roboflow Universe, chỉ biết qua kết quả tìm kiếm, trang bị chặn truy cập tự động nên chưa mở được. Phải mở bằng trình duyệt, xem ảnh mẫu, lớp nhãn và giấy phép trước khi dùng: sipl/electricity-meter-reading-i6skj (115 ảnh, nhãn chữ số, CC BY 4.0), sipl/electricity-meter-zc2cw, electric-meter-reader/e-meter (12 lớp), pulkit-tyagi/eb_meter_digit_recognition (257 ảnh), electro/detector-electric-meter, em-wpuzn/electric-meter-7mihy.

Không dùng được: Zenodo 23538200 (ReLLFloW) là chuỗi chỉ số CSV, không có ảnh. Hugging Face henrik-dra/energy-meter có 168 ảnh LCD kèm số đọc nhưng không có box và không ghi giấy phép. utilitimetersai/* là bản mẫu 50 ảnh của bộ bán phí, bị khoá duyệt tay, CC BY-NC 4.0. Bộ 20.000 ảnh công tơ Pakistan (ScienceDirect, 84.632 chữ số) chưa xác nhận được là có tải công khai.

### Tự chụp ở Việt Nam
60-80 ảnh điện + nước, cơ và điện tử, đa dạng ánh sáng, chụp chéo, kính bụi, ban đêm. Điền sau: số ảnh thực tế.

## 3. Quy trình chạy

```bash
cd meter-reader
# Tầng 1 (WMR)
python -m training.prepare_wmr inspect Word-Wheel_Water_Meter_Dataset.zip
python -m training.prepare_wmr build --images <thư mục ảnh> --masks <thư mục mask> --out data/counter-wmr --limit 5000
# Tầng 1 (bộ Roboflow đã tải)
python -m training.prepare_roboflow --src data/raw/rf-automatic-meter-reading --counter-class kwh-rating --prefix rfamr --out-counter data/counter-rf-automatic
# Tầng 1 + 2 (UFPR-AMR)
python -m training.prepare_ufpr --src <thư mục UFPR> --out-digits data/digits-ufpr --out-counter data/counter-ufpr
# Huấn luyện (cần pip install ultralytics, chỉ khi train)
python -m training.train counter --data data/counter-wmr/data.yaml --imgsz 640
python -m training.train digits --data data/digits-ufpr/data.yaml --imgsz 320
# Lượng tử hoá int8 (cần pip install onnx), xem mục 4.2. Cất bản fp32 rồi thay bằng bản int8
python -m training.quantize counter --src models/fp32/counter.onnx --calib data/counter-rf-automatic/images/train --out models/counter.onnx
python -m training.quantize digits --src models/fp32/digits.onnx --calib data/digits-synthetic/images/train --out models/digits.onnx
# Đánh giá trên ảnh tự chụp
python -m training.evaluate --images <ảnh> --labels labels.csv --out report/
```

`labels.csv`: cột `file,reading` (đọc là chuỗi để giữ số 0 đầu) và tuỳ chọn `group`.
Mỗi lệnh `prepare_*` in và lưu `stats.json` (số ảnh tìm thấy, ghép được, bỏ vì mask rỗng, số ảnh mỗi tập). `train.py` lưu `runs/<stage>/metrics.json` (precision, recall, mAP50, mAP50-95 trên **tập test**). `evaluate.py` lưu `threshold_curve.csv`, `summary.json`.

**Chưa kiểm thử với dữ liệu thật:** bộ chuyển đổi WMR giả định ảnh và mask ghép theo tên file, bộ chuyển đổi UFPR giả định định dạng file `.txt` (khoá `counter`, `reading`, `digit_N`). Nếu sai định dạng, script dừng và in nội dung file mẫu. `train.py` chưa chạy được ở máy này (chưa cài torch/ultralytics).

### Bộ hàng chữ số giả lập từ bộ Zenodo
`python -m training.prepare_digits_zenodo --src data/raw/digits-zenodo/digitsDataset --out data/digits-synthetic` ghép ngẫu nhiên 5 ảnh chữ số thành một hàng, box là ô ghép (không bó sát nét chữ).

**Cách chia tập (đã đo):** tên file `{chữ số}_{lần quay}_{số thứ tự}`. Ảnh cùng lần quay gần như giống hệt nhau (tương quan ảnh gần nhất ~0,99 kể cả khi chia theo khối ảnh liền nhau), nên chia từng ảnh sẽ làm tập test là bản sao của train. Các lần quay 3, 4, 5 cũng giống nhau (0,98), riêng lần 6 khác hẳn (0,69 đến 0,92). Vì vậy chia theo lần quay: train = lần 1, 3, 4; val = lần 5; test = lần 6. Chữ số 0 chỉ có ở lần quay 1 nên **không có chữ số 0 trong val và test**.

| Tập | Ảnh chữ số gốc | Hàng đã ghép |
|---|---|---|
| train | 12.386 | 4.000 |
| val | 4.950 | 500 |
| test | 4.950 | 500 |
| Tổng | 22.286 | 5.000 (25.000 chữ số) |

Số hàng, seed và lần quay giữ lại chỉnh được trong `prepare_digits_zenodo.py`. Số ảnh gốc khác nhau thật sự rất ít (mỗi chữ số chỉ vài lần quay), nên số liệu đo trên tập này **không** phản ánh ảnh thật, báo cáo phải ghi là "tập giả lập" và không dùng làm kết quả chính của tầng 2.

### Bộ Roboflow "Automatic meter reading" (ảnh thật, tầng 1)
`python -m training.prepare_roboflow --src data/raw/rf-automatic-meter-reading --counter-class kwh-rating --prefix rfamr --out-counter data/counter-rf-automatic`. Giữ ảnh có đúng một box `kwh-rating` (vùng ô số, tên lớp trong bản xuất) làm lớp `counter`, bỏ lớp `serial no.`, đổi nhãn đa giác thành hộp bao, thu nhỏ ảnh về cạnh dài 1.280 px, giữ chia tập của bản xuất. Đã chạy:

| | Train | Val | Test | Tổng |
|---|---|---|---|---|
| Ảnh trong bản xuất | 1.458 | 420 | 320 | 2.198 |
| Giữ lại làm tầng 1 | 1.439 | 416 | 313 | 2.168 |

Bỏ 30 ảnh: 2 ảnh không có box ô số, 28 ảnh có từ 2 box ô số trở lên (pipeline từ chối ảnh nhiều ô số). Toàn bộ 2.198 ảnh không có xoay EXIF. Đã vẽ box lên 8 ảnh mẫu kiểm tra nhãn khớp. Bộ này **không có nhãn từng chữ số**, nên chỉ dùng cho tầng 1.

## 4. Bảng số liệu điền sau khi chạy

| Mục | Giá trị |
|---|---|
| WMR: ảnh trong bộ / ghép được ảnh-mask / dùng để train | |
| WMR: train / val / test | |
| UFPR-AMR: train / val / test, số chữ số đã gán | |
| Zenodo giả lập: 22.286 ảnh gốc, 5.000 hàng (4.000 / 500 / 500), chia theo lần quay | Đã có, xem mục 3 |
| Roboflow Automatic meter reading: 2.198 ảnh, giữ 2.168 (1.439 / 416 / 313) cho tầng 1 | Đã có, xem mục 3 |
| Tự chụp: số ảnh điện / nước | |
| Tầng 1: mAP50 trên test | Chưa có (cần `runs/counter/metrics.json` từ máy train); đo thay bằng tỉ lệ trúng IoU ≥ 0,5, xem mục 4.1 |
| Tầng 2: mAP50 trên test | Chưa có (cần `runs/digits/metrics.json`); đo thay bằng khớp cả hàng, xem mục 4.1 |
| Độ chính xác cả chuỗi, tỉ lệ từ chối, điểm vận hành (ngưỡng) | Chưa đo: chưa có ảnh công tơ Việt Nam có nhãn |
| Tốc độ suy luận CPU / GPU (ms/ảnh) | CPU: 113–173 ms/ảnh cho cả hai tầng (7 ảnh, một máy, onnxruntime CPU). Chưa đo GPU |

### 4.1 Kết quả đo trên model đã train (`counter.onnx` 640 px, `digits.onnx` 320 px)

Đo bằng script chạy trực tiếp `app.main.get_reader()` (cùng code với service thật), không phải số của ultralytics.

| Phép đo | Kết quả |
|---|---|
| Tầng 1, tập test Roboflow (313 ảnh): ảnh có ô số trúng IoU ≥ 0,5 với nhãn | 305 / 313; IoU trung bình 0,79; 2 ảnh không thấy ô số, 2 ảnh ra nhiều ô số |
| Tầng 2, tập test giả lập Zenodo (500 hàng 5 chữ số): đọc đúng cả hàng | 500 / 500 |
| 7 ảnh công tơ cơ Việt Nam (EMIC/Gelex), chưa có nhãn, xem bằng mắt | Tầng 1 thấy ô số ở 6/7 ảnh nhưng box thường rộng, kéo cả chữ `kWh`; tầng 2 đọc sai: nhận `kWh` thành chữ số, bỏ sót số 0 đầu và bánh xe đỏ. Không ảnh nào ra đúng chuỗi |

**Kết luận cho báo cáo:** 500/500 chỉ chứng minh tầng 2 học được bộ Zenodo (cùng kiểu ảnh và cùng thiết bị chụp), không chứng minh đọc được công tơ thật. Trên công tơ cơ Việt Nam tầng 2 chưa dùng được, vì dữ liệu chữ số chỉ có Zenodo ghép giả lập và chưa có nhãn từng chữ số trên ảnh công tơ tròn thật. Hệ thống vẫn an toàn nhờ luật bên Laravel (đối chiếu số chữ số khai báo, ngưỡng tin cậy, người dùng xác nhận): các chuỗi sai độ dài ở trên đều bị từ chối. Hướng cải thiện: gắn nhãn từng chữ số trên ảnh công tơ Việt Nam tự chụp, hoặc lấy bộ Copel-AMR/UFPR-AMR (đang chờ cấp phép).

### 4.2 Lượng tử hoá int8 (`training/quantize.py`)

Mục đích: chạy được service trên VPS 1 GB RAM và giảm dung lượng điện thoại phải tải ở chế độ "Trên máy". Lượng tử hoá tĩnh (QDQ, theo từng kênh), hiệu chỉnh bằng 200 ảnh tập train qua đúng letterbox của service. Đầu dò cuối của YOLO (`model.22`) giữ fp32. Đo bằng cùng script và cùng máy với mục 4.1 (CPU, onnxruntime 1.32).

| Bản | Mỗi file | Tầng 1 test (IoU ≥ 0,5) | Tầng 2 test giả lập | ms/ảnh (2 tầng) | RAM sau khi nạp / đỉnh |
|---|---|---|---|---|---|
| fp32 (gốc) | 44,7 MB | 305 / 313 | 500 / 500 | 119 | 230 / 318 MB |
| **int8, đầu dò giữ fp32 (đang dùng)** | 18,0 MB | 305 / 313 | 500 / 500 | 71–74 | 142–150 / 227–236 MB |
| int8 cả đầu dò | 11,7 MB | 296 / 313 | 500 / 500 | 50 | 134 / 212 MB |

- Chọn bản giữa: không giảm độ chính xác đo được, nhỏ 2,5 lần, nhanh hơn khoảng 40%. Bản int8 cả đầu dò bị loại vì tầng 1 mất 9 ảnh.
- Trên 7 ảnh công tơ Việt Nam (ngoài phân phối huấn luyện), bản int8 cho chuỗi khác bản fp32 nhưng cả hai đều sai. Muốn so sánh chính xác cần ảnh Việt Nam có nhãn.
- Train lại thì chạy lại `quantize.py` trên model mới và đo lại trước khi thay. Bản fp32 cất ở `models/fp32/`.

## 5. Giấy phép cần ghi vào báo cáo
- WMR: CC0, dùng tự do.
- UFPR-AMR: học thuật phi thương mại, không phát hành lại.
- Roboflow Automatic meter reading: nhãn CC BY 4.0 (ghi tác giả khi dùng), nhưng ảnh có thể là bản đăng lại của UFPR-AMR, xem mục 2.
- `ultralytics`: AGPL-3.0, chỉ dùng lúc huấn luyện. Service chạy thật (`meter-reader/app`) chỉ dùng `onnxruntime`, `numpy`, `Pillow`, `FastAPI`.
- Không commit ảnh dataset và file model vào repo (`meter-reader/.gitignore`).

## 6. Tài liệu tham khảo cho báo cáo

Đã kiểm chứng tên bài, tác giả, năm và nơi đăng qua Crossref hoặc arXiv. **Chưa đọc nội dung** các bài này, nên chưa trích số liệu kết quả của chúng. Muốn so sánh với kết quả đã công bố (mục 7 đề cương) thì phải đọc bài trước.

| Dùng cho phần | Tài liệu |
|---|---|
| Bài toán đọc đồng hồ hai tầng (khoanh ô số rồi đọc chữ số), bộ UFPR-AMR | R. Laroca, V. Barroso, M. A. Diniz, G. R. Gonçalves, W. R. Schwartz, D. Menotti, "Convolutional Neural Networks for Automatic Meter Reading", *Journal of Electronic Imaging* 28(1), 013023, 2019. doi:10.1117/1.JEI.28.1.013023 |
| Đọc đồng hồ trong điều kiện không kiểm soát, bộ Copel-AMR, tốc độ suy luận | R. Laroca, A. B. Araujo, L. A. Zanlorensi, E. C. de Almeida, D. Menotti, "Towards Image-Based Automatic Meter Reading in Unconstrained Scenarios: A Robust and Efficient Approach", *IEEE Access* 9, 67569-67584, 2021. doi:10.1109/ACCESS.2021.3077415 |
| Đồng hồ kim (dial), để so với đồng hồ bánh xe số | G. Salomon, R. Laroca, D. Menotti, "Deep Learning for Image-based Automatic Dial Meter Reading: Dataset and Baselines", 2020. arXiv:2005.03106 |
| Bộ dữ liệu nước WMR, các điều kiện khó | S. Zhao, Y. Gao, F. Liu và cộng sự, "A Comprehensive Dataset for Word-Wheel Water Meter Reading Under Challenging Conditions", *Scientific Data* 13, 479, 2026. doi:10.1038/s41597-026-06809-z |
| Bộ dữ liệu gas, ví dụ về nhãn do nhiều người gán và quy trình kiểm nhãn | A. Ebadi, P. Paul, S. Auer và cộng sự, "NRC-GAMMA: Introducing a Novel Large Gas Meter Image Dataset", *Journal of Computational Vision and Imaging Systems* 8(1), 2022. arXiv:2111.06827 |
| Mô hình YOLO gốc | J. Redmon, S. Divvala, R. Girshick, A. Farhadi, "You Only Look Once: Unified, Real-Time Object Detection", CVPR 2016, 779-788. doi:10.1109/CVPR.2016.91 |
| YOLOv8 / YOLO11 dùng để huấn luyện | G. Jocher, J. Qiu, A. Chaurasia, "Ultralytics YOLO", phần mềm, AGPL-3.0, github.com/ultralytics/ultralytics (theo `CITATION.cff` của repo) |
| Phương án thay thế khi cần giấy phép thoáng hơn | Z. Ge, S. Liu, F. Wang và cộng sự, "YOLOX: Exceeding YOLO Series in 2021", 2021. arXiv:2107.08430 (giấy phép Apache-2.0 theo đề cương, chưa kiểm) |

Ý có thể đưa vào chương 1 và chương thực nghiệm, mỗi ý đã có nguồn ở bảng trên:
- Kiến trúc hai tầng là cách làm chuẩn của các bài về UFPR-AMR, và Laroca 2021 là mốc để so tốc độ suy luận và độ chính xác cả chuỗi.
- Các bộ công khai đều lấy từ một nơi và một vài thiết bị (UFPR-AMR: một kho của Copel, 3 điện thoại. NRC-GAMMA: một đồng hồ duy nhất). Đó là cơ sở để nói về khoảng cách miền dữ liệu và vì sao phải đo thêm trên ảnh tự chụp ở Việt Nam.
- Nhãn gas của NRC-GAMMA qua hai vòng gán bởi 3 người mỗi vòng, là ví dụ cho việc nhãn cũng có sai số, nên đo độ chính xác cần nói rõ nhãn lấy từ đâu.
