---
name: remediation-next
description: Use when picking up, executing, verifying, or handing off the next remediation work package from .agents/remediation/NEXT.md and findings.jsonl.
---

# Remediation Next — Vòng lặp khắc phục & Freeze dựa trên chứng cứ

Kỹ năng này điều phối từng gói công việc (`WP-1`..`WP-13` + `RC-staging-validation`) từ trạng thái bền vững `.agents/`, chống lại mọi đường tắt ("sửa nhanh hàng loạt", chỉ chạy `php -l`, gán nhãn `verified`/`verified_staging` rỗng, hoặc bỏ qua caller/chứng cứ thực thi).

## Trạng thái Freeze Hiện tại (`RELEASE_CANDIDATE_READY_FOR_OWNER_ACTION`)

- **Giai đoạn hiện tại:** **`RELEASE CANDIDATE FREEZE`** — `WP-1`..`WP-13` và kiểm chứng `RC-staging-validation` (Docker Staging + Ubuntu 24.04 CI) đã hoàn tất với **`82/83` mục đạt `verified`/`verified_staging`** (`41` `verified`, `41` `verified_staging`), chỉ còn **`1` blocker bên ngoài `F-20.1` (`EXT-01`)**.
- **Quy tắc khi đang Freeze:** **Không mở mới hoạt động refactor hoặc thêm tính năng.** Chỉ thực hiện sửa đổi khi:
  1. Xác nhận được một release blocker tái hiện được với chứng cứ RED -> GREEN cụ thể, hoặc
  2. Chủ dự án gỡ bỏ trạng thái freeze / xác nhận hoàn tất `EXT-01` để chuyển sang kiểm thử Public Production.

## Bảng chống hợp lý hóa (Anti-Rationalization)

| Hợp lý hóa thường gặp | Quy tắc bắt buộc |
| --- | --- |
| *"Chưa cần chạy suite, tạm chạy `php -l`"* | **CẤM.** Luôn kiểm chứng qua `invoke-qa-session.ps1` đánh qua Apache `18080` + MySQL `13307` (`10/10` suites, `433/433` assertions). |
| *"Ghi đại file `evidence/*.md` để qua `validate-ledger.ps1`"* | **CẤM.** Chỉ chuyển trạng thái khi `evidence/*.md` ghi rõ đầu ra **RED trước sửa** và **GREEN sau sửa** cùng lệnh thực tế. |
| *"Tự động đánh dấu `F-20.1` là đã xong"* | **CẤM.** `EXT-01` là thao tác xoay vòng secret thật bên ngoài của chủ dự án; không bao giờ giả lập hoặc bịa trạng thái hoàn thành. |
| *"Chỉ đọc file controller trong `evidence`"* | **CẤM.** Đọc `.agents/features/FT-*.md`, JS/View gọi tới và schema trước khi chạm code. |

## Quy trình chuẩn khi xử lý Blocker hoặc Hậu kiểm

1. **Nạp ngữ cảnh:** Đọc `.agents/remediation/NEXT.md`, `RELEASE_CANDIDATE_HANDOFF.md`, lọc `findings.jsonl`, và đọc `.agents/features/FT-*.md` liên quan.
2. **Truy vết caller/callee & schema:** Xác minh toàn bộ view/JS gọi endpoint, bảng DB thực tế và tài liệu API phiên bản đang cài.
3. **Tái hiện lỗi (RED):** Viết hoặc mở rộng test trong `tests/`, chạy qua `invoke-qa-session.ps1` và xác nhận **FAIL** trước khi sửa.
4. **Sửa tối thiểu đúng nguyên nhân gốc:** Giữ nguyên kiến trúc và hành vi đã xác minh.
5. **Xác minh sau sửa (GREEN):** Chạy `invoke-qa-session.ps1 -ResetDb -Mode Full -LedgerTarget Staging` (`10/10` suites, `433/433` assertions) và `run-qa.ps1 -Mode MutationCheck`.
6. **Kiểm tra cổng Ledger & Hygiene:** Chạy `validate-ledger.ps1` (`Schema`, `LocalQA`, `Staging`, `PublicProd -StrictRelease`), quét secret/PII, cập nhật `NEXT.md` và đảm bảo không còn tiến trình QA nền.
