# Lộ trình khắc phục (Remediation Roadmap)

Mỗi Work Package (`WP`) phải thực hiện theo chu kỳ: tái hiện lỗi trước (`failing test`), sửa tối thiểu đúng nguyên nhân gốc, xác minh test mục tiêu + hồi quy kề cận, kiểm chứng qua HTTP/trình duyệt thực tế và cập nhật `findings.jsonl` + `NEXT.md`.

| WP | Tên gói công việc | Findings bao phủ | Kiểm chứng chính |
| --- | --- | --- | --- |
| **WP-0** | Thiết lập nền tảng, Feature Map, Sổ cái & Skills TDD | Infra, Docs, `project-qa`, `remediation-next`, `vendor/` | `preflight.ps1`, `start-env.ps1`, `stop-env.ps1`, `validate-ledger.ps1`, subagent RED/GREEN |
| **WP-1** | Phân quyền, RCE Upload, Bảo mật Secret/PII & Hardening Session | `F-01.1`..`F-01.8`, `F-02.1`..`F-02.3`, `F-03.1`..`F-03.3`, `F-07.1`..`F-07.4`, `F-14.2` | `tests/SecurityBoundariesTest.php` + HTTP probe `127.0.0.1:18080` |
| **WP-2** | CSRF thống nhất, Ép phương thức HTTP & Khắc phục XSS | `F-04.1`, `F-05.1`, `F-05.2`, `F-05.3` | `tests/CsrfAndXssTest.php` + kiểm tra DOM/payload qua HTTP |
| **WP-3** | Toàn vẹn CSDL, Schema, Transaction, Thanh toán, Tồn kho & Coupon | `F-06.1`..`F-06.4`, `F-08.1`, `F-08.2` | `data/migrations/002_production_remediation.sql` + `tests/PaymentAndInventoryTest.php` |
| **WP-4** | Sửa luồng người dùng hỏng, UI giả lập & Lỗi runtime PHP/JS | `F-09.1`..`F-09.3`, `F-10.1`, `F-10.2`, `F-11.1`, `F-11.2`, `F-12.1`, `F-12.2`, `F-13.2` | `tests/FunctionalFlowsTest.php` + `node --check` |
| **WP-5** | Dọn kiến trúc MVC, Tách Model khỏi HTTP, Build Docker & CI | `F-13.1`, `F-14.1`, `F-17.1`, `F-17.2`, `F-19.1` | Route regression + `tests/run_all.php` + kiểm tra Apache deny `app/Models/` + `.github/workflows/ci.yml` |
| **WP-6** | Hiệu năng, Accessibility, Modern Web Guidance & SEO | `F-15.1`..`F-15.3`, `F-16.1`, `F-16.2`, `F-18.1` | `modern-web-guidance` delta scan + HTTP checks (`robots.txt`, `sitemap.php`, meta/JSON-LD) |
| **WP-7** | Kiểm thử E2E trình duyệt thật, Đánh giá độc lập & Release Gate | Toàn bộ `F-01`..`F-19` (`F-20.1` giữ `blocked_external` `EXT-01`) | `run-qa.ps1 -Mode Full` + `browser` subagent (`Model: "flash"`) + re-index `codebase-memory-mcp` + `research` audit reconciliation |
