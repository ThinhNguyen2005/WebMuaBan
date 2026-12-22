<?php
if (!defined('BASE_URL')) {
    require_once __DIR__ . '/../../../config/config.php';
}
require_once APP_PATH . '/Controllers/auth_helper.php';

function footer()
{
    static $footerRendered = false;
    if ($footerRendered) return;
    $footerRendered = true;
    ?>
    <footer class="footer" id="site-footer">
        <div class="footer-layout">
            <div class="footer-photo" role="img" aria-label="Góc nhà xanh với sản phẩm WebMuaBan"></div>
            <div class="footer-main">
                <section class="footer-newsletter" aria-labelledby="footer-newsletter-title">
                    <div>
                        <h2 id="footer-newsletter-title">Nhận tin từ WebMuaBan</h2>
                        <p>Nhận tin về sản phẩm mới và ưu đãi của WebMuaBan.</p>
                    </div>
                    <form class="footer-newsletter-form" action="<?= htmlspecialchars(BASE_URL . 'api/newsletter/subscribe', ENT_QUOTES, 'UTF-8') ?>" method="post">
                        <?= csrfField() ?>
                        <label class="visually-hidden" for="footer-newsletter-email">Địa chỉ email</label>
                        <input id="footer-newsletter-email" name="email" type="email" autocomplete="email" maxlength="254" placeholder="Địa chỉ email" required>
                        <button type="submit">Đăng ký</button>
                        <p class="footer-newsletter-status" role="status" aria-live="polite"></p>
                    </form>
                </section>
                <div class="footer-grid">
                    <section class="footer-column">
                        <h2>Về chúng tôi</h2>
                        <p>WebMuaBan tuyển chọn đồ gia dụng và vật dụng sống xanh, đẹp và tiện dụng cho mỗi ngày.</p>
                        <div class="social-links" aria-label="Mạng xã hội">
                            <a href="https://www.facebook.com/Duckerrrrrrr" class="social-link" aria-label="Facebook"><i aria-hidden="true" class="fab fa-facebook-f"></i></a>
                            <a href="https://dichvietduc2005.github.io/NhomTamAt/" class="social-link" aria-label="GitHub"><i aria-hidden="true" class="fab fa-github"></i></a>
                            <a href="https://www.youtube.com/@nguyenthinh7643" class="social-link" aria-label="YouTube"><i aria-hidden="true" class="fab fa-youtube"></i></a>
                        </div>
                    </section>
                    <section class="footer-column">
                        <h2>Liên kết nhanh</h2>
                        <ul class="footer-links">
                            <li><a href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>">Trang chủ</a></li>
                            <li><a href="<?= htmlspecialchars(BASE_URL . 'articles', ENT_QUOTES, 'UTF-8') ?>">Câu chuyện</a></li>
                            <li><a href="<?= htmlspecialchars(BASE_URL . 'products', ENT_QUOTES, 'UTF-8') ?>">Sản phẩm</a></li>
                            <li><a href="<?= htmlspecialchars(BASE_URL . 'promotions', ENT_QUOTES, 'UTF-8') ?>">Ưu đãi</a></li>
                        </ul>
                    </section>
                    <section class="footer-column">
                        <h2>Danh mục</h2>
                        <ul class="footer-links">
                            <li><a href="<?= htmlspecialchars(BASE_URL . 'products', ENT_QUOTES, 'UTF-8') ?>">Đồ gia dụng</a></li>
                            <li><a href="<?= htmlspecialchars(BASE_URL . 'products', ENT_QUOTES, 'UTF-8') ?>">Vật dụng sống xanh</a></li>
                            <li><a href="<?= htmlspecialchars(BASE_URL . 'products', ENT_QUOTES, 'UTF-8') ?>">Trang trí nhà cửa</a></li>
                        </ul>
                    </section>
                    <section class="footer-column">
                        <h2>Liên hệ</h2>
                        <div class="contact-info" id="contact" tabindex="-1">
                            <p class="contact-item">Phường 12, Hồ Chí Minh</p>
                            <p class="contact-item"><a href="tel:0945554902">0945554902</a></p>
                            <p class="contact-item"><a href="mailto:nguyenthinhk52005@gmail.com">nguyenthinhk52005@gmail.com</a></p>
                            <p class="contact-item">Thứ 2 - Chủ nhật: 8:00 - 22:00</p>
                        </div>
                    </section>
                </div>
            </div>
        </div>
        <div class="footer-legal"><p>&copy; <?= date('Y') ?> WebMuaBan. Tất cả quyền được bảo lưu.</p></div>
    </footer>
    <a class="contact-float" href="#contact" aria-label="Liên hệ WebMuaBan">Liên hệ</a>
    <script>
    document.querySelectorAll('.footer-newsletter-form').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        const status = form.querySelector('.footer-newsletter-status');
        button.disabled = true;
        status.textContent = 'Đang lưu đăng ký…';
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin' });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Không thể lưu đăng ký lúc này.');
            status.textContent = 'Đã ghi nhận đăng ký email.';
            form.reset();
        } catch (error) {
            status.textContent = error.message || 'Không thể lưu đăng ký lúc này. Hãy thử lại.';
        } finally {
            button.disabled = false;
        }
    }));
    </script>
    <?php
}

function renderFooter()
{
    footer();
}
