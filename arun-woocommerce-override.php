<?php
/**
 * Plugin Name: Arun WooCommerce Override
 * Plugin URI:
 * Description: Custom overrides for WooCommerce (Smart Login Redirect)
 * Version: 1.2.0
 * Author: Arun Biradar
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ─────────────────────────────────────────────
// 1. ADMIN MENU
// ─────────────────────────────────────────────

add_action( 'admin_menu', 'arun_wc_override_menu' );

function arun_wc_override_menu() {
    add_options_page(
        'Arun WC Override Settings',
        'Arun WC Override',
        'manage_options',
        'arun-wc-override',
        'arun_wc_override_settings_page'
    );
}

// ─────────────────────────────────────────────
// 2. SETTINGS PAGE
// ─────────────────────────────────────────────

function arun_wc_override_settings_page() {

    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    if (
        isset( $_POST['arun_wc_override_save'] ) &&
        check_admin_referer( 'arun_wc_override_save_action', 'arun_wc_override_nonce' )
    ) {
        $enable_smart_login = isset( $_POST['enable_smart_login'] ) ? 'yes' : 'no';
        update_option( 'arun_wc_override_settings', [
            'enable_smart_login' => $enable_smart_login,
        ] );
        echo '<div class="updated"><p>Settings saved.</p></div>';
    }

    $settings = get_option( 'arun_wc_override_settings', [] );
    $enabled  = $settings['enable_smart_login'] ?? 'no';
    ?>
    <div class="wrap">
        <h1>Arun WooCommerce Override Settings</h1>
        <form method="post">
            <?php wp_nonce_field( 'arun_wc_override_save_action', 'arun_wc_override_nonce' ); ?>
            <table class="form-table">
                <tr>
                    <th scope="row">Enable Smart Login Redirect</th>
                    <td>
                        <input type="checkbox" name="enable_smart_login" value="yes"
                            <?php checked( $enabled, 'yes' ); ?> />
                        <p class="description">
                            Login/registration ke baad user ko usi page pe wapas bhejo.
                        </p>
                    </td>
                </tr>
            </table>
            <p>
                <input type="submit" name="arun_wc_override_save"
                       class="button-primary" value="Save Changes">
            </p>
        </form>
    </div>
    <?php
}

// ─────────────────────────────────────────────
// 3. HELPER: Feature enabled check
// ─────────────────────────────────────────────

function arun_wc_is_enabled() {
    $settings = get_option( 'arun_wc_override_settings', [] );
    return ( $settings['enable_smart_login'] ?? 'no' ) === 'yes';
}

// ─────────────────────────────────────────────
// 4. SAVE PREVIOUS PAGE IN COOKIE
//    Cookies work even without WC session init
// ─────────────────────────────────────────────

add_action( 'template_redirect', 'arun_wc_capture_previous_page', 5 );

function arun_wc_capture_previous_page() {

    if ( ! arun_wc_is_enabled() )   return;
    if ( is_user_logged_in() )      return;
    if ( is_admin() )               return;
    if ( wp_doing_ajax() )          return;
    if ( is_account_page() )        return;

    if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) !== 'GET' ) {
        return;
    }

    $raw_uri      = $_SERVER['REQUEST_URI'] ?? '';
    $current_path = esc_url_raw( wp_unslash( $raw_uri ) );

    // Skip non-page requests
    foreach ( [ 'favicon.ico', 'wp-json', 'wp-cron', '.php', 'xmlrpc' ] as $skip ) {
        if ( strpos( $current_path, $skip ) !== false ) {
            return;
        }
    }

    // Save in cookie — works regardless of WC session state
    // Cookie lasts 1 hour, only sent over HTTPS if site is HTTPS
    $secure = is_ssl();
    setcookie(
        'arun_wc_prev_page',
        $current_path,
        [
            'expires'  => time() + HOUR_IN_SECONDS,
            'path'     => COOKIEPATH ?: '/',
            'domain'   => COOKIE_DOMAIN ?: '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]
    );
}

// ─────────────────────────────────────────────
// 5. GET SAVED URL & CLEAR COOKIE
// ─────────────────────────────────────────────

function arun_wc_get_and_clear_saved_url() {
    $saved = $_COOKIE['arun_wc_prev_page'] ?? '';

    if ( empty( $saved ) ) {
        return '';
    }

    // Clear the cookie
    $secure = is_ssl();
    setcookie(
        'arun_wc_prev_page',
        '',
        [
            'expires'  => time() - HOUR_IN_SECONDS,
            'path'     => COOKIEPATH ?: '/',
            'domain'   => COOKIE_DOMAIN ?: '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]
    );

    // Validate: must be a local path, not an external URL
    $parsed = parse_url( $saved );
    if ( isset( $parsed['host'] ) ) {
        // Has a host — only allow if it matches our site
        $home_host = parse_url( home_url(), PHP_URL_HOST );
        if ( $parsed['host'] !== $home_host ) {
            return '';
        }
    }

    return home_url( $saved );
}

// ─────────────────────────────────────────────
// 6. REDIRECT AFTER LOGIN
// ─────────────────────────────────────────────

add_filter( 'woocommerce_login_redirect', 'arun_wc_override_login_redirect', 10, 2 );

function arun_wc_override_login_redirect( $redirect, $user ) {
    if ( ! arun_wc_is_enabled() ) return $redirect;

    $url = arun_wc_get_and_clear_saved_url();
    return ! empty( $url ) ? $url : $redirect;
}

// ─────────────────────────────────────────────
// 7. REDIRECT AFTER REGISTRATION
// ─────────────────────────────────────────────

add_filter( 'woocommerce_registration_redirect', 'arun_wc_override_registration_redirect' );

function arun_wc_override_registration_redirect( $redirect ) {
    if ( ! arun_wc_is_enabled() ) return $redirect;

    $url = arun_wc_get_and_clear_saved_url();
    return ! empty( $url ) ? $url : $redirect;
}