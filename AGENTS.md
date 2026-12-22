# Quy tắc làm việc của repo

Trước khi nhận task, đọc `.agents/FEATURE_MAP.md`, `.agents/REGRESSIONS.md` và tài liệu feature liên quan trong `.agents/features/`. Khi bắt đầu sửa, mở đúng mã nguồn, route và kiểm thử được nêu; tìm `AGENTS.md` lồng trong thư mục sở hữu trước khi ghi file.

## Vai trò và phối hợp

- Project Manager chỉ quản lý task: giao mọi thay đổi code/fix cho worker dùng `gpt-6-luna` với reasoning `high`, nêu phạm vi, ràng buộc, bằng chứng và tiêu chí nghiệm thu. Nếu model/reasoning này không khả dụng, báo blocker và hỏi cách tiếp tục. PM tự kiểm tra kết quả theo hành vi người dùng, không dựa riêng vào báo cáo worker; nếu thiếu tiêu chí thì gửi lại để sửa.
- Worker chỉ sửa phần được giao. Kiểm tra `git status`/diff trước và sau; giữ nguyên thay đổi có sẵn của người khác, dữ liệu, migration và file ngoài phạm vi. Nêu rõ đường dẫn bằng chứng, lệnh kiểm tra, kết quả và giới hạn.
- Không commit hoặc áp dụng thay đổi dữ liệu production nếu task không yêu cầu.

## Cách sửa và xác minh

- Áp dụng Ponytail: giải pháp nhỏ nhất hoàn chỉnh; không thêm abstraction hoặc prose không cần thiết. Lỗi lặp lại cần được ngăn bằng kiểm thử/linter phù hợp trước khi thêm quy tắc dài.
- Với code: trước khi sửa, kiểm tra caller, route, asset/link, data shape, quyền và CSRF liên quan. Sau sửa, chạy đúng kiểm thử mục tiêu và kiểm thử tổng khi phù hợp; không tuyên bố đã pass nếu lệnh chưa chạy.
- Với UI: kiểm tra nội dung, responsive, keyboard/focus, lỗi/rỗng/đang tải và tải asset thực tế. Kiểm tra version/cache của CSS/JS.
- Cập nhật `.agents/REGRESSIONS.md` khi xác nhận lỗi tái diễn hoặc thêm kiểm tra ngăn lỗi. Chỉ gỡ mục khi điều kiện xóa trong mục đó đã được chứng minh.

## Khám phá kiến trúc

Dùng skill `codebase-memory` cho truy vấn cấu trúc khi index phù hợp; xác nhận mọi kết luận trọng yếu bằng đúng source/test. Nếu tool/index không dùng được hoặc PHP template/dynamic behavior không được bao phủ, dùng `rg` và đọc file/route trực tiếp; không coi kết quả rỗng là bằng chứng không có. Với coding/design task, đọc và áp dụng `D:/APP/skill-coder/evidence/rules/routing.md` cùng skill DESIGN phù hợp. Không thay đổi global rules từ task repo này.

## Repo cụ thể

- Giao diện quản trị chính: `public/admin/index.php`, bảy mục tại `app/View/admin/layouts/AdminSidebar.php`.
- API/POST phải giữ server-side authorization và CSRF theo route/policy trong `app/Core/Router.php`; không coi ẩn nút là kiểm soát quyền.
- Đường dẫn UI, tính năng đang chạy và suite kiểm thử được ghi trong `.agents/FEATURE_MAP.md`, `.agents/features/` và `.agents/REGRESSIONS.md`; các tài liệu này là bản đồ hỗ trợ, phải kiểm tra source hiện tại trước khi đổi.
- Không có pre-commit hook bắt buộc được cấu hình bởi file này. Đây là hướng dẫn dự án, không phải cơ chế enforcement tự động.
