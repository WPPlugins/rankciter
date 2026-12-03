<?php
/**
 * Two settings that can silently hide a whole site from search engines and AI tools.
 *
 * @package RankCiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RankCiter_Checks {
	/** robots.txt user agents of AI tools, with who runs them. */
	public static function ai_robots() {
		return array(
			'GPTBot'          => 'OpenAI (ChatGPT training)',
			'OAI-SearchBot'   => 'ChatGPT search',
			'ChatGPT-User'    => 'ChatGPT live lookups',
			'ClaudeBot'       => 'Anthropic (Claude)',
			'Claude-SearchBot' => 'Claude search',
			'Claude-User'     => 'Claude live lookups',
			'PerplexityBot'   => 'Perplexity',
			'Google-Extended' => 'Google Gemini',
			'Applebot-Extended' => 'Apple Intelligence',
			'Amazonbot'       => 'Amazon Alexa',
			'meta-externalagent' => 'Meta AI',
			'CCBot'           => 'Common Crawl',
		);
	}

	/** The robots.txt the site serves: a real file in the root, or the one WordPress (and SEO plugins) generate. */
	public static function robots_txt() {
		$file = ABSPATH . 'robots.txt';
		if ( is_readable( $file ) ) {
			return array( (string) file_get_contents( $file ), 'file' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		$public = get_option( 'blog_public' );
		$out    = "User-agent: *\n";
		$out   .= $public ? "Disallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n" : "Disallow: /\n";
		/** This filter is documented in wp-includes/functions.php */
		return array( (string) apply_filters( 'robots_txt', $out, $public ), 'generated' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	/** Which AI user agents robots.txt blocks from the whole site (Disallow: /), following the usual group rules. */
	public static function blocked_ai() {
		list( $txt ) = self::robots_txt();
		$groups      = array();
		$agents      = array();
		$rules       = array();
		$in_rules    = false;
		foreach ( preg_split( '/\r\n|\r|\n/', $txt ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $k, $v ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$k             = strtolower( $k );
			if ( 'user-agent' === $k ) {
				if ( $in_rules ) {
					$groups[] = array( $agents, $rules );
					$agents   = array();
					$rules    = array();
					$in_rules = false;
				}
				$agents[] = strtolower( $v );
			} elseif ( 'disallow' === $k || 'allow' === $k ) {
				$in_rules = true;
				$rules[]  = array( $k, $v );
			}
		}
		if ( $agents ) {
			$groups[] = array( $agents, $rules );
		}
		$blocks_root = function ( $rules ) {
			$dis = false;
			foreach ( $rules as $r ) {
				if ( 'allow' === $r[0] && '/' === $r[1] ) {
					return false;
				}
				if ( 'disallow' === $r[0] && '/' === $r[1] ) {
					$dis = true;
				}
			}
			return $dis;
		};
		$blocked = array();
		foreach ( self::ai_robots() as $ua => $who ) {
			$own = null;
			$star = null;
			foreach ( $groups as $g ) {
				if ( in_array( strtolower( $ua ), $g[0], true ) ) {
					$own = $g[1];
				} elseif ( in_array( '*', $g[0], true ) ) {
					$star = $g[1];
				}
			}
			$rules = null !== $own ? $own : $star;
			if ( $rules && $blocks_root( $rules ) ) {
				$blocked[ $ua ] = $who;
			}
		}
		return $blocked;
	}

	/** The checks, as [id, ok, title, detail, fix]. */
	public static function run() {
		$public  = (bool) get_option( 'blog_public' );
		$blocked = self::blocked_ai();
		return array(
			array(
				'visibility',
				$public,
				__( 'Search engines are allowed to show the site', 'rankciter' ),
				$public ? __( 'The "Discourage search engines" box is off.', 'rankciter' ) : __( 'Settings > Reading > "Discourage search engines from indexing this site" is ticked. Google, Bing and AI search tools are asked to ignore the whole site.', 'rankciter' ),
				$public ? '' : __( 'Untick it in Settings > Reading, unless this is a staging site.', 'rankciter' ),
			),
			array(
				'ai_robots',
				! $blocked,
				__( 'AI tools are allowed to read the site', 'rankciter' ),
				$blocked
					/* translators: %s: list of blocked AI tools */
					? sprintf( __( 'robots.txt blocks: %s.', 'rankciter' ), implode( ', ', array_map( function ( $ua, $who ) { return $who . ' (' . $ua . ')'; }, array_keys( $blocked ), $blocked ) ) )
					: __( 'robots.txt does not block the main AI crawlers.', 'rankciter' ),
				$blocked ? __( 'If you want to be recommended in AI answers, remove the "Disallow: /" lines for these user agents from robots.txt (or in your SEO plugin\'s robots.txt editor). Blocking only training bots such as GPTBot or CCBot is fine if you prefer, but keep search and live lookup bots allowed.', 'rankciter' ) : '',
			),
		);
	}
}
