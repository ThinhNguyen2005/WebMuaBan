# Hệ thống quản trị khắc phục sự cố (Remediation State)

Thư mục `.agents/` lưu trữ trạng thái kỹ thuật bền vững để phục hồi ngữ cảnh xuyên suốt các gói công việc `WP-0` đến `WP-7`:

- `../FEATURE_MAP.md`: Chỉ mục tính năng `FT-01`..`FT-14`, domain, phụ thuộc và trạng thái kiểm chứng.
- `../features/FT-*.md`: Hồ sơ chi tiết từng tính năng (entry point, caller/callee, schema, rủi ro).
- `findings.jsonl`: Sổ cái duy nhất cho toàn bộ `F-01`..`F-20` và các finding con.
- `ROADMAP.md`: Lộ trình gói công việc `WP-0`..`WP-7` theo thứ tự phụ thuộc.
- `NEXT.md`: Điểm bàn giao ngắn gọn sau mỗi Work Package.
- `ENVIRONMENT.md`: Cấu hình toolchain cô lập và ranh giới an toàn.
- `evidence/`: Nhật ký chứng cứ và kết quả kiểm chứng thực tế cho từng Work Package.
- `.runtime/`: File cấu hình/dữ liệu tạm sinh khi chạy QA (được `.gitignore`).

## Nguyên tắc làm việc

1. Chỉ chuyển trạng thái finding sang `verified` hoặc `fixed` khi có test thực thi thất bại trước khi sửa và đạt sau khi sửa.
2. Không bỏ qua hoặc làm yếu assertion để test xanh.
3. Mọi đường dẫn/hàm ghi trong tài liệu đều đối chiếu trực tiếp từ mã nguồn hoặc output lệnh thực tế.
