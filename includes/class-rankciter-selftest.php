<?php
/**
 * Self-test: checks from the server that counting works on this site, without counting anything.
 *
 * @package RankCiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RankCiter_SelfTest {
	public static function init() {
		add_action( 'admin_post_rankciter_selftest', array( __CLASS__, 'run' ) );
	}

	/** Each result is [ok (true/false/null when it couldn't be tested), title, detail]. */
	public static function run() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'rankciter' ) );
		}
		check_admin_referer( 'rankciter_selftest' );
		$token = wp_generate_password( 32, false );
		set_transient( 'rankciter_selftest_token', $token, 5 * MINUTE_IN_SECONDS );
		delete_transient( 'rankciter_selftest_bot' );
		$out = array();

		$out[] = RankCiter_Tracker::table_ok()
			? array( true, __( 'Database table', 'rankciter' ), __( 'Ready to store counts.', 'rankciter' ) )
			: array( false, __( 'Database table', 'rankciter' ), __( 'Missing. Deactivate and activate the plugin.', 'rankciter' ) . ' ' . (string) get_option( 'rankciter_db_error', '' ) );

		// 1. The page visitors get (as a logged-out visitor) includes the counting script.
		$home = add_query_arg( 'utm_source', 'chatgpt.com', home_url( '/' ) );
		$page = wp_remote_get( $home, array( 'timeout' => 15, 'redirection' => 3, 'cookies' => array(), 'headers' => array( 'X-RankCiter-Test' => $token ) ) );
		if ( is_wp_error( $page ) ) {
			$out[] = array( null, __( 'Counting script on your pages', 'rankciter' ), __( 'Your server could not open its own homepage, so this couldn\'t be tested here. Open the site in a private window and check Visitors from AI after visiting a link ending in ?utm_source=chatgpt.com.', 'rankciter' ) );
		} else {
			$html  = (string) wp_remote_retrieve_body( $page );
			$out[] = false !== strpos( $html, 'data-rankciter' )
				? array( true, __( 'Counting script on your pages', 'rankciter' ), __( 'Visitors who arrive from ChatGPT, Perplexity, Gemini and others will be counted.', 'rankciter' ) )
				: array( false, __( 'Counting script on your pages', 'rankciter' ), __( 'Your homepage doesn\'t include the counting script yet. Usually a page cache is still serving a copy from before the plugin was installed: purge (clear) your cache and test again. If you use a script optimiser, exclude rankciter/assets/ref.js.', 'rankciter' ) );
		}

		// 2. The address the script reports to accepts reports.
		$rest  = wp_remote_post( rest_url( 'rankciter/v1/ref' ), array( 'timeout' => 15, 'headers' => array( 'Content-Type' => 'application/json', 'X-RankCiter-Test' => $token ), 'body' => wp_json_encode( array( 'h' => 'chatgpt.com', 'p' => '/' ) ) ) );
		$code  = is_wp_error( $rest ) ? 0 : (int) wp_remote_retrieve_response_code( $rest );
		$out[] = 200 === $code
			? array( true, __( 'Reports from visitors reach the site', 'rankciter' ), __( 'The REST API address the script uses is open.', 'rankciter' ) )
			: ( 0 === $code
				? array( null, __( 'Reports from visitors reach the site', 'rankciter' ), __( 'Your server could not call itself, so this couldn\'t be tested here.', 'rankciter' ) )
				/* translators: %d: HTTP status code */
				: array( false, __( 'Reports from visitors reach the site', 'rankciter' ), sprintf( __( 'The REST API answered with error %d. A security plugin or firewall may block anonymous REST API requests; allow /wp-json/rankciter/v1/ref.', 'rankciter' ), $code ) ) );

		// 3. An AI crawler request reaches WordPress (not answered by the page cache). Same URL a real crawler would ask for.
		$bot = wp_remote_get( home_url( '/' ), array( 'timeout' => 15, 'cookies' => array(), 'user-agent' => 'Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot) RankCiter-SelfTest', 'headers' => array( 'X-RankCiter-Test' => $token ) ) );
		if ( is_wp_error( $bot ) ) {
			$out[] = array( null, __( 'AI crawler visits are counted', 'rankciter' ), __( 'Your server could not call itself, so this couldn\'t be tested here.', 'rankciter' ) );
		} else {
			$seen  = (bool) get_transient( 'rankciter_selftest_bot' );
			$out[] = $seen
				? array( true, __( 'AI crawler visits are counted', 'rankciter' ), __( 'A test visit as GPTBot reached WordPress.', 'rankciter' ) )
				: array( false, __( 'AI crawler visits are counted', 'rankciter' ), __( 'A test visit as GPTBot was answered by your page cache before WordPress ran, so AI crawler visits are missed. Add the AI user agents (list below) to your cache\'s "do not cache user agents" setting, then purge the cache.', 'rankciter' ) );
		}

		delete_transient( 'rankciter_selftest_token' );
		set_transient( 'rankciter_selftest_result', array( time(), $out ), DAY_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=rankciter&tab=visits#rc-selftest' ) );
		exit;
	}

	public static function render() {
		echo '<div class="rc-selftest" id="rc-selftest"><h2>' . esc_html__( 'Self-test', 'rankciter' ) . '</h2><p class="rc-muted">' . esc_html__( 'Checks from your server that AI visits can be counted on this site. Nothing is added to your numbers.', 'rankciter' ) . '</p>';
		$r = get_transient( 'rankciter_selftest_result' );
		if ( is_array( $r ) ) {
			/* translators: %s: time since the test ran */
			echo '<p class="rc-muted">' . esc_html( sprintf( __( 'Last run %s ago.', 'rankciter' ), human_time_diff( (int) $r[0] ) ) ) . '</p><ul class="rc-checklist">';
			foreach ( $r[1] as $c ) {
				$cls = true === $c[0] ? 'ok' : ( false === $c[0] ? 'no' : 'skip' );
				echo '<li class="' . esc_attr( $cls ) . '"><strong>' . esc_html( $c[1] ) . '</strong><br>' . esc_html( $c[2] ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="rankciter_selftest" />';
		wp_nonce_field( 'rankciter_selftest' );
		submit_button( is_array( $r ) ? __( 'Run the self-test again', 'rankciter' ) : __( 'Run self-test', 'rankciter' ), 'secondary', 'submit', false );
		echo '</form></div>';
	}
}
