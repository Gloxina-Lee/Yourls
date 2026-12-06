<?php

/**
 * Return the active database driver ('mysql' or 'sqlite')
 *
 * @return string
 */
function yourls_db_driver(): string {
    $driver = defined( 'YOURLS_DB_DRIVER' ) ? strtolower( trim( (string) YOURLS_DB_DRIVER ) ) : 'mysql';
    if ( !in_array( $driver, [ 'mysql', 'sqlite' ], true ) ) {
        $driver = 'mysql';
    }
    return (string) yourls_apply_filter( 'db_driver', $driver );
}

/**
 * Check whether YOURLS is configured to use SQLite
 *
 * @return bool
 */
function yourls_db_is_sqlite(): bool {
    return yourls_db_driver() === 'sqlite';
}

/**
 * Check whether a table exists in the active database
 *
 * @param string $table
 * @param \YOURLS\Database\YDB|null $ydb
 * @return bool
 */
function yourls_db_table_exists( string $table, ?\YOURLS\Database\YDB $ydb = null ): bool {
    $ydb = $ydb ?? yourls_get_db( 'read-table_exists' );

    if ( yourls_db_is_sqlite() ) {
        return $ydb->fetchValue(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = :table LIMIT 1",
            [ 'table' => $table ]
        ) !== false;
    }

    return $ydb->fetchAffected( sprintf( "SHOW TABLES LIKE '%s'", $table ) ) > 0;
}

/**
 * Connect to DB
 *
 * @since 1.0
 * @param string $context Optional context. Default: ''. See yourls_get_db()
 * @return \YOURLS\Database\YDB
 */
function yourls_db_connect($context = '') {
    global $ydb;

    // This action is deprecated
    yourls_do_action( 'set_DB_driver', 'deprecated' );

    $is_sqlite = yourls_db_is_sqlite();

    if ( $is_sqlite ) {
        if ( !extension_loaded( 'pdo_sqlite' ) ) {
            yourls_die( yourls__( 'PHP extension for PDO SQLite (pdo_sqlite) not found' ), yourls__( 'Fatal error' ), 503 );
        }

        $sqlite_path = ( defined( 'YOURLS_DB_SQLITE_PATH' ) && YOURLS_DB_SQLITE_PATH !== '' )
            ? (string) YOURLS_DB_SQLITE_PATH
            : YOURLS_USERDIR . '/yourls.sqlite';

        if ( $sqlite_path !== ':memory:' ) {
            $dir = dirname( $sqlite_path );
            if ( $dir !== '' && !is_dir( $dir ) ) {
                @mkdir( $dir, 0750, true );
            }
        }

        $dsn  = 'sqlite:' . $sqlite_path;
        $user = '';
        $pass = '';
    } else {
        if ( !defined( 'YOURLS_DB_USER' )
             or !defined( 'YOURLS_DB_PASS' )
             or !defined( 'YOURLS_DB_NAME' )
             or !defined( 'YOURLS_DB_HOST' )
        ) {
            yourls_die( yourls__( 'Incorrect DB config, please refer to documentation' ), yourls__( 'Fatal error' ), 503 );
        }

        $dbhost = YOURLS_DB_HOST;
        $user   = YOURLS_DB_USER;
        $pass   = YOURLS_DB_PASS;
        $dbname = YOURLS_DB_NAME;

        // Get custom port if any
        if (str_contains($dbhost, ':')) {
            list( $dbhost, $dbport ) = explode( ':', $dbhost );
            $dbhost = sprintf( '%1$s;port=%2$d', $dbhost, $dbport );
        }

        $charset = yourls_apply_filter( 'db_connect_charset', 'utf8mb4', $context );

        /**
         * Data Source Name (dsn) used to connect the DB
         *
         * DSN with PDO is something like:
         * 'mysql:host=123.4.5.6;dbname=test_db;port=3306'
         * 'sqlite:/opt/databases/mydb.sq3'
         * 'pgsql:host=192.168.13.37;port=5432;dbname=omgwtf'
         */
        $dsn = sprintf( 'mysql:host=%s;dbname=%s;charset=%s', $dbhost, $dbname, $charset );
    }

    $dsn = yourls_apply_filter( 'db_connect_custom_dsn', $dsn, $context );

    /**
     * PDO driver options and attributes
     *
     * The PDO constructor is something like:
     *   new PDO( string $dsn, string $username, string $password [, array $options ] )
     * The driver options are passed to the PDO constructor, eg array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
     * The attribute options are then set in a foreach($attr as $k=>$v){$db->setAttribute($k, $v)} loop
     */
    $driver_options = yourls_apply_filter( 'db_connect_driver_option', [], $context ); // driver options as key-value pairs
    $attributes = yourls_apply_filter( 'db_connect_attributes', [], $context ); // attributes as key-value pairs

    $ydb = new \YOURLS\Database\YDB( $dsn, $user, $pass, $driver_options, $attributes );
    $ydb->init();

    if ( $is_sqlite ) {
        if ( $dsn !== 'sqlite::memory:' ) {
            $ydb->perform( 'PRAGMA journal_mode = WAL;' );
        }
        $ydb->perform( 'PRAGMA busy_timeout = 5000;' );
        $ydb->perform( 'PRAGMA synchronous = NORMAL;' );
        $ydb->perform( 'PRAGMA foreign_keys = ON;' );
    }

    // Past this point, we're connected
    yourls_debug_log( 'Connected to ' . $dsn );

    yourls_debug_mode( YOURLS_DEBUG );

    return $ydb;
}

/**
 * Helper function: return instance of the DB
 *
 * Instead of:
 *     global $ydb;
 *     $ydb->do_stuff()
 * Prefer :
 *     yourls_get_db()->do_stuff()
 *
 * @since  1.7.10
 * @param string $context Optional context. Default: ''.
 *   If not provided, the function will trigger a notice to encourage developers to provide a context while not
 *   breaking existing code. A context is a string describing the operation for which the DB is requested.
 *   Use a naming schema starting with a prefix describing the operation, followed by a short description:
 *   - Prefix should be either "read-" or "write-", as follows:
 *        * "read-" for operations that only read from the DB (eg get_keyword_infos)
 *        * "write-" for operations that write to the DB (eg insert_link_in_db)
 *   - The description should be lowercase, words separated with underscores, eg "insert_link_in_db".
 *   Examples:
 *   - read-fetch_keyword
 *   - write-insert_link_in_db
 * @return \YOURLS\Database\YDB
 */
function yourls_get_db($context = '') {
    // Allow plugins to short-circuit the whole function
    $pre = yourls_apply_filter( 'shunt_get_db', yourls_shunt_default(), $context );
    if ( yourls_shunt_default() !== $pre ) {
        return $pre;
    }

    // Validate context and raise notice if missing or malformed
    if ($context == '' || !preg_match('/^(read|write)-[a-z0-9_]+$/', $context)) {
        $db = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        $file = $db[0]['file'];
        $line = $db[0]['line'];

        if ($context == '') {
            $msg = 'Undefined yourls_get_db() context';
        } else {
            $msg = 'Improperly formatted yourls_get_db() context ("' . $context . '")';
        }

        trigger_error( $msg . ' at <b>' . $file . ':' . $line .'</b>', E_USER_NOTICE );
    }

    yourls_do_action( 'get_db_action', $context );

    global $ydb;
    $ydb = ( isset( $ydb ) ) ? $ydb : yourls_db_connect($context);
    return yourls_apply_filter('get_db', $ydb, $context);
}

/**
 * Helper function : set instance of DB, or unset it
 *
 * Instead of:
 *     global $ydb;
 *     $ydb = stuff
 * Prefer :
 *     yourls_set_db( stuff )
 * (This is mostly used in the test suite)
 *
 * @since 1.7.10
 * @param  mixed $db    Either a \YOURLS\Database\YDB instance, or anything. If null, the function will unset $ydb
 * @return void
 */
function yourls_set_db($db) {
    global $ydb;

    if (is_null($db)) {
        unset($ydb);
    } else {
        $ydb = $db;
    }
}
