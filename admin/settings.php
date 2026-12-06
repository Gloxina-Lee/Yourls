<?php
define( 'YOURLS_ADMIN', true );
require_once( dirname( __DIR__ ) . '/includes/load-yourls.php' );
yourls_maybe_require_auth();

$enabled = yourls_is_root_redirect_enabled();
$url     = yourls_get_root_redirect_url();
$code    = yourls_get_root_redirect_code();

// Handle form submission
if ( isset( $_POST['root_redirect_submit'] ) ) {
    yourls_verify_nonce( 'root_redirect_settings', $_POST['nonce'] ?? '' );

    $enabled       = !empty( $_POST['root_redirect_enabled'] );
    $raw_url       = isset( $_POST['root_redirect_url'] ) ? trim( (string) $_POST['root_redirect_url'] ) : '';
    $raw_code      = isset( $_POST['root_redirect_code'] ) ? (int) $_POST['root_redirect_code'] : 302;
    $code          = in_array( $raw_code, [ 301, 302 ], true ) ? $raw_code : 302;
    $sanitized_url = $raw_url !== '' ? yourls_sanitize_root_redirect_url( $raw_url ) : '';

    if ( $enabled && $raw_url === '' ) {
        $url = '';
        yourls_add_notice( yourls__( 'Please enter a target URL before enabling root domain redirection.' ), 'notice error' );
    } elseif ( $raw_url !== '' && $sanitized_url === '' ) {
        $url = $raw_url;
        yourls_add_notice( yourls__( 'Invalid target URL. Please enter a valid HTTP or HTTPS URL.' ), 'notice error' );
    } elseif ( $sanitized_url !== '' && yourls_root_redirect_points_to_self( $sanitized_url ) ) {
        $url = $raw_url;
        yourls_add_notice( yourls__( 'Target URL cannot point to the YOURLS site root itself, as this would cause a redirect loop.' ), 'notice error' );
    } else {
        yourls_update_option( 'root_redirect_enabled', $enabled ? '1' : '0' );
        yourls_update_option( 'root_redirect_url', $sanitized_url );
        yourls_update_option( 'root_redirect_code', (string) $code );
        $url = $sanitized_url;

        yourls_do_action( 'update_root_redirect_settings', $enabled, $sanitized_url, $code );
        yourls_add_notice( yourls__( 'Settings saved.' ), 'notice success' );
    }
}

yourls_html_head( 'settings', yourls__( 'Settings' ) );
yourls_html_logo();
yourls_html_menu();
?>

    <main role="main" class="sub_wrap">

        <h2><?php yourls_e( 'Root Domain Redirect' ); ?></h2>

        <p><?php yourls_se( 'When enabled, visiting the root URL (<code>%s</code>) or a nonexistent short URL will automatically redirect to the target URL below instead of returning HTTP 403 Forbidden.', yourls_esc_html( yourls_get_yourls_site() ) ); ?></p>

        <p><?php yourls_e( 'When disabled, YOURLS performs its default behavior.' ); ?></p>

        <form method="post" action="">
            <?php yourls_nonce_field( 'root_redirect_settings' ); ?>
            <input type="hidden" name="root_redirect_submit" value="1" />

            <p>
                <label for="root_redirect_enabled">
                    <input type="checkbox" id="root_redirect_enabled" name="root_redirect_enabled" value="1" <?php if ( $enabled ) { echo 'checked="checked"'; } ?> />
                    <strong><?php yourls_e( 'Enable root domain redirect' ); ?></strong>
                </label>
            </p>

            <p>
                <label for="root_redirect_url"><strong><?php yourls_e( 'Target URL' ); ?></strong></label><br />
                <input type="text" id="root_redirect_url" name="root_redirect_url" value="<?php echo yourls_esc_attr( $url ); ?>" class="text" size="60" placeholder="https://example.org" />
            </p>

            <p>
                <label for="root_redirect_code"><strong><?php yourls_e( 'Redirect HTTP status code' ); ?></strong></label><br />
                <select id="root_redirect_code" name="root_redirect_code">
                    <option value="302" <?php if ( $code === 302 ) { echo 'selected="selected"'; } ?>><?php yourls_e( '302 Found (Temporary, recommended)' ); ?></option>
                    <option value="301" <?php if ( $code === 301 ) { echo 'selected="selected"'; } ?>><?php yourls_e( '301 Moved Permanently' ); ?></option>
                </select>
            </p>

            <p>
                <input type="submit" value="<?php echo yourls_esc_attr__( 'Save Settings' ); ?>" class="button primary" />
            </p>
        </form>

        <?php yourls_do_action( 'admin_settings_page_after' ); ?>

    </main>

<?php yourls_html_footer(); ?>
