---
name: project-qa
description: Use when checking runtime prerequisites, starting or stopping the isolated PHP/Apache/MySQL QA environment, validating the remediation findings ledger, or running deterministic syntax, smoke, and full verification suites.
---

# Project QA — Kiểm chứng cô lập PHP + Apache + MySQL (Non-Blocking Lifecycle)

Kỹ năng này chuẩn hóa toàn bộ quy trình kiểm chứng cho dự án tại môi trường cục bộ cô lập (`127.0.0.1:18080` HTTP Apache + `127.0.0.1:13307` MySQL 9.1.0), bảo vệ hoàn toàn dữ liệu WAMP mặc định (`3306`) và **không bao giờ chặn vô thời hạn chờ tiến trình server tự thoát**.

## Quy tắc bắt buộc

1. **Luôn gọi script bằng `powershell -NoProfile -ExecutionPolicy Bypass -File ...`** — không tự chắp vá lệnh thủ công hay dùng `php -S` thay cho Apache QA.
2. **Phân biệt Server Readiness với Process Completion:**
   - Khi chạy CLI QA trọn gói trong 1 phiên, luôn dùng `invoke-qa-session.ps1` (tự động start -> theo dõi PID sở hữu -> readiness check có timeout -> chạy test -> thu chứng cứ -> `finally` dọn dẹp).
   - Khi cần giữ server chạy qua nhiều bước cho kiểm thử trình duyệt/Lighthouse: dùng `start-env.ps1 -KeepAlive` ở tác vụ nền `IsDaemon`, **lập tức chạy `wait-env-ready.ps1 -TimeoutSec 30` ở lệnh độc lập**, tuyệt đối không kết thúc lượt chờ daemon exit; không tạo nhiều server QA trùng lặp (dùng `-ReuseExisting` nếu đang có server khỏe).
3. **Sở hữu tiến trình & Bảo vệ cổng `3306`:** Chỉ dừng các PID `mysqld.exe`/`httpd.exe` do QA tạo ra (khớp `.agents\remediation\.runtime` trong `env.state.json`), không bao giờ đụng cổng `3306` hoặc tiến trình hệ thống khác.
4. **Không đánh dấu `verified`/`verified_local`** nếu chưa có chứng cứ chạy thực tế và `validate-ledger.ps1` thông qua.

## Kiến trúc Vòng đời 6 bước chuẩn

1. **Khởi động bất đồng bộ (`start-env.ps1`):** Sinh `mysqld.exe` (13307) và `httpd.exe` (18080) ở nền.
2. **Theo dõi sở hữu & PID (`env.state.json`):** Ghi `sessionId`, `launcherPid`, `mysqldPid`, `httpdPid`, `trackedPids`, `expectedArgs`.
3. **Kiểm tra sẵn sàng giới hạn thời gian (`wait-env-ready.ps1 -TimeoutSec 30`):** Thăm dò tiến trình còn sống, kết nối TCP `13307`/`18080`, và `HTTP 200` tại `/health.php` (`{"status":"ok","db":"ok"}`); in đuôi log và thoát `exit 1` nếu quá hạn.
4. **Chạy kiểm thử độc lập:** Thực thi `run-qa.ps1`, Lighthouse hoặc `browser` subagent trên server đã sẵn sàng.
5. **Thu thập chứng cứ:** Ghi kết quả cấu trúc (`QA_SESSION_EVIDENCE` / `evidence/*.md`).
6. **Dọn dẹp trong khối `finally` (`stop-env.ps1` + `manage_task kill` nếu dùng daemon):** Chỉ tắt PID thuộc quyền sở hữu và kiểm tra giải phóng cổng `13307`/`18080`.

## Lệnh chuẩn (Single-Shot CLI QA — Khuyến nghị mặc định)

```powershell
# Chạy trọn gói 6 bước có cleanup trong finally (Syntax | Diff | Smoke | Full | MutationCheck)
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\invoke-qa-session.ps1 -ResetDb -Mode Full -LedgerTarget LocalQA

# Kiểm tra cổng Release Candidate (Staging hoặc PublicProd)
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\invoke-qa-session.ps1 -ResetDb -Mode Full -LedgerTarget Staging
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\validate-ledger.ps1 -Target Schema
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\validate-ledger.ps1 -Target LocalQA
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\validate-ledger.ps1 -Target Staging
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\validate-ledger.ps1 -Target PublicProd -StrictRelease

# Kèm đo Lighthouse (nếu có Chrome/lighthouse local)
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\invoke-qa-session.ps1 -ResetDb -Mode Full -LedgerTarget LocalQA -RunLighthouse
```

## Lệnh thủ công khi giữ Server cho Browser / Debug đa tác vụ

```powershell
# 1. Khởi động daemon giữ sống có giới hạn (chỉ dùng nếu cần tách tác vụ trình duyệt)
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\start-env.ps1 -ResetDb -KeepAlive -MaxKeepAliveSec 1800

# 2. Kiểm tra readiness độc lập ngay (không chờ daemon thoát)
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\wait-env-ready.ps1 -TimeoutSec 30

# 3. Chạy kiểm thử / Migration / Ledger độc lập khi server đã ENV_READY
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\run-qa.ps1 -Mode Full -LedgerTarget LocalQA
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\run-qa.ps1 -Mode MutationCheck
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\validate-ledger.ps1 -Target LocalQA

# 4. Bắt buộc dừng sạch cả daemon task (manage_task kill) và tiến trình sở hữu
powershell -NoProfile -ExecutionPolicy Bypass -File .agents\skills\project-qa\scripts\stop-env.ps1
```

## Tài liệu tham chiếu

- Chi tiết PHP/Apache/MySQL cô lập: `references/php-mysql-checklist.md`
- Kiểm thử trình duyệt & viewport di động: `references/android-adapter.md`
