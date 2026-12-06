<?php

/**
 * Root domain redirection tests
 */
#[\PHPUnit\Framework\Attributes\Group('http')]
class RootRedirectTest extends PHPUnit\Framework\TestCase {

    protected function tearDown(): void {
        yourls_delete_option( 'root_redirect_enabled' );
        yourls_delete_option( 'root_redirect_url' );
        yourls_delete_option( 'root_redirect_code' );
        yourls_remove_all_filters( 'get_yourls_site' );
        yourls_remove_all_filters( 'is_root_redirect_enabled' );
        yourls_remove_all_filters( 'get_root_redirect_url' );
        yourls_remove_all_filters( 'get_root_redirect_code' );
        yourls_remove_all_filters( 'fallback_redirect_url' );
        yourls_remove_all_filters( 'sanitize_root_redirect_url' );
        yourls_remove_all_actions( 'pre_root_request' );
        yourls_remove_all_actions( 'root_redirect' );
        yourls_remove_all_actions( 'root_request_forbidden' );
        yourls_remove_all_actions( 'pre_redirect' );
        yourls_remove_all_actions( 'status_header' );
    }

    /**
     * Set the YOURLS site URL for the duration of a test
     */
    protected function set_site( string $site ): void {
        yourls_add_filter( 'get_yourls_site', fn() => $site );
    }

    public static function sanitize_url_cases(): \Iterator {
        yield 'https url'            => [ 'https://target.example', 'https://target.example' ];
        yield 'http url with path'   => [ 'http://target.example/welcome?ref=short', 'http://target.example/welcome?ref=short' ];
        yield 'bare domain'          => [ 'target.example', 'https://target.example' ];
        yield 'bare domain and path' => [ 'target.example/landing', 'https://target.example/landing' ];
        yield 'bare host and port'   => [ 'target.example:8443/app', 'https://target.example:8443/app' ];
        yield 'trimmed whitespace'   => [ '  https://target.example  ', 'https://target.example' ];
        yield 'empty'                => [ '', '' ];
        yield 'whitespace only'      => [ '   ', '' ];
        yield 'contains space'       => [ 'https://target .example', '' ];
        yield 'protocol relative'    => [ '//evil.example', '' ];
        yield 'relative path'        => [ '/admin/index.php', '' ];
        yield 'javascript scheme'    => [ 'javascript:alert(1)', '' ];
        yield 'encoded javascript'   => [ 'javascript&#58;alert(1)', '' ];
        yield 'ftp scheme'           => [ 'ftp://files.example', '' ];
        yield 'missing host'         => [ 'https://', '' ];
        yield 'crlf stripped'        => [ 'https://target.example/%0d%0aSet-Cookie:a=1', 'https://target.example/Set-Cookie:a=1' ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sanitize_url_cases')]
    public function test_sanitize_root_redirect_url( string $input, string $expected ): void {
        $this->assertSame( $expected, yourls_sanitize_root_redirect_url( $input ) );
    }

    public static function self_redirect_cases(): \Iterator {
        yield 'exact same root'          => [ 'https://sho.rt', 'https://sho.rt', true ];
        yield 'trailing slash'           => [ 'https://sho.rt', 'https://sho.rt/', true ];
        yield 'different scheme'         => [ 'https://sho.rt', 'http://sho.rt', true ];
        yield 'case insensitive host'    => [ 'https://sho.rt', 'https://SHO.RT/', true ];
        yield 'root with query string'   => [ 'https://sho.rt', 'https://sho.rt/?foo=bar', true ];
        yield 'different host'           => [ 'https://sho.rt', 'https://www.sho.rt', false ];
        yield 'external domain'          => [ 'https://sho.rt', 'https://target.example', false ];
        yield 'same host different path' => [ 'https://sho.rt', 'https://sho.rt/admin/', false ];
        yield 'same host different port' => [ 'https://sho.rt', 'https://sho.rt:8080/', false ];
        yield 'subdir same root'         => [ 'https://example.com/s', 'https://example.com/s/', true ];
        yield 'subdir to parent root'    => [ 'https://example.com/s', 'https://example.com/', false ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('self_redirect_cases')]
    public function test_root_redirect_points_to_self( string $site, string $target, bool $expected ): void {
        $this->set_site( $site );
        $this->assertSame( $expected, yourls_root_redirect_points_to_self( $target ) );
    }

    public function test_defaults_when_unconfigured(): void {
        $this->assertFalse( yourls_is_root_redirect_enabled() );
        $this->assertSame( '', yourls_get_root_redirect_url() );
        $this->assertSame( 302, yourls_get_root_redirect_code() );
        $this->assertSame( YOURLS_SITE, yourls_get_fallback_redirect_url() );
    }

    public function test_redirect_code_validation(): void {
        yourls_update_option( 'root_redirect_code', '301' );
        $this->assertSame( 301, yourls_get_root_redirect_code() );

        yourls_update_option( 'root_redirect_code', '302' );
        $this->assertSame( 302, yourls_get_root_redirect_code() );

        yourls_update_option( 'root_redirect_code', '999' );
        $this->assertSame( 302, yourls_get_root_redirect_code() );
    }

    public function test_fallback_redirect_url_when_enabled(): void {
        yourls_update_option( 'root_redirect_enabled', '1' );
        yourls_update_option( 'root_redirect_url', 'https://target.example' );

        $this->assertTrue( yourls_is_root_redirect_enabled() );
        $this->assertSame( 'https://target.example', yourls_get_fallback_redirect_url() );
    }

    public function test_fallback_redirect_url_when_disabled(): void {
        yourls_update_option( 'root_redirect_enabled', '0' );
        yourls_update_option( 'root_redirect_url', 'https://target.example' );

        $this->assertFalse( yourls_is_root_redirect_enabled() );
        $this->assertSame( YOURLS_SITE, yourls_get_fallback_redirect_url() );
    }

    public function test_fallback_redirect_url_ignores_self_target(): void {
        $this->set_site( 'https://sho.rt' );
        yourls_update_option( 'root_redirect_enabled', '1' );
        yourls_update_option( 'root_redirect_url', 'https://sho.rt/' );

        $this->assertSame( YOURLS_SITE, yourls_get_fallback_redirect_url() );
    }

    public function test_handle_root_request_when_disabled_returns_403(): void {
        $forbidden_fired = false;
        $status_code     = null;

        yourls_add_action( 'root_request_forbidden', function() use ( &$forbidden_fired ) {
            $forbidden_fired = true;
        } );
        yourls_add_action( 'status_header', function( $args ) use ( &$status_code ) {
            $status_code = $args[0];
        } );

        $result = yourls_handle_root_request();

        $this->assertFalse( $result );
        $this->assertTrue( $forbidden_fired );
        $this->assertSame( 403, $status_code );
    }

    public function test_handle_root_request_when_enabled_redirects(): void {
        yourls_update_option( 'root_redirect_enabled', '1' );
        yourls_update_option( 'root_redirect_url', 'https://target.example/home' );
        yourls_update_option( 'root_redirect_code', '301' );

        $redirect_target = null;
        $redirect_code   = null;

        yourls_add_action( 'pre_redirect', function( $args ) use ( &$redirect_target, &$redirect_code ) {
            $redirect_target = $args[0];
            $redirect_code   = $args[1];
        } );

        $result = yourls_handle_root_request();

        $this->assertTrue( $result );
        $this->assertSame( 'https://target.example/home', $redirect_target );
        $this->assertSame( 301, $redirect_code );
    }

    public function test_handle_root_request_when_enabled_with_empty_url_returns_403(): void {
        yourls_update_option( 'root_redirect_enabled', '1' );
        yourls_update_option( 'root_redirect_url', '' );

        $forbidden_fired = false;
        yourls_add_action( 'root_request_forbidden', function() use ( &$forbidden_fired ) {
            $forbidden_fired = true;
        } );

        $this->assertFalse( yourls_handle_root_request() );
        $this->assertTrue( $forbidden_fired );
    }

}
