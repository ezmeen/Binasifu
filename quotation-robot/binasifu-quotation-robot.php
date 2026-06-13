<?php
/**
 * Plugin Name: BinaSifu Quotation Robot
 * Plugin URI: https://binasifu.com/quotation-robot/
 * Description: Adds a login-protected Quotation Robot page at /quotation-robot/ using the [binasifu_quotation_robot] shortcode.
 * Version: 1.0.0
 * Author: BinaSifu
 * Text Domain: binasifu-quotation-robot
 */

if (!defined('ABSPATH')) {
    exit;
}

define('BINASIFU_QR_VERSION', '1.0.0');
define('BINASIFU_QR_USERNAME', 'admin');
define('BINASIFU_QR_PASSWORD_HASH', '$2y$12$BuxYSmjpNDzdC97TZT8tnOTUri6ho/NQWEtbF1Ci5SXqQsLmS1dQS');
define('BINASIFU_QR_COOKIE', 'binasifu_quotation_robot_auth');
define('BINASIFU_QR_COOKIE_TTL', 6 * HOUR_IN_SECONDS);
define('BINASIFU_QR_MAX_FAILED_ATTEMPTS', 5);
define('BINASIFU_QR_LOCKOUT_TTL', 15 * MINUTE_IN_SECONDS);

register_activation_hook(__FILE__, 'binasifu_qr_activate');
add_action('init', 'binasifu_qr_register_shortcode');
add_action('template_redirect', 'binasifu_qr_handle_request');
add_action('wp_enqueue_scripts', 'binasifu_qr_enqueue_assets');
add_action('wp_head', 'binasifu_qr_add_noindex_meta');

/**
 * Create the public Quotation Robot page during plugin activation.
 */
function binasifu_qr_activate()
{
    $existing_page = get_page_by_path('quotation-robot');

    if ($existing_page instanceof WP_Post) {
        if (strpos((string) $existing_page->post_content, '[binasifu_quotation_robot]') === false) {
            wp_update_post([
                'ID' => $existing_page->ID,
                'post_content' => trim($existing_page->post_content . "\n\n[binasifu_quotation_robot]"),
            ]);
        }

        return;
    }

    wp_insert_post([
        'post_title' => 'Quotation Robot',
        'post_name' => 'quotation-robot',
        'post_status' => 'publish',
        'post_type' => 'page',
        'post_content' => '[binasifu_quotation_robot]',
    ]);
}

/**
 * Register the plugin shortcode.
 */
function binasifu_qr_register_shortcode()
{
    add_shortcode('binasifu_quotation_robot', 'binasifu_qr_render_shortcode');
}

/**
 * Handle login and logout before page output starts.
 */
function binasifu_qr_handle_request()
{
    if (isset($_GET['bqr_logout']) && $_GET['bqr_logout'] === '1') {
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

        if (wp_verify_nonce($nonce, 'binasifu_qr_logout')) {
            binasifu_qr_clear_auth_cookie();
        }

        wp_safe_redirect(binasifu_qr_current_url_without_query());
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    $action = isset($_POST['bqr_action']) ? sanitize_text_field(wp_unslash($_POST['bqr_action'])) : '';

    if ($action !== 'login') {
        return;
    }

    $nonce = isset($_POST['bqr_nonce']) ? sanitize_text_field(wp_unslash($_POST['bqr_nonce'])) : '';

    if (!wp_verify_nonce($nonce, 'binasifu_qr_login')) {
        wp_safe_redirect(add_query_arg('bqr_error', 'nonce', binasifu_qr_current_url_without_query()));
        exit;
    }

    $username = isset($_POST['bqr_username']) ? sanitize_text_field(wp_unslash($_POST['bqr_username'])) : '';
    $password = isset($_POST['bqr_password']) ? (string) wp_unslash($_POST['bqr_password']) : '';

    if (binasifu_qr_is_locked_out()) {
        wp_safe_redirect(add_query_arg('bqr_error', 'locked', binasifu_qr_current_url_without_query()));
        exit;
    }

    if ($username === BINASIFU_QR_USERNAME && password_verify($password, BINASIFU_QR_PASSWORD_HASH)) {
        binasifu_qr_clear_failed_attempts();
        binasifu_qr_set_auth_cookie();
        wp_safe_redirect(binasifu_qr_current_url_without_query());
        exit;
    }

    binasifu_qr_record_failed_attempt();
    $error = binasifu_qr_is_locked_out() ? 'locked' : 'credentials';

    wp_safe_redirect(add_query_arg('bqr_error', $error, binasifu_qr_current_url_without_query()));
    exit;
}

/**
 * Check whether the current page contains the Quotation Robot shortcode.
 */
function binasifu_qr_is_shortcode_page()
{
    if (!is_singular()) {
        return false;
    }

    $post = get_post();

    return $post instanceof WP_Post && has_shortcode($post->post_content, 'binasifu_quotation_robot');
}

/**
 * Enqueue styles only on pages that contain the plugin shortcode.
 */
function binasifu_qr_enqueue_assets()
{
    if (!binasifu_qr_is_shortcode_page()) {
        return;
    }

    wp_register_style('binasifu-quotation-robot', false, [], BINASIFU_QR_VERSION);
    wp_enqueue_style('binasifu-quotation-robot');
    wp_add_inline_style('binasifu-quotation-robot', binasifu_qr_css());
}

/**
 * Keep the login-protected Quotation Robot page out of search indexes.
 */
function binasifu_qr_add_noindex_meta()
{
    if (!binasifu_qr_is_shortcode_page()) {
        return;
    }

    echo "<meta name=\"robots\" content=\"noindex,nofollow\">\n";
}

/**
 * Render the login form or the protected dashboard.
 */
function binasifu_qr_render_shortcode()
{
    if (binasifu_qr_is_logged_in()) {
        return binasifu_qr_render_dashboard();
    }

    return binasifu_qr_render_login_form();
}

/**
 * Store a signed, time-limited login cookie.
 */
function binasifu_qr_set_auth_cookie()
{
    $expires = time() + BINASIFU_QR_COOKIE_TTL;
    $token = binasifu_qr_generate_token();
    $payload = BINASIFU_QR_USERNAME . '|' . $expires . '|' . $token;
    $signature = hash_hmac('sha256', $payload, wp_salt('auth'));
    $value = base64_encode($payload . '|' . $signature);

    setcookie(BINASIFU_QR_COOKIE, $value, binasifu_qr_cookie_options($expires));
    $_COOKIE[BINASIFU_QR_COOKIE] = $value;
}

/**
 * Remove the plugin login cookie.
 */
function binasifu_qr_clear_auth_cookie()
{
    setcookie(BINASIFU_QR_COOKIE, '', binasifu_qr_cookie_options(time() - HOUR_IN_SECONDS));
    unset($_COOKIE[BINASIFU_QR_COOKIE]);
}

/**
 * Validate the signed login cookie.
 */
function binasifu_qr_is_logged_in()
{
    if (empty($_COOKIE[BINASIFU_QR_COOKIE])) {
        return false;
    }

    $decoded = base64_decode((string) wp_unslash($_COOKIE[BINASIFU_QR_COOKIE]), true);

    if (!is_string($decoded)) {
        return false;
    }

    $parts = explode('|', $decoded);

    if (count($parts) !== 4) {
        return false;
    }

    [$username, $expires, $token, $signature] = $parts;

    if ($username !== BINASIFU_QR_USERNAME || !ctype_digit($expires) || (int) $expires < time()) {
        return false;
    }

    if (!is_string($token) || strlen($token) < 32) {
        return false;
    }

    $expected = hash_hmac('sha256', $username . '|' . $expires . '|' . $token, wp_salt('auth'));

    return hash_equals($expected, $signature);
}


/**
 * Build secure cookie options supported by modern PHP versions.
 */
function binasifu_qr_cookie_options($expires)
{
    return [
        'expires' => $expires,
        'path' => COOKIEPATH ?: '/',
        'domain' => COOKIE_DOMAIN,
        'secure' => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

/**
 * Generate a random token for each successful login cookie.
 */
function binasifu_qr_generate_token()
{
    if (function_exists('wp_generate_password')) {
        return wp_generate_password(32, false, false);
    }

    return bin2hex(random_bytes(16));
}

/**
 * Get the transient key used for login throttling.
 */
function binasifu_qr_failed_attempt_key()
{
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';

    return 'binasifu_qr_failed_' . md5($ip);
}

/**
 * Check whether the current visitor is temporarily locked out.
 */
function binasifu_qr_is_locked_out()
{
    $attempts = (int) get_transient(binasifu_qr_failed_attempt_key());

    return $attempts >= BINASIFU_QR_MAX_FAILED_ATTEMPTS;
}

/**
 * Record a failed login attempt for basic brute-force protection.
 */
function binasifu_qr_record_failed_attempt()
{
    $key = binasifu_qr_failed_attempt_key();
    $attempts = (int) get_transient($key);

    set_transient($key, $attempts + 1, BINASIFU_QR_LOCKOUT_TTL);
}

/**
 * Clear failed login attempts after a successful login.
 */
function binasifu_qr_clear_failed_attempts()
{
    delete_transient(binasifu_qr_failed_attempt_key());
}

/**
 * Return the current URL without query parameters.
 */
function binasifu_qr_current_url_without_query()
{
    $scheme = is_ssl() ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : wp_parse_url(home_url(), PHP_URL_HOST);
    $path = isset($_SERVER['REQUEST_URI']) ? strtok(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), '?') : '/quotation-robot/';
    $home_host = wp_parse_url(home_url(), PHP_URL_HOST);

    if ($home_host && strtolower($host) !== strtolower($home_host)) {
        $host = $home_host;
    }

    return esc_url_raw($scheme . '://' . $host . $path);
}

/**
 * Render the login form.
 */
function binasifu_qr_render_login_form()
{
    $error = isset($_GET['bqr_error']) ? sanitize_text_field(wp_unslash($_GET['bqr_error'])) : '';
    $message = '';

    if ($error === 'credentials') {
        $message = 'ID atau password tidak betul.';
    } elseif ($error === 'nonce') {
        $message = 'Sesi borang telah tamat. Sila cuba lagi.';
    } elseif ($error === 'locked') {
        $message = 'Terlalu banyak cubaan login. Sila cuba semula selepas 15 minit.';
    }

    ob_start();
    ?>
    <section class="binasifu-qr-card" aria-labelledby="binasifu-qr-login-title">
        <div class="binasifu-qr-brand" aria-label="BinaSifu">
            <span class="binasifu-qr-brand-mark">Q</span>
            <span>BinaSifu Quotation Robot</span>
        </div>
        <h1 id="binasifu-qr-login-title">Log masuk quotation robot</h1>
        <p>Sila masukkan ID admin dan password untuk akses sistem quotation.</p>

        <form class="binasifu-qr-form" method="post" action="<?php echo esc_url(binasifu_qr_current_url_without_query()); ?>" autocomplete="off">
            <?php if ($message !== '') : ?>
                <div class="binasifu-qr-error" role="alert"><?php echo esc_html($message); ?></div>
            <?php endif; ?>

            <input type="hidden" name="bqr_action" value="login">
            <?php wp_nonce_field('binasifu_qr_login', 'bqr_nonce'); ?>

            <label for="bqr_username">
                ID
                <input id="bqr_username" name="bqr_username" type="text" inputmode="text" required autofocus>
            </label>

            <label for="bqr_password">
                Password
                <input id="bqr_password" name="bqr_password" type="password" required>
            </label>

            <button type="submit">Log masuk</button>
        </form>
    </section>
    <?php
    return ob_get_clean();
}

/**
 * Render the protected dashboard placeholder.
 */
function binasifu_qr_render_dashboard()
{
    $logout_url = wp_nonce_url(add_query_arg('bqr_logout', '1', binasifu_qr_current_url_without_query()), 'binasifu_qr_logout');

    ob_start();
    ?>
    <section class="binasifu-qr-card binasifu-qr-dashboard" aria-labelledby="binasifu-qr-dashboard-title">
        <div class="binasifu-qr-topbar">
            <div class="binasifu-qr-brand" aria-label="BinaSifu">
                <span class="binasifu-qr-brand-mark">Q</span>
                <span>BinaSifu Quotation Robot</span>
            </div>
            <a class="binasifu-qr-button" href="<?php echo esc_url($logout_url); ?>">Log keluar</a>
        </div>

        <h1 id="binasifu-qr-dashboard-title">Quotation Robot Dashboard</h1>
        <p>Anda telah log masuk sebagai admin. Modul quotation boleh ditambah dalam plugin WordPress ini.</p>

        <div class="binasifu-qr-grid" aria-label="Quotation robot status">
            <div class="binasifu-qr-panel">
                <strong>Status akses</strong>
                <p>Login admin aktif.</p>
            </div>
            <div class="binasifu-qr-panel">
                <strong>Keselamatan</strong>
                <p>Password disemak menggunakan hash, nonce WordPress, dan cookie bertandatangan.</p>
            </div>
            <div class="binasifu-qr-panel">
                <strong>Langkah seterusnya</strong>
                <p>Tambah borang quotation, senarai harga, dan aliran approval dalam plugin ini.</p>
            </div>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

/**
 * CSS for the shortcode UI.
 */
function binasifu_qr_css()
{
    return '
        .binasifu-qr-card {
            box-sizing: border-box;
            width: min(100%, 480px);
            margin: 2rem auto;
            padding: 2rem;
            color: #172033;
            background: #ffffff;
            border: 1px solid #d7dfef;
            border-radius: 24px;
            box-shadow: 0 24px 60px rgba(34, 67, 142, 0.16);
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        .binasifu-qr-card *,
        .binasifu-qr-card *::before,
        .binasifu-qr-card *::after {
            box-sizing: border-box;
        }

        .binasifu-qr-dashboard {
            width: min(100%, 960px);
        }

        .binasifu-qr-brand {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
            font-weight: 800;
            letter-spacing: -0.02em;
        }

        .binasifu-qr-brand-mark {
            display: grid;
            width: 44px;
            height: 44px;
            color: #fff;
            background: linear-gradient(135deg, #2157d8, #35a8ff);
            border-radius: 14px;
            place-items: center;
        }

        .binasifu-qr-card h1 {
            margin: 0 0 0.6rem;
            font-size: clamp(1.8rem, 5vw, 2.4rem);
            line-height: 1.05;
        }

        .binasifu-qr-card p {
            margin: 0;
            color: #68748a;
            line-height: 1.6;
        }

        .binasifu-qr-form {
            display: grid;
            gap: 1rem;
            margin-top: 1.75rem;
        }

        .binasifu-qr-form label {
            display: grid;
            gap: 0.45rem;
            font-weight: 700;
        }

        .binasifu-qr-form input {
            width: 100%;
            padding: 0.9rem 1rem;
            color: #172033;
            font: inherit;
            border: 1px solid #d7dfef;
            border-radius: 14px;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .binasifu-qr-form input:focus {
            border-color: #2157d8;
            box-shadow: 0 0 0 4px rgba(33, 87, 216, 0.12);
        }

        .binasifu-qr-form button,
        .binasifu-qr-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.95rem 1.2rem;
            color: #fff;
            font: inherit;
            font-weight: 800;
            text-decoration: none;
            background: #2157d8;
            border: 0;
            border-radius: 14px;
            cursor: pointer;
            transition: background 0.2s ease, transform 0.2s ease;
        }

        .binasifu-qr-form button:hover,
        .binasifu-qr-button:hover {
            color: #fff;
            background: #163fa1;
            transform: translateY(-1px);
        }

        .binasifu-qr-error {
            padding: 0.8rem 1rem;
            color: #b42318;
            background: #fff0ee;
            border: 1px solid #ffd4ce;
            border-radius: 14px;
        }

        .binasifu-qr-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1rem;
            margin-top: 1.75rem;
        }

        .binasifu-qr-panel {
            padding: 1.25rem;
            background: #f7f9ff;
            border: 1px solid #d7dfef;
            border-radius: 18px;
        }

        .binasifu-qr-panel strong {
            display: block;
            margin-bottom: 0.35rem;
        }

        .binasifu-qr-topbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.25rem;
        }
    ';
}
