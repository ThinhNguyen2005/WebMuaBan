# Feature Map — WebMuaBanDoCu (Kiến trúc Modular Monolith sau Core Rebuild)

Bản đồ điều hướng xuyên suốt **Entry/Public -> Router & PolicyMiddleware -> View/JS -> Controller -> Service -> Model -> InnoDB MySQL -> External -> Tests** cho 14 tính năng (`FT-01`..`FT-14`), đồng bộ với trạng thái **RELEASE CANDIDATE FREEZE (`RELEASE_CANDIDATE_READY_FOR_OWNER_ACTION`)** sau `WP-1`..`WP-13` và xác thực trên Docker Staging + Ubuntu 24.04 CI (`82/83` `verified`/`verified_staging`, chỉ còn `1` blocker bên ngoài `F-20.1` / `EXT-01`).

## Kiến trúc luồng Request chuẩn hóa

```mermaid
flowchart LR
    Browser["Browser / JS (24 files)"] --> Apache["Apache DocumentRoot = public/ (.htaccess deny ^app/Models & dotfiles)"]
    Apache -->|"Static assets / health"| Static["public/{assets,uploads,health.php}"]
    Apache -->|"Non-files / Rewrite"| Front["public/index.php (robots.txt, sitemap.xml)"]
    Apache -->|"Admin console"| AdminFront["public/admin/index.php (requireAdmin)"]
    Front --> Router["app/Core/Router.php + PolicyMiddleware (7 policies)"]
    Router -->|"POLICY_WEBHOOK_VNPAY"| Webhook["create_payment / ipn / return -> Services"]
    Router -->|"POLICY_CRON_TOKEN"| Cron["expire_orders_cron / check_abandoned_carts_cron / send_notifications_cron"]
    Router -->|"Controller & API routes"| Ctrl["app/Controllers/**"]
    Ctrl --> Svc["app/Services/{CheckoutOrder,PaymentConfirmation,OrderLifecycle,Notification,FirebaseAuth}Service"]
    Ctrl --> Model["app/Models/** (DB-only, 0 HTTP endpoints)"]
    Svc --> Model
    Model --> DB[("MySQL 28 bảng InnoDB, 18 FKs")]
```

## Chỉ mục 14 Tính năng

| ID | Tính năng | Entry & Policy | Controller / Service / Model | Database (`InnoDB`) | Tích hợp & Kiểm thử | Trạng thái |
| --- | --- | --- | --- | --- | --- | --- |
| [FT-01](features/FT-01.md) | Core, Front Controller & Docker | `public/index.php`, `health.php`, `Dockerfile` (`php:8.3`), `docker-compose.staging.yml` | `Router`, `PolicyMiddleware`, `Autoloader`, `Container`, `Database`, `helpers.php` | 28 bảng InnoDB, migration `002` & `003` | Apache `DocumentRoot=public/`, `.github/workflows/ci.yml` (Ubuntu 24.04 PASS), Docker Staging PASS (`RA-06`/`RA-06.4`), `ArchitectureBoundariesTest` | `VERIFIED_STAGING` |
| [FT-02](features/FT-02.md) | Auth, OAuth & Reset Pass | `/login`, `/register`, `/api/auth/firebase`, `/reset-password` | `UserController`, `FirebaseAuthController`, `PasswordResetController`, `Auth`, `EmailService` | `users`, `remember_tokens`, `password_resets`, `rate_limits`, `user_logs` | Firebase PHP SDK `^8.0`, SHA-256 reset hash, `SameSite=Lax`, `SecurityBoundariesTest` | `VERIFIED_STAGING` (`EXT-01` xoay vòng secret & test live Firebase/SMTP) |
| [FT-03](features/FT-03.md) | Hồ sơ & Avatar | `/profile`, `/api/profile/update` (`AUTH_USER_CSRF`) | `ProfileUserController`, `UserModel` | `users`, `public/assets/uploads/avatars/` | GD re-encode `saveUploadedImage()`, `resolveContainedPath()`, `SecurityBoundariesTest` | `VERIFIED_STAGING` |
| [FT-04](features/FT-04.md) | Catalog, Shop & Tìm kiếm | `/`, `/products`, `/product`, `/categories`, `/search`, `/api/search` | `HomeController`, `FrontendProductController`, `ExtraController`, `SearchAPI`, `ProductModel`, `CategoryModel`, `Search` | `products` (`idx_products_status_*`), `categories`, `product_images`, `carts` | SEO JSON-LD, `/sitemap.xml`, `/robots.txt`, `assetUrl()`, `ProductionQualityTest`, Lighthouse & Docker Staging E2E | `VERIFIED_STAGING` |
| [FT-05](features/FT-05.md) | Đăng bán & Tin đăng C2C | `/sell`, `/my-products`, `/api/sell/create`, `/api/my-products` (`AUTH_USER_CSRF`) | `SellController`, `ProductUserController`, `ProductController` | `products`, `product_images`, `product_status_logs`, `order_items` | `slugifyVietnamese()`, re-moderate `pending` on edit, `FunctionalFlowsTest` | `VERIFIED_STAGING` |
| [FT-06](features/FT-06.md) | Giỏ hàng & Bộ đếm | `/cart`, `/api/cart` (`AUTH_USER_CSRF`), `/api/cart/count` | `CartController`, `CartCountAPI`, `CartModel` | `carts`, `cart_items`, `products` | Chặn tự mua & vượt tồn, `visibilityState` polling, `PaymentAndInventoryTest` | `VERIFIED_STAGING` |
| [FT-07](features/FT-07.md) | Checkout, Địa chỉ & Coupon | `/checkout`, `/vouchers`, `/app/Controllers/admin/CouponController.php` | `CheckoutOrderService`, `CouponController`, `CouponModel` | `coupons` (`InnoDB`), `carts`, `cart_items`, `orders` | Provinces Open API v2, lock `FOR UPDATE` coupon, `PaymentAndInventoryTest` | `VERIFIED_STAGING` |
| [FT-08](features/FT-08.md) | Thanh toán VNPay & Hoàn tiền | `/payment/vnpay/{create,return}`, `/webhooks/vnpay/ipn`, `query/refund` | `create_payment.php`, `return.php`, `ipn.php`, `CheckoutOrderService`, `PaymentConfirmationService` | `orders`, `order_items`, `products`, `coupons` | VNPay HMAC-SHA512 + `vnp_Amount === total*100`, `PaymentAndInventoryTest`, `OrderPaymentInvariantsTest` | `VERIFIED_STAGING` (`EXT-01` & chưa test cổng VNPay Sandbox thật bên ngoài) |
| [FT-09](features/FT-09.md) | Đơn hàng, Hủy & Đặt lại | `/orders`, `/order-details`, `/api/orders/{cancel,reorder}` (`AUTH_USER_CSRF`) | `OrderController`, `OrderLifecycleService`, `OrderModel` | `orders` (ENUM chuẩn + invoice columns), `order_items`, `products` | Hoàn tồn kho nguyên tử khi hủy COD, `FunctionalFlowsTest`, `OrderPaymentInvariantsTest` | `VERIFIED_STAGING` |
| [FT-10](features/FT-10.md) | Đánh giá & Xếp hạng | `/product`, `/api/reviews/{list,create}` | `LoadReviewsController`, `SendReviewController` | `review_products`, `orders`, `order_items` | Verified buyer `EXISTS` query, XSS escape + IME Enter, `CsrfAndXssTest` | `VERIFIED_STAGING` |
| [FT-11](features/FT-11.md) | Chat Widget & Hộp thư Admin | `ChatWidget.php`, `ChatView.php`, `/api/chat/{messages,send,update,delete}` | `GetMessagesController`, `SendMessageController`, `UpdateMessageController`, `DeleteMessageController` | `box_chat`, `messages`, `users` | CSRF + `URLSearchParams` + `visibilityState` polling, `CsrfAndXssTest` | `VERIFIED_STAGING` |
| [FT-12](features/FT-12.md) | Thông báo, Hàng đợi & Cron | `/notifications`, `/api/notifications*`, `/cron/*` (`CRON_TOKEN`) | `NotificationService`, `NotificationController`, `NotificationAPI`, `NotificationModel`, `AbandonedCartService` | `notifications`, `notification_reads`, `notification_queue/templates/settings` (`InnoDB`) | Broadcast read isolation, `FOR UPDATE` queue lock, `FunctionalFlowsTest` | `VERIFIED_STAGING` (SMTP thực tế chờ cấu hình runtime) |
| [FT-13](features/FT-13.md) | Admin Console & Nhật ký | `/admin`, `/api/admin/products/{moderate,detail}`, `/api/admin/dashboard-metrics` | `AdminProductApiController`, `AdminController`, `DashboardController`, `QuanLyTaiKhoanController` | `users`, `products`, `orders`, `admin_action_logs`, `user_logs` | DB-verified `requireAdmin()`, `<dialog closedby="any">`, `ArchitectureBoundariesTest` | `VERIFIED_STAGING` |
| [FT-14](features/FT-14.md) | Theme, Banner, Sự kiện & SEO | `/app/View/admin/ThemeCustomizationView.php`, `/robots.txt`, `/sitemap.xml` | `ThemeController`, `ThemeModel`, `FrontendThemeRenderer`, `AdminThemeRenderer` | `admin_theme_settings`, `admin_banner_images`, `admin_theme_events`, `theme_presets` (`InnoDB`) | `getCanonicalOrigin()`, `:where` contrast, `assetUrl()`, `ProductionQualityTest`, Docker Staging E2E | `VERIFIED_STAGING` |
