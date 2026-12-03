<?php
/**
 * Admin screens: RankCiter menu (Overview, AI visits, AI-ready pages, Connect) and the dashboard box.
 *
 * @package RankCiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RankCiter_Admin {
	const SLUG = 'rankciter';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( RANKCITER_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function signup_url( $campaign = 'plugin' ) {
		return add_query_arg(
			array(
				'utm_source'   => 'wordpress',
				'utm_medium'   => 'plugin',
				'utm_campaign' => $campaign,
			),
			'https://rankciter.com/signup'
		);
	}

	public static function url( $tab = '' ) {
		return admin_url( 'admin.php?page=' . self::SLUG . ( $tab ? '&tab=' . $tab : '' ) );
	}

	public static function menu() {
		add_menu_page( __( 'RankCiter', 'rankciter' ), __( 'RankCiter', 'rankciter' ), 'manage_options', self::SLUG, array( __CLASS__, 'page' ), 'dashicons-chart-area', 81 );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open', 'rankciter' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) && ! in_array( $hook, array( 'index.php', 'post.php', 'post-new.php', 'edit.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'rankciter-admin', RANKCITER_URL . 'assets/admin.css', array(), RANKCITER_VERSION );
	}

	public static function notices() {
		if ( class_exists( 'RankCiter_Connect' ) && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'RankCiter now includes Site Fixes. You can deactivate and delete the older "RankCiter Connect" plugin; your site key keeps working.', 'rankciter' ) . '</p></div>';
		}
	}

	private static function change( $now, $before ) {
		if ( ! $before ) {
			return $now ? '<span class="rc-up">' . esc_html__( 'new', 'rankciter' ) . '</span>' : '';
		}
		$p = round( ( $now - $before ) / $before * 100 );
		return '<span class="' . ( $p >= 0 ? 'rc-up' : 'rc-down' ) . '">' . esc_html( ( $p >= 0 ? '+' : '' ) . $p . '%' ) . '</span>';
	}

	/* ---------- Pages ---------- */

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			''        => __( 'Overview', 'rankciter' ),
			'visits'  => __( 'AI visits', 'rankciter' ),
			'ready'   => __( 'AI-ready pages', 'rankciter' ),
			'connect' => __( 'RankCiter account', 'rankciter' ),
		);
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = '';
		}
		echo '<div class="wrap rc-wrap"><h1>' . esc_html__( 'RankCiter: SEO & AI Visibility', 'rankciter' ) . '</h1><nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $k ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( 'visits' === $tab ) {
			self::visits();
		} elseif ( 'ready' === $tab ) {
			self::ready();
		} elseif ( 'connect' === $tab ) {
			self::connect();
		} else {
			self::overview();
		}
		echo '</div>';
	}

	private static function overview() {
		$t = RankCiter_Tracker::totals( 28 );
		if ( ! RankCiter_Tracker::table_ok() ) {
			/* translators: %s: database error message */
			echo '<div class="notice notice-error inline"><p>' . esc_html( sprintf( __( 'RankCiter couldn\'t create its table in the database, so AI visits can\'t be counted yet. Deactivate and activate the plugin to try again. Database error: %s', 'rankciter' ), (string) get_option( 'rankciter_db_error', '' ) ) ) . '</p></div>';
		} elseif ( ! RankCiter_Tracker::has_data() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Counting has started. AI crawlers usually show up within a few days; numbers fill in as they visit.', 'rankciter' ) . '</p></div>';
		}
		$cards = array(
			array( 'bot', __( 'AI crawler reads', 'rankciter' ), __( 'Pages read by AI crawlers such as GPTBot, ClaudeBot and PerplexityBot.', 'rankciter' ) ),
			array( 'fetch', __( 'Live AI lookups', 'rankciter' ), __( 'Times ChatGPT, Claude or Perplexity fetched a page on demand, usually while answering a question from a user. Counted by user agent, so treat it as a guide.', 'rankciter' ) ),
			array( 'referral', __( 'Visitors from AI', 'rankciter' ), __( 'People who clicked through to the site from ChatGPT, Perplexity, Gemini, Copilot or Claude.', 'rankciter' ) ),
		);
		echo '<h2>' . esc_html__( 'Last 28 days', 'rankciter' ) . '</h2><div class="rc-cards">';
		foreach ( $cards as $c ) {
			list( $now, $before ) = $t[ $c[0] ];
			echo '<div class="rc-card"><span class="rc-k">' . esc_html( $c[1] ) . '</span><span class="rc-n">' . esc_html( number_format_i18n( $now ) ) . ' ' . wp_kses_post( self::change( $now, $before ) ) . '</span><span class="rc-d">' . esc_html( $c[2] ) . '</span></div>';
		}
		$ready = self::ready_summary();
		echo '<div class="rc-card"><span class="rc-k">' . esc_html__( 'Average AI-ready score', 'rankciter' ) . '</span><span class="rc-n">' . ( null === $ready['avg'] ? '&ndash;' : esc_html( $ready['avg'] ) ) . '</span><span class="rc-d">';
		/* translators: 1: number of weak pages, 2: number of pages checked */
		echo esc_html( sprintf( __( '%1$d of %2$d checked pages need work.', 'rankciter' ), $ready['weak'], $ready['count'] ) ) . ' <a href="' . esc_url( self::url( 'ready' ) ) . '">' . esc_html__( 'See pages', 'rankciter' ) . '</a></span></div></div>';

		echo '<h2>' . esc_html__( 'Can search engines and AI reach the site?', 'rankciter' ) . '</h2><ul class="rc-checklist">';
		foreach ( RankCiter_Checks::run() as $c ) {
			echo '<li class="' . ( $c[1] ? 'ok' : 'no' ) . '"><strong>' . esc_html( $c[2] ) . '</strong><br>' . esc_html( $c[3] );
			if ( $c[4] ) {
				echo '<br><em>' . esc_html( $c[4] ) . '</em>';
			}
			echo '</li>';
		}
		echo '</ul>';
		self::account_box();
	}

	/** Does ChatGPT name the business? From RankCiter when connected, or an invitation. */
	private static function account_box() {
		$s = RankCiter_Fixes::summary();
		echo '<div class="rc-account">';
		if ( is_array( $s ) && empty( $s['error'] ) ) {
			echo '<h2>' . esc_html__( 'AI visibility from RankCiter', 'rankciter' ) . '</h2>';
			if ( ! empty( $s['ai'] ) ) {
				$ai = $s['ai'];
				echo '<p class="rc-big">' . esc_html( (int) $ai['score'] ) . '<small>/100</small></p>';
				if ( ! empty( $ai['named'] ) ) {
					/* translators: 1: answers naming the site, 2: answers checked */
					echo '<p>' . esc_html( sprintf( __( 'Named in %1$d of %2$d ChatGPT and Gemini answers to customer questions.', 'rankciter' ), $ai['named']['hits'], $ai['named']['total'] ) ) . '</p>';
				}
				if ( ! empty( $ai['named_instead'] ) ) {
					echo '<p>' . esc_html__( 'Named instead:', 'rankciter' ) . ' ' . esc_html( implode( ', ', $ai['named_instead'] ) ) . '</p>';
				}
			} else {
				echo '<p>' . esc_html__( 'The first AI visibility check hasn\'t run yet.', 'rankciter' ) . '</p>';
			}
			if ( ! empty( $s['audit'] ) ) {
				/* translators: %d: site health score */
				echo '<p>' . esc_html( sprintf( __( 'Site audit health: %d/100', 'rankciter' ), (int) $s['audit']['health'] ) ) . '</p>';
			}
			if ( ! empty( $s['dashboard_url'] ) && 0 === strpos( $s['dashboard_url'], 'https://rankciter.com/' ) ) {
				echo '<p><a class="button button-primary" href="' . esc_url( $s['dashboard_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open full report', 'rankciter' ) . '</a></p>';
			}
		} else {
			echo '<h2>' . esc_html__( 'Does ChatGPT recommend your business?', 'rankciter' ) . '</h2>';
			echo '<p>' . esc_html__( 'This plugin shows when AI tools read your site. RankCiter checks what they say: it asks ChatGPT and Gemini the questions your customers ask, shows whether your business is named and who is named instead, and tracks your Google rankings, Search Console and site health in one report.', 'rankciter' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( self::signup_url( 'overview' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Check it free for 7 days', 'rankciter' ) . '</a> <a class="button" href="' . esc_url( self::url( 'connect' ) ) . '">' . esc_html__( 'I have a site key', 'rankciter' ) . '</a></p>';
			if ( is_array( $s ) && ! empty( $s['error'] ) ) {
				echo '<p class="rc-err">' . esc_html( $s['error'] ) . '</p>';
			}
		}
		echo '</div>';
	}

	private static function source_table( $rows, $empty ) {
		if ( ! $rows ) {
			echo '<p class="rc-muted">' . esc_html( $empty ) . '</p>';
			return;
		}
		echo '<table class="widefat striped rc-table"><thead><tr><th>' . esc_html__( 'Source', 'rankciter' ) . '</th><th>' . esc_html__( 'Visits', 'rankciter' ) . '</th><th>' . esc_html__( 'Pages', 'rankciter' ) . '</th><th>' . esc_html__( 'Last seen', 'rankciter' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r['source'] ) . '</td><td>' . esc_html( number_format_i18n( (int) $r['hits'] ) ) . '</td><td>' . esc_html( (int) $r['pages'] ) . '</td><td>' . esc_html( human_time_diff( strtotime( $r['last_seen'] . ' UTC' ) ) ) . ' ' . esc_html__( 'ago', 'rankciter' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function page_table( $rows, $empty ) {
		if ( ! $rows ) {
			echo '<p class="rc-muted">' . esc_html( $empty ) . '</p>';
			return;
		}
		echo '<table class="widefat striped rc-table"><thead><tr><th>' . esc_html__( 'Page', 'rankciter' ) . '</th><th>' . esc_html__( 'Visits', 'rankciter' ) . '</th><th>' . esc_html__( 'From', 'rankciter' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td><a href="' . esc_url( home_url( $r['path'] ) ) . '" target="_blank" rel="noopener">' . esc_html( $r['path'] ) . '</a></td><td>' . esc_html( number_format_i18n( (int) $r['hits'] ) ) . '</td><td>' . esc_html( $r['sources'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function visits() {
		echo '<div class="rc-grid"><div><h2>' . esc_html__( 'Live AI lookups', 'rankciter' ) . '</h2><p class="rc-muted">' . esc_html__( 'An assistant fetched your page on demand, usually while answering a user\'s question.', 'rankciter' ) . '</p>';
		self::source_table( RankCiter_Tracker::by_source( 'fetch' ), __( 'None in the last 28 days.', 'rankciter' ) );
		echo '</div><div><h2>' . esc_html__( 'Visitors from AI assistants', 'rankciter' ) . '</h2><p class="rc-muted">' . esc_html__( 'People who clicked a link to your site in an AI answer.', 'rankciter' ) . '</p>';
		self::source_table( RankCiter_Tracker::by_source( 'referral' ), __( 'None in the last 28 days.', 'rankciter' ) );
		echo '</div></div>';

		echo '<h2>' . esc_html__( 'AI crawlers', 'rankciter' ) . '</h2>';
		self::source_table( RankCiter_Tracker::by_source( 'bot' ), __( 'No AI crawler visits in the last 28 days.', 'rankciter' ) );

		echo '<div class="rc-grid"><div><h2>' . esc_html__( 'Pages AI reads most', 'rankciter' ) . '</h2>';
		self::page_table( RankCiter_Tracker::by_page( array( 'bot', 'fetch' ) ), __( 'Nothing yet.', 'rankciter' ) );
		echo '</div><div><h2>' . esc_html__( 'Pages AI sends visitors to', 'rankciter' ) . '</h2>';
		self::page_table( RankCiter_Tracker::by_page( 'referral' ), __( 'Nothing yet.', 'rankciter' ) );
		echo '</div></div>';

		// Published pages no AI crawler has requested in 90 days.
		if ( RankCiter_Tracker::has_data() ) {
			$read  = RankCiter_Tracker::read_paths( 90 );
			$posts = get_posts(
				array(
					'post_type'      => RankCiter_Ready::post_types(),
					'post_status'    => 'publish',
					'posts_per_page' => 300,
					'orderby'        => 'modified',
					'fields'         => 'ids',
				)
			);
			$never = array();
			foreach ( $posts as $id ) {
				$path = (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH );
				if ( ! isset( $read[ RankCiter_Tracker::norm( $path ) ] ) ) {
					$never[] = $id;
				}
			}
			$first = RankCiter_Tracker::first_day();
			$days  = $first ? (int) floor( ( time() - strtotime( $first . ' UTC' ) ) / DAY_IN_SECONDS ) + 1 : 0;
			if ( $days < 90 ) {
				/* translators: 1: number of days, 2: date counting started */
				echo '<h2>' . esc_html( sprintf( _n( 'Pages AI crawlers haven\'t read yet (counting for %1$d day, since %2$s)', 'Pages AI crawlers haven\'t read yet (counting for %1$d days, since %2$s)', $days, 'rankciter' ), $days, date_i18n( get_option( 'date_format' ), strtotime( (string) $first ) ) ) ) . '</h2>';
				echo '<p class="rc-muted">' . esc_html__( 'Crawlers visit a few pages at a time, so this list is long at first and shrinks over the coming weeks. Pages still here after a month need attention.', 'rankciter' ) . '</p>';
			} else {
				echo '<h2>' . esc_html__( 'Pages AI crawlers haven\'t read in 90 days', 'rankciter' ) . '</h2>';
			}
			if ( ! $never ) {
				echo '<p class="rc-muted">' . esc_html__( 'Every published page has been read at least once.', 'rankciter' ) . '</p>';
			} else {
				/* translators: %d: number of pages */
				echo '<p class="rc-muted">' . esc_html( sprintf( _n( '%d page. Link to it from pages AI already reads, and make sure it is in your sitemap.', '%d pages. Link to them from pages AI already reads, and make sure they are in your sitemap.', count( $never ), 'rankciter' ), count( $never ) ) ) . '</p><ul class="rc-never">';
				foreach ( array_slice( $never, 0, 40 ) as $id ) {
					echo '<li><a href="' . esc_url( get_permalink( $id ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $id ) ? get_the_title( $id ) : get_permalink( $id ) ) . '</a></li>';
				}
				echo '</ul>';
			}
		}
		RankCiter_SelfTest::render();
		self::cache_note();
		$last = get_transient( 'rankciter_ref_last' );
		echo '<p class="rc-muted rc-diag">' . esc_html__( 'Diagnostics:', 'rankciter' ) . ' ' . ( RankCiter_Tracker::table_ok() ? esc_html__( 'database table OK.', 'rankciter' ) : '<span class="rc-err">' . esc_html__( 'database table missing.', 'rankciter' ) . '</span>' ) . ' ';
		if ( is_array( $last ) ) {
			/* translators: 1: time ago, 2: result */
			echo esc_html( sprintf( __( 'Last AI visitor report %1$s ago (%2$s).', 'rankciter' ), human_time_diff( (int) $last[0] ), $last[1] ) );
		} else {
			esc_html_e( 'No AI visitor report received yet.', 'rankciter' );
		}
		echo '</p>';
	}

	/** Page caches answer some bot visits before WordPress runs, so those aren't counted. Say so, and how to fix it. */
	private static function cache_note() {
		$caches = array(
			'LiteSpeed Cache' => defined( 'LSCWP_V' ),
			'WP Rocket'       => defined( 'WP_ROCKET_VERSION' ),
			'W3 Total Cache'  => defined( 'W3TC' ),
			'WP Super Cache'  => function_exists( 'wp_cache_phase2' ),
			'WP Fastest Cache' => class_exists( 'WpFastestCache' ),
		);
		$active = array_keys( array_filter( $caches ) );
		$agents = implode( "\n", array_keys( RankCiter_Tracker::agents() ) );
		echo '<details class="rc-cache"><summary>' . esc_html__( 'Using a page cache? Read this to count every AI visit', 'rankciter' ) . '</summary><p>';
		if ( $active ) {
			/* translators: %s: cache plugin names */
			echo esc_html( sprintf( __( 'This site uses %s. When a cached copy of a page is served, WordPress doesn\'t run, so AI crawler visits to cached pages are not counted. Visitors from AI are always counted.', 'rankciter' ), implode( ', ', $active ) ) );
		} else {
			esc_html_e( 'If your host or a CDN serves cached pages, WordPress doesn\'t run for those visits, so AI crawler visits to cached pages are not counted. Visitors from AI are always counted.', 'rankciter' );
		}
		echo '</p><p>' . esc_html__( 'To count every AI crawler visit, add these user agents to your cache\'s "do not cache user agents" list (in LiteSpeed Cache: Cache > Excludes > Do Not Cache User Agents). AI crawlers are a small share of traffic, so this has little effect on speed.', 'rankciter' ) . '</p><textarea readonly rows="6" class="large-text code">' . esc_textarea( $agents ) . '</textarea></details>';
	}

	/** Score up to $budget pages that have no score yet, then summarise all scored pages. */
	private static function ready_rows( $budget = 25 ) {
		$ids  = get_posts(
			array(
				'post_type'      => RankCiter_Ready::post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'modified',
				'fields'         => 'ids',
			)
		);
		$rows = array();
		foreach ( $ids as $id ) {
			$r = RankCiter_Ready::get( $id, false );
			if ( ! $r && $budget > 0 ) {
				$r = RankCiter_Ready::get( $id, true );
				--$budget;
			}
			if ( $r ) {
				$rows[] = array( $id, $r );
			}
		}
		return array( $rows, count( $ids ) );
	}

	private static function ready_summary() {
		list( $rows ) = self::ready_rows( 10 );
		$sum          = 0;
		$weak         = 0;
		foreach ( $rows as $r ) {
			$sum += (int) $r[1]['s'];
			if ( (int) $r[1]['s'] < 80 ) {
				++$weak;
			}
		}
		return array(
			'avg'   => $rows ? (int) round( $sum / count( $rows ) ) : null,
			'weak'  => $weak,
			'count' => count( $rows ),
		);
	}

	private static function ready() {
		list( $rows, $total ) = self::ready_rows( 25 );
		usort(
			$rows,
			function ( $a, $b ) {
				return (int) $a[1]['s'] - (int) $b[1]['s'];
			}
		);
		$labels = array(
			'indexable' => __( 'Set to noindex', 'rankciter' ),
			'answer'    => __( 'No short answer at the top', 'rankciter' ),
			'questions' => __( 'No question subheadings', 'rankciter' ),
			'faq'       => __( 'No FAQ', 'rankciter' ),
			'facts'     => __( 'Few facts or numbers', 'rankciter' ),
			'structure' => __( 'Hard to scan', 'rankciter' ),
			'depth'     => __( 'Too short', 'rankciter' ),
			'fresh'     => __( 'Not updated in 12 months', 'rankciter' ),
		);
		echo '<p>' . esc_html__( 'How easy each page is for AI assistants to understand and quote, weakest first. Open a page in the editor to see every check and how to fix it.', 'rankciter' ) . '</p>';
		if ( count( $rows ) < $total ) {
			/* translators: 1: pages scored, 2: total pages */
			echo '<p class="rc-muted">' . esc_html( sprintf( __( 'Scored %1$d of %2$d pages so far. Reload to score more.', 'rankciter' ), count( $rows ), $total ) ) . '</p>';
		}
		echo '<table class="widefat striped rc-table"><thead><tr><th>' . esc_html__( 'Page', 'rankciter' ) . '</th><th>' . esc_html__( 'Score', 'rankciter' ) . '</th><th>' . esc_html__( 'What to fix first', 'rankciter' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			list( $id, $r ) = $row;
			list( $cls )    = RankCiter_Ready::grade( (int) $r['s'] );
			$fix            = array_slice( array_map( function ( $f ) use ( $labels ) { return isset( $labels[ $f ] ) ? $labels[ $f ] : $f; }, (array) $r['f'] ), 0, 3 );
			echo '<tr><td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ? get_the_title( $id ) : '#' . $id ) . '</a></td><td><span class="rankciter-pill rankciter-' . esc_attr( $cls ) . '">' . esc_html( (int) $r['s'] ) . '</span></td><td>' . esc_html( $fix ? implode( ' · ', $fix ) : __( 'Nothing, nice work', 'rankciter' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function connect() {
		$key    = get_option( RankCiter_Fixes::OPT_KEY );
		$status = RankCiter_Fixes::status();
		$msg    = isset( $_GET['rcc'] ) ? sanitize_key( wp_unslash( $_GET['rcc'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notes  = array(
			'saved'   => array( 'success', __( 'Connected. The site checked in with RankCiter.', 'rankciter' ) ),
			'badkey'  => array( 'error', __( 'That doesn\'t look like a RankCiter site key. Copy it again from RankCiter.', 'rankciter' ) ),
			'removed' => array( 'success', __( 'Disconnected.', 'rankciter' ) ),
			'synced'  => array( 'success', __( 'Checked for new fixes.', 'rankciter' ) ),
		);
		if ( isset( $notes[ $msg ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $notes[ $msg ][0] ) . ' inline"><p>' . esc_html( $notes[ $msg ][1] ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Connect this site to its client in RankCiter to see its AI visibility here and to apply the page title, meta description and image alt text fixes you approve in RankCiter. Every fix is backed up and can be undone from RankCiter.', 'rankciter' ) . '</p>';
		if ( ! $key ) {
			echo '<p>' . esc_html__( 'No RankCiter account yet?', 'rankciter' ) . ' <a href="' . esc_url( self::signup_url( 'connect' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Start a 7-day free trial', 'rankciter' ) . '</a>. ' . esc_html__( 'Then open the client\'s report, go to Site Fixes and click Create site key.', 'rankciter' ) . '</p>';
		}
		echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Status', 'rankciter' ) . '</th><td>';
		if ( ! $key ) {
			echo '<strong>' . esc_html__( 'Not connected.', 'rankciter' ) . '</strong>';
		} elseif ( is_array( $status ) && ! empty( $status['error'] ) ) {
			echo '<strong class="rc-err">' . esc_html__( 'Problem:', 'rankciter' ) . '</strong> ' . esc_html( $status['error'] );
		} elseif ( is_array( $status ) ) {
			/* translators: %s: time since last check */
			echo '<strong class="rc-ok">' . esc_html__( 'Connected.', 'rankciter' ) . '</strong> ' . esc_html( sprintf( __( 'Last check %s ago.', 'rankciter' ), human_time_diff( (int) $status['time'] ) ) );
		} else {
			echo '<strong>' . esc_html__( 'Key saved.', 'rankciter' ) . '</strong> ' . esc_html__( 'Waiting for the first check.', 'rankciter' );
		}
		$seo = array(
			'rankmath' => 'Rank Math',
			'yoast'    => 'Yoast SEO',
			'seopress' => 'SEOPress',
			'aioseo'   => __( 'All in One SEO (fixes not supported yet)', 'rankciter' ),
			'none'     => __( 'None (RankCiter adds the title and description itself)', 'rankciter' ),
		);
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'SEO plugin', 'rankciter' ) . '</th><td>' . esc_html( $seo[ RankCiter_Fixes::seo_plugin() ] ) . '</td></tr></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="rankciter_connect_save" />';
		wp_nonce_field( 'rankciter_connect_save' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="rc-key">' . esc_html__( 'Site key', 'rankciter' ) . '</label></th><td><input type="password" id="rc-key" name="key" class="regular-text" autocomplete="off" placeholder="' . esc_attr( $key ? '•••• ' . substr( $key, -4 ) : 'rc_…' ) . '" /><p class="description">' . esc_html__( 'Each site has its own key. A new key from RankCiter replaces the old one.', 'rankciter' ) . '</p></td></tr></table>';
		submit_button( $key ? __( 'Save new key', 'rankciter' ) : __( 'Connect', 'rankciter' ) );
		echo '</form>';
		if ( $key ) {
			foreach ( array( array( 'rankciter_connect_sync', __( 'Check for fixes now', 'rankciter' ), 'secondary' ), array( 'rankciter_connect_remove', __( 'Disconnect', 'rankciter' ), 'delete' ) ) as $f ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="rc-inline"><input type="hidden" name="action" value="' . esc_attr( $f[0] ) . '" />';
				wp_nonce_field( $f[0] );
				submit_button( $f[1], $f[2], 'submit', false );
				echo '</form>';
			}
		}
	}

	/* ---------- Dashboard box ---------- */

	public static function dashboard() {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'rankciter_dashboard', __( 'AI visibility (RankCiter)', 'rankciter' ), array( __CLASS__, 'dashboard_box' ) );
		}
	}

	public static function dashboard_box() {
		$t = RankCiter_Tracker::totals( 7 );
		echo '<div class="rc-mini">';
		foreach ( array( 'bot' => __( 'AI crawler reads', 'rankciter' ), 'fetch' => __( 'Live AI lookups', 'rankciter' ), 'referral' => __( 'Visitors from AI', 'rankciter' ) ) as $k => $label ) {
			echo '<div><span class="rc-n">' . esc_html( number_format_i18n( $t[ $k ][0] ) ) . '</span> ' . wp_kses_post( self::change( $t[ $k ][0], $t[ $k ][1] ) ) . '<br><span class="rc-k">' . esc_html( $label ) . '</span></div>';
		}
		echo '</div><p class="rc-muted">' . esc_html__( 'Last 7 days, compared with the 7 days before.', 'rankciter' ) . '</p>';
		foreach ( RankCiter_Checks::run() as $c ) {
			if ( ! $c[1] ) {
				echo '<p class="rc-err"><strong>' . esc_html__( 'Problem:', 'rankciter' ) . '</strong> ' . esc_html( $c[3] ) . '</p>';
			}
		}
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open RankCiter', 'rankciter' ) . '</a>';
		if ( ! RankCiter_Fixes::connected() ) {
			echo ' &middot; <a href="' . esc_url( self::signup_url( 'dashboard' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Does ChatGPT recommend you? Check free', 'rankciter' ) . '</a>';
		}
		echo '</p>';
	}
}
