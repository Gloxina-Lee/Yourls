<?php

/**
 * SQLite database backend tests
 */
#[\PHPUnit\Framework\Attributes\Group('db')]
class SQLiteTest extends PHPUnit\Framework\TestCase {

    protected $original_ydb;

    protected function setUp(): void {
        if ( !extension_loaded( 'pdo_sqlite' ) ) {
            $this->markTestSkipped( 'pdo_sqlite extension is not available' );
        }
        $this->original_ydb = yourls_get_db( 'read-sqlite_test_backup' );
    }

    protected function tearDown(): void {
        yourls_remove_all_filters( 'db_driver' );
        yourls_remove_all_filters( 'db_connect_custom_dsn' );
        yourls_remove_all_filters( 'is_installing' );
        yourls_remove_all_filters( 'get_url_convert' );
        if ( $this->original_ydb ) {
            yourls_set_db( $this->original_ydb );
        }
    }

    /**
     * Connect to an isolated in-memory SQLite database and create YOURLS tables
     */
    protected function boot_memory_sqlite(): \YOURLS\Database\YDB {
        yourls_add_filter( 'db_driver', fn() => 'sqlite' );
        yourls_add_filter( 'db_connect_custom_dsn', fn() => 'sqlite::memory:' );
        yourls_add_filter( 'is_installing', 'yourls_return_true' );

        yourls_set_db( null );
        $ydb = yourls_db_connect();

        $this->assertTrue( yourls_db_is_sqlite() );
        $this->assertSame( 'sqlite', yourls_db_driver() );
        $this->assertTrue( yourls_check_PDO() );
        $this->assertTrue( yourls_check_database_version() );

        $this->assertFalse( yourls_db_table_exists( YOURLS_DB_TABLE_OPTIONS, $ydb ) );

        $result = yourls_create_sql_tables();
        $this->assertEmpty( $result['error'], 'Unexpected SQLite table creation errors: ' . implode( '; ', $result['error'] ) );
        $this->assertTrue( yourls_db_table_exists( YOURLS_DB_TABLE_URL, $ydb ) );
        $this->assertTrue( yourls_db_table_exists( YOURLS_DB_TABLE_OPTIONS, $ydb ) );
        $this->assertTrue( yourls_db_table_exists( YOURLS_DB_TABLE_LOG, $ydb ) );

        return $ydb;
    }

    public function test_sqlite_install_and_options(): void {
        $this->boot_memory_sqlite();

        $this->assertSame( YOURLS_VERSION, yourls_get_option( 'version' ) );
        $this->assertTrue( yourls_update_option( 'root_redirect_enabled', '1' ) );
        $this->assertSame( '1', yourls_get_option( 'root_redirect_enabled' ) );
        $this->assertTrue( yourls_update_option( 'root_redirect_enabled', '0' ) );
        $this->assertSame( '0', yourls_get_option( 'root_redirect_enabled' ) );
        $this->assertTrue( yourls_delete_option( 'root_redirect_enabled' ) );
        $this->assertFalse( yourls_get_option( 'root_redirect_enabled' ) );
    }

    public function test_sqlite_shorturl_crud_and_case_sensitivity(): void {
        $this->boot_memory_sqlite();

        // Enable base-62 mixed-case charset to verify case-sensitive keyword storage
        yourls_add_filter( 'get_url_convert', fn() => 62 );

        // Add short URL
        $add = yourls_add_new_link( 'https://example.org/sqlite', 'AbC', 'SQLite Test Title' );
        $this->assertSame( 'success', $add['status'] );
        $this->assertSame( 'https://example.org/sqlite', yourls_get_keyword_longurl( 'AbC' ) );

        // Case-sensitive keyword lookup (COLLATE BINARY)
        $this->assertFalse( yourls_get_keyword_longurl( 'abc' ) );

        // Clicks & log redirect
        $this->assertSame( 1, yourls_update_clicks( 'AbC' ) );
        $this->assertSame( 1, yourls_get_keyword_clicks( 'AbC' ) );
        $this->assertSame( 1, yourls_log_redirect( 'AbC' ) );

        // Stats (including RANDOM() sort)
        $stats = yourls_get_stats( 'rand', 5 );
        $this->assertSame( '200', $stats['statusCode'] );
        $this->assertGreaterThanOrEqual( 4, $stats['stats']['total_links'] );
        $this->assertGreaterThanOrEqual( 1, $stats['stats']['total_clicks'] );

        // Edit & delete
        $edit = yourls_edit_link( 'https://example.org/sqlite-v2', 'AbC', 'AbC2', 'Updated SQLite Title' );
        $this->assertSame( 'success', $edit['status'] );
        $updated = yourls_get_keyword_infos( 'AbC2', false );
        $this->assertIsArray( $updated );
        $this->assertSame( 'https://example.org/sqlite-v2', $updated['url'] );

        $this->assertSame( 1, yourls_delete_link_by_keyword( 'AbC2' ) );
        $this->assertFalse( yourls_get_keyword_infos( 'AbC2', false ) );
    }

    public function test_sqlite_wal_mode_on_file_db(): void {
        $tmp_file = sys_get_temp_dir() . '/yourls_test_' . uniqid() . '.sqlite';

        try {
            yourls_add_filter( 'db_driver', fn() => 'sqlite' );
            yourls_add_filter( 'db_connect_custom_dsn', fn() => 'sqlite:' . $tmp_file );

            yourls_set_db( null );
            $ydb = yourls_db_connect();

            $mode = strtolower( (string) $ydb->fetchValue( 'PRAGMA journal_mode;' ) );
            $this->assertSame( 'wal', $mode );

            // Disconnect before cleanup
            $ydb->disconnect();
        } finally {
            foreach ( [ $tmp_file, $tmp_file . '-wal', $tmp_file . '-shm' ] as $f ) {
                if ( file_exists( $f ) ) {
                    @unlink( $f );
                }
            }
        }
    }

}
