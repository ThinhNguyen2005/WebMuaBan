# WP-05 — SCC/cycle evidence

## Phạm vi và cách tái lập

Chạy `python evidence/WP-05/graph/analyze_graph.py`. Script dùng hàng CALLS trong `module_edges.json` và IMPORTS trong `import_edges.json`; module key theo `module()` trong script; SCC được tính bằng Kosaraju. Snapshot index: `index_status.json`, `2026-12-22T13:25:38Z`. Đây là cạnh static do index trả về; SCC không tự chứng minh một chu trình đệ quy runtime.

| Đồ thị file | Nút/cặp cạnh | SCC có chu trình |
|---|---:|---:|
| CALLS | 96 / 264 | 3 |
| IMPORTS | 52 / 47 | 0 |
| CALLS + IMPORTS | 97 / 270 | 3 |

Tính riêng sau khi gom endpoints theo module: CALLS có 1 SCC chu trình gồm 20 module; IMPORTS có 0 SCC chu trình. SCC module CALLS rộng hơn các cụm file vì gộp quan hệ ở nhiều file.

## SCC file-level và source verification

**CALLS SCC 9 file (cạnh static, runtime chưa xác minh):** graph báo `Container.php → HomeController.php` và chiều ngược; tương tự Container với `ProductController`, `UserController` và các model `ProductModel`, `CategoryModel`, `UserModel`, `OrderModel`, `NotificationModel`. Source xác minh Container đăng ký factories tại `Container.php:105`, `122–155`, `169–178`. Candidate controller/model files không có lời gọi `Container`/service locator; các model lấy kết nối qua `Database::getInstance()`. `NotificationModel.php:6` chỉ nhắc Container trong comment. Không xác minh được cạnh ngược, vì vậy không kết luận có runtime cycle và không đề xuất cut dựa trên SCC này.

**CALLS SCC CartController ↔ OrderLifecycleService (2 file, conditional two-way, không recursive):** `CartController.php:86–87`, `:104–105` gọi service `expireStaleReservations()` trong thao tác giỏ. Chiều kia là phương thức `OrderLifecycleService::reorder()` tại khoảng `:215` require/tạo `CartController`, rồi gọi `addToCart()` tại khoảng `:269` và `getCartItemCount()` sau đó. Hai chiều đều là source thực, nhưng thuộc các phương thức/entry flow khác nhau; đây không phải bằng chứng một lời gọi tự lặp vô hạn. Cut nhỏ nhất nếu muốn bỏ coupling: trong `reorder()`, thay controller bằng thao tác `CartModel` tương đương hoặc tách port/callback giỏ; giữ chiều controller → lifecycle service cho cleanup reservations.

**CALLS SCC auth_helper ↔ Auth (2 file, conditional two-way):** `auth_helper.php:7` require Auth; helper `getAuth()`/`isLoggedIn()` tạo `Auth` (`:15`, `:24`). Chiều ngược có thật nhưng được guard: `Auth.php:609–611` chỉ gọi `log_user_action()` nếu `function_exists`; helper định nghĩa hàm có guard `!function_exists` tại `auth_helper.php:433–434`. Đây là coupling có điều kiện, không recursion. Cut nhỏ nhất là chuyển audit function ra logger/service riêng để cả hai phía phụ thuộc vào đó, đồng thời giữ function_exists/fallback guards cho compatibility.

## Import và kế thừa

IMPORTS file-level SCC = 0; module-level SCC = 0. Lệnh `rg -n -i '^\s*(abstract |final )?class .* (extends|implements) ' app -g '*.php'` chỉ thấy `app/Controllers/cart/CartController.php:15: class StockException extends \\Exception`. Đây là kế thừa từ class PHP bên ngoài; không phải inheritance cycle trong repo.

## Kết luận cắt

Source xác nhận hai chiều có điều kiện ở CartController ↔ OrderLifecycleService và auth_helper ↔ Auth; cả hai là coupling giữa flow riêng biệt/guarded, không tự chứng minh recursion. SCC Container chưa có cạnh ngược được xác minh. Không sửa runtime trong WP-05.
