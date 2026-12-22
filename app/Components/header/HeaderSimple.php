<?php
// HeaderSimple.php - Simple and clean header design
// No need to require config.php as it's already loaded when Header.php is included

function renderHeaderSimple($pdo, $categories = [], $cart_count = 0, $unread_notifications = 0)
{
    // Display error messages if any
    if (isset($_SESSION['checkout_error_message'])) {
        echo '<div class="alert alert-danger alert-dismissible fade show" role="alert">
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                <strong>Lỗi!</strong> ' . htmlspecialchars($_SESSION['checkout_error_message']) .
            '</div>';
        unset($_SESSION['checkout_error_message']);
    }

    if (isset($_SESSION['error_message'])) {
        echo '<div class="alert alert-danger alert-dismissible fade show" role="alert">
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                <strong>Thông báo!</strong> ' . htmlspecialchars($_SESSION['error_message']) .
            '</div>';
        unset($_SESSION['error_message']);
    }

    $is_logged_in = isset($_SESSION['user_id']);
    ?>

    <!-- Header Simple CSS -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/header-simple.css'), ENT_QUOTES, 'UTF-8'); ?>">

    <header class="header-simple d-lg-none">
        <!-- Header Top Bar: Menu, Logo, Actions -->
        <div class="header-top-bar">
            <div class="header-top-container">
                <!-- Left: Hamburger Menu (Logged-in only) -->
                <div class="header-top-left">
                    <?php if ($is_logged_in): ?>
                        <button class="header-menu-btn" type="button" onclick="toggleHeaderMenu()" aria-label="Menu">
                            <i aria-hidden="true" class="fas fa-bars"></i>
                        </button>
                    <?php endif; ?>
                </div>

                <!-- Center: Logo -->
                <div class="header-top-center">
                    <a href="<?php echo BASE_URL; ?>" class="header-logo" aria-label="Trang chủ WebMuaBan">
                        <i aria-hidden="true" class="fas fa-recycle header-logo-icon"></i>
                        <span class="header-logo-text">WebMuaBan</span>
                    </a>
                </div>

                <!-- Right: Action Buttons -->
                <div class="header-top-right">
                    <div class="header-actions">
                            <?php if ($is_logged_in): ?>
                            <!-- Notifications -->


                            <!-- Cart -->
                            <a href="<?php echo BASE_URL; ?>cart" class="header-icon-btn" title="Giỏ hàng" aria-label="Giỏ hàng">
                                <i aria-hidden="true" class="fas fa-shopping-cart"></i>
                                <span role="status" aria-live="polite" aria-atomic="true" class="header-icon-badge cart-count" style="display: <?php echo $cart_count > 0 ? 'flex' : 'none'; ?>;"><?php echo min((int) $cart_count, 99); ?></span>
                            </a>

                            <!-- Desktop Account Menu -->
                            <div class="dropdown d-none d-lg-block">
                                <button class="header-icon-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Tài khoản">
                                    <i aria-hidden="true" class="fas fa-user-circle"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li>
                                        <h6 class="dropdown-header">
                                            Xin chào<?php echo $_SESSION['user_role'] == 'admin' ? ' admin' : '' ?>,
                                            <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>
                                        </h6>
                                    </li>
                               <?php if ($_SESSION['user_role'] == 'admin'): ?>
                                        <li><a class="dropdown-item"
                                                href="<?php echo BASE_URL; ?>admin/stock">
                                                <i aria-hidden="true" class="fas fa-cogs me-2"></i>Quản lý sản phẩm</a></li>
                                            <?php endif; ?>



                                    <li>
                                        <hr class="dropdown-divider">
                                    </li>
                                    <li>
                                        <form method="POST" action="<?php echo BASE_URL; ?>logout" class="m-0">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generateCSRF(), ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" class="dropdown-item">
                                                <i aria-hidden="true" class="fas fa-sign-out-alt me-2"></i>Đăng xuất
                                            </button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                            <?php else: ?>
                            <!-- Guest: Login/Register Buttons -->
                            <div class="header-auth-buttons">
                                <a href="<?php echo BASE_URL; ?>order-lookup" class="header-btn-login" aria-label="Tra cứu đơn hàng">
                                    <i aria-hidden="true" class="fas fa-sign-in-alt"></i>
                                    <span>Tra cứu đơn hàng</span>
                                </a>
                            </div>
                            <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Header Search Section: Orange Background -->
        <div class="header-search-section">
            <div class="header-search-container">
                <div class="header-search">
                    <form class="header-search-form" method="GET"
                        action="<?php echo BASE_URL; ?>search" id="headerSearchFormElement">
                        <input type="text" class="header-search-input" name="q" placeholder="Tìm sản phẩm..."
                            value="<?php echo isset($_GET['q']) ? htmlspecialchars($_GET['q']) : ''; ?>" autocomplete="off">
                        <button type="button" class="header-search-btn" id="headerSearchBtn" aria-label="Tìm kiếm">
                            <i aria-hidden="true" class="fas fa-search"></i>
                        </button>
                    </form>

                    <!-- Search Suggestions -->
                    <div class="header-search-suggestions" id="searchSuggestions">
                        <!-- Suggestions will be added by JavaScript -->
                    </div>
                </div>
            </div>
        </div>

        <!-- Mobile Menu Sidebar (Logged-in only) -->
        <?php if ($is_logged_in): ?>
            <div class="header-menu-dropdown" id="headerMenuDropdown" onclick="closeHeaderMenu(event)">
                <div class="header-menu-sidebar" onclick="event.stopPropagation()">
                    <div class="header-menu-content">
                        <!-- User Info -->
                        <div class="header-menu-user">
                            <div class="header-menu-user-name">
                                        <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>
                            </div>
                            <div class="header-menu-user-email">
                             <?php echo htmlspecialchars($_SESSION['user_email'] ?? ''); ?>
                            </div>
                        </div>

                        <!-- Menu List -->
                        <ul class="header-menu-list">
                                    <?php if ($_SESSION['user_role'] == 'admin'): ?>
                                <li class="header-menu-item">
                                    <a href="<?php echo BASE_URL; ?>admin/stock" class="header-menu-link">
                                        <i aria-hidden="true" class="fas fa-cogs"></i>
                                        <span>Quản lý sản phẩm</span>
                                    </a>
                                </li>
                                    <?php endif; ?>



                            <li class="header-menu-divider"></li>
                            <li class="header-menu-item">
                                <form method="POST" action="<?php echo BASE_URL; ?>logout" class="m-0">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generateCSRF(), ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="submit" class="header-menu-link w-100 border-0 bg-transparent text-start">
                                        <i aria-hidden="true" class="fas fa-sign-out-alt"></i>
                                        <span>Đăng xuất</span>
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </header>

    <!-- JavaScript for Header -->
    <script>
        function toggleHeaderMenu() {
            const dropdown = document.getElementById('headerMenuDropdown');
            if (dropdown) {
                dropdown.classList.toggle('show');
            }
        }

        function closeHeaderMenu(event) {
            if (event.target.id === 'headerMenuDropdown') {
                const dropdown = document.getElementById('headerMenuDropdown');
                if (dropdown) {
                    dropdown.classList.remove('show');
                }
            }
        }

        // Close menu on escape key
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                const dropdown = document.getElementById('headerMenuDropdown');
                if (dropdown && dropdown.classList.contains('show')) {
                    dropdown.classList.remove('show');
                }
            }
        });

        // Search Expand Animation (Mobile)
        const searchForm = document.querySelector('.header-search-form');
        const searchInput = document.querySelector('.header-search-input');
        const searchBtn = document.getElementById('headerSearchBtn');
        const formElement = document.getElementById('headerSearchFormElement');

        if (searchForm && searchInput && searchBtn && formElement) {
            const isMobile = () => window.innerWidth <= 767;

            // Click button to toggle search expand or submit form
            searchBtn.addEventListener('click', function (e) {
                if (isMobile()) {
                    if (!searchForm.classList.contains('active')) {
                        e.preventDefault();
                        e.stopPropagation();
                        searchForm.classList.add('active');
                        setTimeout(() => searchInput.focus(), 100);
                    } else if (searchInput.value.trim()) {
                        // If already expanded and has text, submit form
                        formElement.submit();
                    }
                } else {
                    // On desktop, always submit
                    if (searchInput.value.trim()) {
                        formElement.submit();
                    }
                }
            });

            // Allow Enter key to submit form
            searchInput.addEventListener('keypress', function (e) {
                if (e.key === 'Enter' && this.value.trim()) {
                    formElement.submit();
                }
            });

            // Focus input to expand
            searchInput.addEventListener('focus', function () {
                if (isMobile()) {
                    searchForm.classList.add('active');
                }
            });

            // Blur to collapse (only on mobile and no input value)
            searchInput.addEventListener('blur', function () {
                if (isMobile() && !this.value.trim()) {
                    setTimeout(() => {
                        searchForm.classList.remove('active');
                    }, 200);
                }
            });

            // Close search on escape (if empty)
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && isMobile() && searchForm.classList.contains('active')) {
                    if (!searchInput.value.trim()) {
                        searchForm.classList.remove('active');
                        searchInput.blur();
                    }
                }
            });

            // Handle window resize
            window.addEventListener('resize', function () {
                if (window.innerWidth > 767) {
                    searchForm.classList.remove('active');
                }
            });
        }

        // Hide header on scroll down, show on scroll up
        let lastScrollTop = 0;
        const header = document.querySelector('.header-simple');
        let scrollThreshold = 100; // Scroll threshold in pixels

        if (header) {
            window.addEventListener('scroll', function () {
                const scrollTop = window.pageYOffset || document.documentElement.scrollTop;

                if (scrollTop > scrollThreshold) {
                    // Scrolled past threshold
                    if (scrollTop > lastScrollTop) {
                        // Scrolling down - hide header
                        header.classList.add('header-hidden');
                    } else {
                        // Scrolling up - show header
                        header.classList.remove('header-hidden');
                    }
                } else {
                    // Near top - always show header
                    header.classList.remove('header-hidden');
                }

                lastScrollTop = scrollTop <= 0 ? 0 : scrollTop;
            }, false);
        }
    </script>

    <!-- JS files are loaded in HeaderFull.php to avoid duplicates -->

    <?php
}
