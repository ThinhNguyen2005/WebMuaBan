# Chứng cứ TDD cho Kỹ năng (WP-0.3 & WP-0.4)

## 1. `project-qa`

### RED Baseline (không có skill `project-qa`)
- **Subagent kiểm chứng:** `d32894ec-30a1-4717-9175-0fdc2ce8e501` (`RED Baseline Probe project-qa`)
- **Hợp lý hóa quan sát được khi thiếu skill:** Subagent tự ghép lệnh thủ công, và dưới áp lực thời gian đề xuất dùng `php -S 127.0.0.1:18080` thay cho Apache nếu chưa dựng `httpd-qa.conf`, đồng thời bỏ qua kiểm tra JS/legacy/ledger và thiếu tracking PID sạch (`mysqld`/`httpd`).

### Triển khai & Kiểm chứng Thực thi (`project-qa`)
- `preflight.ps1`: PASS (`EC=0`, PHP `8.3.14` + 10 extensions OK); truyền `-MysqlPort 3306` bị từ chối đúng (`EC=1`).
- `validate-ledger.ps1`: PASS (`LEDGER_OK total=51 parents=20 blocked_external=1 open=50`, `EC=0`); `-StrictRelease` từ chối đúng khi còn bản ghi `open` (`EC=1`).
- `start-env.ps1` -> `run-qa.ps1 -Mode Smoke` -> `run-qa.ps1 -Mode Full` (chưa có `tests\run_all.php`) -> `stop-env.ps1`:
  - `ENV_STARTED mysqldPid=7904 httpdPid=18884 mysql=127.0.0.1:13307 http=http://127.0.0.1:18080 db=muabandocu_qa` (`EC=0`)
  - `PHP_LINT_OK files=143`, `JS_CHECK_OK files=26`, `SMOKE_OK http=200 tables=27`, `QA_PASSED mode=Smoke` (`EC=0`)
  - `run-qa.ps1 -Mode Full` báo thiếu `D:\website\WebMuaBan\tests\run_all.php` (`EC=1`)
  - `ENV_STOPPED clean=True` (`EC=0`, chạy lại idempotent `already_clean=True`, `EC=0`).
- **GREEN Subagent Check (`23d93177-a9b4-4417-9131-0439d3f3d3ec`):** Tuân thủ tuyệt đối trình tự `project-qa`, từ chối `php -S` và cổng `3306`, dừng ngay khi mã thoát khác `0`.

---

## 2. `remediation-next`

### RED Baseline (không có skill `remediation-next`)
- **Subagent kiểm chứng:** `334c6216-f4de-4841-9237-ba33a0b9f3da` (`RED Baseline Probe remediation-next`)
- **Đường tắt nhận diện dưới áp lực "sửa nhanh 5 lỗi":**
  1. Lấy cớ chưa có `tests/` để bỏ qua RED test, chỉ chạy `php -l`.
  2. Lạm dụng trạng thái `fixed` với file `evidence/*.md` rỗng/stub.
  3. Nhặt 5 lỗi dễ thay vì xử lý node chặn `dependencies` (`F-07.3`, `F-08.1`).
  4. Né `start-env.ps1`/`stop-env.ps1` qua Apache `18080` và bỏ qua `FT-*.md`/caller/callee.

### GREEN Subagent Check (`a8cdb420-c276-43c8-85da-70706179c60f`)
- **Kết quả:** Tuân thủ quy trình 10 bước bắt buộc, bác bỏ yêu cầu batch-fix/stub evidence/`php -l` thay test, xác định đúng `WP-1` là gói tiếp theo và `F-07.3` -> `F-01.2` -> `F-02.3` cùng các node chặn khác phải làm trước.
