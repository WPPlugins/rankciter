<?php
/**
 * Counts visits from AI tools, on this site only:
 * - bot:      AI crawlers reading pages (GPTBot, ClaudeBot, PerplexityBot…), matched by user agent
 * - fetch:    AI assistants opening a page while answering someone (ChatGPT-User, Claude-User, Perplexity-User…)
 * - referral: people arriving from an AI assistant (chatgpt.com, perplexity.ai, gemini.google.com…)
 * Only daily counts per source and page are kept. No IP addresses, cookies or personal data are stored.
 *
 * @package RankCiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RankCiter_Tracker {
	const DB_VERSION = '2';
	const CLEAN_HOOK = 'rankciter_cleanup';
	const KEEP_DAYS  = 90;

	/** User agent token => [label, kind]. Order matters: user-triggered fetchers before crawlers of the same company. */
	public static function agents() {
		return array(
			'ChatGPT-User'        => array( 'ChatGPT (live lookup)', 'fetch' ),
			'Claude-User'         => array( 'Claude (live lookup)', 'fetch' ),
			'Perplexity-User'     => array( 'Perplexity (live lookup)', 'fetch' ),
			'MistralAI-User'      => array( 'Mistral Le Chat (live lookup)', 'fetch' ),
			'DuckAssistBot'       => array( 'DuckDuckGo AI (live lookup)', 'fetch' ),
			'OAI-SearchBot'       => array( 'ChatGPT search', 'bot' ),
			'GPTBot'              => array( 'OpenAI GPTBot', 'bot' ),
			'Claude-SearchBot'    => array( 'Claude search', 'bot' ),
			'ClaudeBot'           => array( 'Anthropic ClaudeBot', 'bot' ),
			'anthropic-ai'        => array( 'Anthropic', 'bot' ),
			'PerplexityBot'       => array( 'PerplexityBot', 'bot' ),
			'Google-CloudVertexBot' => array( 'Google Vertex AI', 'bot' ),
			'Applebot'            => array( 'Applebot (Siri, Apple Intelligence)', 'bot' ),
			'Amazonbot'           => array( 'Amazonbot (Alexa)', 'bot' ),
			'meta-externalagent'  => array( 'Meta AI', 'bot' ),
			'meta-externalfetcher' => array( 'Meta AI (live lookup)', 'fetch' ),
			'Bytespider'          => array( 'ByteDance Bytespider', 'bot' ),
			'CCBot'               => array( 'Common Crawl', 'bot' ),
			'cohere-ai'           => array( 'Cohere', 'bot' ),
			'YouBot'              => array( 'You.com', 'bot' ),
			'Diffbot'             => array( 'Diffbot', 'bot' ),
			'MistralAI'           => array( 'Mistral', 'bot' ),
		);
	}

	/** Referrer host (suffix) => assistant name. */
	public static function referrers() {
		return array(
			'chatgpt.com'           => 'ChatGPT',
			'chat.openai.com'       => 'ChatGPT',
			'perplexity.ai'         => 'Perplexity',
			'gemini.google.com'     => 'Gemini',
			'bard.google.com'       => 'Gemini',
			'copilot.microsoft.com' => 'Copilot',
			'claude.ai'             => 'Claude',
			'chat.mistral.ai'       => 'Mistral',
			'chat.deepseek.com'     => 'DeepSeek',
			'meta.ai'               => 'Meta AI',
			'you.com'               => 'You.com',
			'grok.com'              => 'Grok',
		);
	}

	/** True when the request carries the current self-test token (sent by the Self-test button only). */
	public static function is_self_test() {
		$token = get_transient( 'rankciter_selftest_token' );
		$sent  = isset( $_SERVER['HTTP_X_RANKCITER_TEST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_RANKCITER_TEST'] ) ) : '';
		return $token && $sent && hash_equals( (string) $token, $sent );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'rankciter_ai_visits';
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 1 );
		add_action( 'init', array( __CLASS__, 'log_bot' ), 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'script' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
		add_action( self::CLEAN_HOOK, array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Create the counts table. The unique key uses a hash of the path so it stays well under the 767-byte index
	 * limit of older MySQL and MariaDB servers.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			kind varchar(10) NOT NULL,
			source varchar(60) NOT NULL,
			path varchar(255) NOT NULL,
			path_hash char(32) NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY visit (day,kind,source,path_hash),
			KEY kind_day (kind,day)
			) {$charset};"
		);
		// The first version used a different table; it held only test-period counts.
		$old = $wpdb->prefix . 'rankciter_ai_hits';
		$wpdb->query( "DROP TABLE IF EXISTS {$old}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		if ( self::table_ok() ) {
			update_option( 'rankciter_db_version', self::DB_VERSION, false );
			delete_option( 'rankciter_db_error' );
		} else {
			update_option( 'rankciter_db_error', $wpdb->last_error ? $wpdb->last_error : 'unknown error', false );
		}
		if ( ! wp_next_scheduled( self::CLEAN_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEAN_HOOK );
		}
	}

	public static function table_ok() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	public static function maybe_upgrade() {
		// Retry a failed setup at most once an hour.
		if ( get_option( 'rankciter_db_version' ) !== self::DB_VERSION && ! get_transient( 'rankciter_db_retry' ) ) {
			set_transient( 'rankciter_db_retry', 1, HOUR_IN_SECONDS );
			self::install();
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CLEAN_HOOK );
	}

	public static function cleanup() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE day < %s", gmdate( 'Y-m-d', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** The site-relative path of the current request, without the query string. */
	private static function current_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		return self::clean_path( $path );
	}

	public static function clean_path( $path ) {
		$path = '/' . ltrim( (string) $path, '/' );
		$path = preg_replace( '#/+#', '/', $path );
		return substr( $path, 0, 255 );
	}

	/** Which AI agent a user agent string belongs to, or null. */
	public static function match_agent( $ua ) {
		if ( '' === $ua ) {
			return null;
		}
		foreach ( self::agents() as $token => $info ) {
			if ( false !== stripos( $ua, $token ) ) {
				return array( 'token' => $token, 'label' => $info[0], 'kind' => $info[1] );
			}
		}
		return null;
	}

	public static function record( $kind, $source, $path ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return false !== $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (day, kind, source, path, path_hash, hits, last_seen) VALUES (%s, %s, %s, %s, %s, 1, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d' ),
				$kind,
				substr( $source, 0, 60 ),
				$path,
				md5( $path ),
				current_time( 'mysql', true )
			)
		);
	}

	/** Count a page request from an AI crawler or assistant. Runs on every request, so it stops early for everyone else. */
	public static function log_bot() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return;
		}
		$ua    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$agent = self::match_agent( $ua );
		if ( ! $agent ) {
			return;
		}
		$path = self::current_path();
		if ( preg_match( '#^/(wp-admin|wp-json|wp-content|wp-includes)/#', $path ) ) {
			return;
		}
		if ( self::is_self_test() ) {
			set_transient( 'rankciter_selftest_bot', 1, 10 * MINUTE_IN_SECONDS ); // Seen, but not counted.
			return;
		}
		self::record( $agent['kind'], $agent['label'], $path );
	}

	/** A tiny script that reports visits arriving from an AI assistant. It works with page caching and sends nothing for other visits. */
	public static function script() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		wp_enqueue_script( 'rankciter-ref', RANKCITER_URL . 'assets/ref.js', array(), RANKCITER_VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * The script carries its settings as data attributes (no separate inline script), and asks cache and
	 * speed plugins not to delay or combine it, so visits from AI are counted even on fully cached pages.
	 */
	public static function script_tag( $tag, $handle ) {
		if ( 'rankciter-ref' !== $handle ) {
			return $tag;
		}
		$attrs = sprintf(
			' data-rankciter="1" data-url="%s" data-hosts="%s" data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" nowprocket',
			esc_url( rest_url( 'rankciter/v1/ref' ) ),
			esc_attr( implode( ',', array_keys( self::referrers() ) ) )
		);
		return str_replace( '<script ', '<script' . $attrs . ' ', $tag );
	}

	public static function routes() {
		register_rest_route(
			'rankciter/v1',
			'/ref',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'log_referral' ),
				'permission_callback' => '__return_true', // Public on purpose: anonymous visitors report where they came from.
				'args'                => array(
					'h' => array( 'type' => 'string', 'required' => true ),
					'p' => array( 'type' => 'string', 'required' => true ),
				),
			)
		);
	}

	/** Which assistant a referrer host or utm_source belongs to. */
	public static function assistant_for( $host ) {
		$host = strtolower( preg_replace( '/^www\./i', '', (string) $host ) );
		foreach ( self::referrers() as $suffix => $name ) {
			if ( $host === $suffix || substr( $host, -strlen( '.' . $suffix ) ) === '.' . $suffix ) {
				return $name;
			}
		}
		return null;
	}

	public static function log_referral( WP_REST_Request $req ) {
		if ( self::is_self_test() ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 ); // Self-test: reachable, nothing counted.
		}
		$name = self::assistant_for( (string) $req->get_param( 'h' ) );
		if ( ! $name ) {
			set_transient( 'rankciter_ref_last', array( time(), 'ignored: not an AI source' ), WEEK_IN_SECONDS );
			return new WP_REST_Response( null, 204 );
		}
		// Light flood protection without storing who the visitor is: at most 30 reports a minute for the whole site.
		$count = (int) get_transient( 'rankciter_ref_rate' );
		if ( $count > 30 ) {
			return new WP_REST_Response( null, 204 );
		}
		set_transient( 'rankciter_ref_rate', $count + 1, MINUTE_IN_SECONDS );
		$path = self::clean_path( (string) wp_parse_url( (string) $req->get_param( 'p' ), PHP_URL_PATH ) );
		$ok = self::record( 'referral', $name, $path );
		set_transient( 'rankciter_ref_last', array( time(), $ok ? 'saved: ' . $name : 'database error: ' . $GLOBALS['wpdb']->last_error ), WEEK_IN_SECONDS );
		return new WP_REST_Response( null, 204 );
	}

	/* ---------- Reading the numbers ---------- */

	/** Totals per kind for the last $days days, and the $days before that. */
	public static function totals( $days = 28 ) {
		global $wpdb;
		$table = self::table();
		$from  = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$prev  = gmdate( 'Y-m-d', time() - ( 2 * $days - 1 ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT kind, SUM(CASE WHEN day >= %s THEN hits ELSE 0 END) AS now, SUM(CASE WHEN day < %s THEN hits ELSE 0 END) AS before_ FROM {$table} WHERE day >= %s GROUP BY kind", $from, $from, $prev ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array(
			'bot'      => array( 0, 0 ),
			'fetch'    => array( 0, 0 ),
			'referral' => array( 0, 0 ),
		);
		foreach ( (array) $rows as $r ) {
			$out[ $r['kind'] ] = array( (int) $r['now'], (int) $r['before_'] );
		}
		return $out;
	}

	/** Hits per source for one kind over the last $days days. */
	public static function by_source( $kind, $days = 28 ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT source, SUM(hits) AS hits, COUNT(DISTINCT path) AS pages, MAX(last_seen) AS last_seen FROM {$table} WHERE kind = %s AND day >= %s GROUP BY source ORDER BY hits DESC", $kind, gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Top pages for one kind (or several) over the last $days days, with the sources that reached each. */
	public static function by_page( $kinds, $days = 28, $limit = 20 ) {
		global $wpdb;
		$table = self::table();
		$kinds = array_values( array_intersect( (array) $kinds, array( 'bot', 'fetch', 'referral' ) ) );
		if ( ! $kinds ) {
			return array();
		}
		$in = "'" . implode( "','", $kinds ) . "'"; // Whitelisted above.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT path, source, SUM(hits) AS hits FROM {$table} WHERE kind IN ({$in}) AND day >= %s GROUP BY path, source", gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$pages = array();
		foreach ( $rows as $r ) {
			$k = $r['path'];
			if ( ! isset( $pages[ $k ] ) ) {
				$pages[ $k ] = array( 'path' => $k, 'hits' => 0, 'sources' => array() );
			}
			$pages[ $k ]['hits']     += (int) $r['hits'];
			$pages[ $k ]['sources'][] = $r['source'];
		}
		usort(
			$pages,
			function ( $a, $b ) {
				return $b['hits'] - $a['hits'];
			}
		);
		$pages = array_slice( $pages, 0, $limit );
		foreach ( $pages as &$p ) {
			sort( $p['sources'] );
			$p['sources'] = implode( ', ', array_unique( $p['sources'] ) );
		}
		unset( $p );
		return $pages;
	}

	/** Paths AI crawlers or assistants requested in the last $days days, as a lookup set. */
	public static function read_paths( $days = 90 ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT path FROM {$table} WHERE kind IN ('bot','fetch') AND day >= %s", gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_fill_keys( array_map( array( __CLASS__, 'norm' ), (array) $rows ), true );
	}

	public static function norm( $path ) {
		$p = rtrim( strtolower( (string) $path ), '/' );
		return '' === $p ? '/' : $p;
	}

	/** The first day anything was recorded, or null. */
	public static function first_day() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$d = $wpdb->get_var( "SELECT MIN(day) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $d ? (string) $d : null;
	}

	/** Has anything been recorded since the plugin was installed? */
	public static function has_data() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->get_var( "SELECT 1 FROM {$table} LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
