<?php
/**
 * AI-ready score: how easy a page is for AI assistants to understand and quote.
 * Checked on this site only, from the page content, when the page is saved or first shown in the list.
 *
 * @package RankCiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RankCiter_Ready {
	const META = '_rankciter_ready';
	const VERSION = 4;

	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 20, 2 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		foreach ( array( 'post', 'page' ) as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'column_value' ), 10, 2 );
		}
	}

	public static function post_types() {
		return apply_filters( 'rankciter_ready_post_types', array( 'post', 'page' ) );
	}

	/* ---------- Getting the page's HTML ---------- */

	/** Page HTML for checking: the post content, or for Elementor pages the headings and text widgets. */
	private static function html_of( WP_Post $post ) {
		$html = (string) $post->post_content;
		$el   = get_post_meta( $post->ID, '_elementor_data', true );
		// Pages built with Elementor keep an old plain copy in post_content that misses later edits, so read the Elementor data instead.
		$built = 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true );
		if ( $el && ( $built || strlen( wp_strip_all_tags( $html ) ) < 400 ) ) {
			$data = is_array( $el ) ? $el : json_decode( (string) $el, true );
			if ( is_array( $data ) ) {
				$html = self::elementor_html( $data );
			}
		}
		if ( function_exists( 'do_blocks' ) && has_blocks( $html ) ) {
			$html = do_blocks( $html );
		}
		if ( false === stripos( $html, '<p' ) ) {
			$html = wpautop( $html ); // Classic editor content is stored without paragraph tags.
		}
		return strip_shortcodes( $html );
	}

	private static function elementor_html( array $nodes ) {
		$out = '';
		foreach ( $nodes as $n ) {
			if ( ! is_array( $n ) ) {
				continue;
			}
			$w = isset( $n['widgetType'] ) ? $n['widgetType'] : '';
			$s = isset( $n['settings'] ) && is_array( $n['settings'] ) ? $n['settings'] : array();
			if ( 'heading' === $w && ! empty( $s['title'] ) && preg_match( '/<(nav|details|ul|ol|div|span|svg)\b/i', $s['title'] ) ) {
				// A heading widget used for a logo or a menu, not a real heading.
				continue;
			} elseif ( 'heading' === $w && ! empty( $s['title'] ) ) {
				$tag  = isset( $s['header_size'] ) && preg_match( '/^h[1-6]$/', $s['header_size'] ) ? $s['header_size'] : 'h2';
				$out .= "<{$tag}>" . wp_strip_all_tags( $s['title'] ) . "</{$tag}>";
			} elseif ( 'text-editor' === $w && ! empty( $s['editor'] ) ) {
				$out .= (string) $s['editor'];
			} elseif ( ( 'accordion' === $w || 'toggle' === $w || 'nested-accordion' === $w ) && ! empty( $s['tabs'] ) && is_array( $s['tabs'] ) ) {
				foreach ( $s['tabs'] as $t ) {
					$out .= '<h3>' . ( isset( $t['tab_title'] ) ? wp_strip_all_tags( $t['tab_title'] ) : '' ) . '</h3>' . ( isset( $t['tab_content'] ) ? (string) $t['tab_content'] : '' );
				}
			} elseif ( 'nested-accordion' === $w && ! empty( $s['items'] ) && is_array( $s['items'] ) ) {
				// Nested accordion keeps titles here and the answers in child elements, which are read below.
				foreach ( $s['items'] as $t ) {
					$out .= '<h3>' . ( isset( $t['item_title'] ) ? wp_strip_all_tags( $t['item_title'] ) : '' ) . '</h3>';
				}
			} elseif ( 'icon-list' === $w && ! empty( $s['icon_list'] ) && is_array( $s['icon_list'] ) ) {
				$out .= '<ul>';
				foreach ( $s['icon_list'] as $i ) {
					$out .= '<li>' . ( isset( $i['text'] ) ? wp_strip_all_tags( $i['text'] ) : '' ) . '</li>';
				}
				$out .= '</ul>';
			}
			if ( ! empty( $n['elements'] ) && is_array( $n['elements'] ) ) {
				$out .= self::elementor_html( $n['elements'] );
			}
		}
		return $out;
	}

	/* ---------- The checks ---------- */

	private static function words( $text ) {
		$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) );
		return '' === $text ? 0 : count( preg_split( '/\s+/u', $text ) );
	}

	private static function noindex( $id ) {
		if ( ! get_option( 'blog_public' ) ) {
			return true;
		}
		$rm = get_post_meta( $id, 'rank_math_robots', true );
		if ( is_array( $rm ) && in_array( 'noindex', $rm, true ) ) {
			return true;
		}
		if ( '1' === (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		if ( 'yes' === (string) get_post_meta( $id, '_seopress_robots_index', true ) ) {
			return true;
		}
		return false;
	}

	/** Score one post. Returns [score, checks[]] where each check is [id, ok, label, tip, weight]. */
	public static function analyze( WP_Post $post ) {
		$html  = self::html_of( $post );
		$words = self::words( $html );

		// First real paragraph, before the first subheading. When the page has its own H1, start after it,
		// so a kicker line or header above the title is not mistaken for the opening.
		$first = '';
		$main  = preg_match( '/<\/h1>/i', $html, $h1m, PREG_OFFSET_CAPTURE ) ? substr( $html, $h1m[0][1] + 5 ) : $html;
		$before_h2 = preg_split( '/<h[2-6][^>]*>/i', $main, 2 );
		if ( preg_match_all( '/<p[^>]*>(.*?)<\/p>/is', $before_h2[0], $m ) ) {
			foreach ( $m[1] as $p ) {
				if ( self::words( $p ) >= 8 ) {
					$first = $p;
					break;
				}
			}
		}
		if ( '' === $first && '' !== trim( wp_strip_all_tags( $before_h2[0] ) ) && false === stripos( $before_h2[0], '<p' ) ) {
			$first = $before_h2[0]; // Classic content without <p> tags.
		}
		$fw = self::words( $first );
		// A summary box near the top (TL;DR, Quick answer, Key takeaways) is a short answer too.
		$intro   = wp_strip_all_tags( $before_h2[0] );
		$summary = (bool) preg_match( '/\b(tl;?\s?dr|quick answer|short answer|the short version|key takeaways?|in short|in brief|at a glance|summary)\b/i', $intro );
		if ( ! $summary && isset( $before_h2[1] ) && preg_match( '/^[^<]*(tl;?\s?dr|quick answer|short answer|key takeaways?|in short|at a glance|summary)/i', wp_strip_all_tags( substr( $before_h2[1], 0, 200 ) ) ) ) {
			$summary = true; // The summary box is the first section, under its own subheading.
		}
		$answer = ( $fw >= 15 && $fw <= 80 ) || $summary;

		preg_match_all( '/<h([2-4])[^>]*>(.*?)<\/h\1>/is', $html, $hm );
		$headings  = array_map( 'wp_strip_all_tags', $hm[2] );
		$questions = array_filter(
			$headings,
			function ( $h ) {
				$h = trim( html_entity_decode( $h, ENT_QUOTES, 'UTF-8' ) );
				return '?' === substr( $h, -1 ) || preg_match( '/^(how|what|why|when|where|who|which|can|do|does|is|are|should|will)\b/i', $h );
			}
		);
		$faq = (bool) preg_match( '/<h[2-4][^>]*>[^<]*(faq|frequently asked|questions)[^<]*<\/h[2-4]>/i', $html )
			|| false !== strpos( (string) $post->post_content, 'wp:rank-math/faq-block' )
			|| false !== strpos( (string) $post->post_content, 'wp:yoast/faq-block' )
			|| count( $questions ) >= 3;
		$lists   = (bool) preg_match( '/<(ul|ol|table)[\s>]/i', $html );
		$numbers = preg_match_all( '/(\$|£|€)?\b\d[\d,.]*\s*(%|percent|years?|months?|days?|hours?|minutes?|miles?|km|\+)?/i', wp_strip_all_tags( $html ) );
		$fresh   = ( time() - strtotime( $post->post_modified_gmt . ' UTC' ) ) < YEAR_IN_SECONDS;
		$author  = (bool) get_the_author_meta( 'display_name', (int) $post->post_author );

		$checks = array(
			array( 'indexable', ! self::noindex( $post->ID ), __( 'Search engines and AI may show this page', 'rankciter' ), __( 'The page is set to noindex (or the whole site discourages search engines), so AI search tools skip it.', 'rankciter' ), 20 ),
			array( 'answer', $answer, __( 'Starts with a short, direct answer', 'rankciter' ), __( 'Open with 2-3 sentences (about 20-60 words) that answer the main question of the page. AI assistants quote opening answers most.', 'rankciter' ), 20 ),
			array( 'questions', count( $questions ) >= 1, __( 'Has subheadings phrased as questions', 'rankciter' ), __( 'Write a few subheadings the way customers ask, such as "How much does it cost?". Assistants match them to questions people type.', 'rankciter' ), 15 ),
			array( 'faq', $faq, __( 'Has an FAQ section', 'rankciter' ), __( 'Add 3-6 short questions and answers near the end. Keep each answer to 2-3 sentences.', 'rankciter' ), 15 ),
			array( 'facts', $numbers >= 3, __( 'Includes specific facts and numbers', 'rankciter' ), __( 'Add concrete details: prices, times, years of experience, areas served, results. Specific facts get quoted, vague claims do not.', 'rankciter' ), 10 ),
			array( 'structure', count( $headings ) >= 2 && $lists, __( 'Easy to scan (subheadings and a list or table)', 'rankciter' ), __( 'Break the page into sections with subheadings, and use a list or table for steps, prices or options.', 'rankciter' ), 10 ),
			array( 'depth', $words >= 300, __( 'Enough content to answer the question', 'rankciter' ), __( 'Pages under about 300 words rarely answer a question well. Add the details customers ask about.', 'rankciter' ), 5 ),
			array( 'fresh', $fresh && $author, __( 'Updated in the last 12 months, with an author', 'rankciter' ), __( 'Review the page, update anything out of date and save it. Show who wrote it. AI tools prefer current, attributed content.', 'rankciter' ), 5 ),
		);
		$score = 0;
		foreach ( $checks as $c ) {
			if ( $c[1] ) {
				$score += $c[4];
			}
		}
		return array( $score, $checks, $words );
	}

	/** Cached result for a post, recomputed when the content changed. */
	public static function get( $post, $compute = true ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return null;
		}
		$hash  = md5( $post->post_modified_gmt . '|' . self::VERSION );
		$saved = get_post_meta( $post->ID, self::META, true );
		if ( is_array( $saved ) && isset( $saved['h'] ) && $saved['h'] === $hash ) {
			return $saved;
		}
		if ( ! $compute ) {
			return null;
		}
		list( $score, $checks, $words ) = self::analyze( $post );
		$fails = array();
		foreach ( $checks as $c ) {
			if ( ! $c[1] ) {
				$fails[] = $c[0];
			}
		}
		$out = array( 'h' => $hash, 's' => $score, 'f' => $fails, 'w' => $words );
		update_post_meta( $post->ID, self::META, $out );
		return $out;
	}

	public static function on_save( $id, $post ) {
		if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || 'publish' !== $post->post_status || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return;
		}
		self::get( $post );
	}

	public static function grade( $score ) {
		if ( $score >= 80 ) {
			return array( 'good', __( 'Good', 'rankciter' ) );
		}
		if ( $score >= 50 ) {
			return array( 'ok', __( 'Needs work', 'rankciter' ) );
		}
		return array( 'poor', __( 'Weak', 'rankciter' ) );
	}

	/* ---------- Editor box and list column ---------- */

	public static function meta_box() {
		foreach ( self::post_types() as $type ) {
			add_meta_box( 'rankciter-ready', __( 'AI-ready score (RankCiter)', 'rankciter' ), array( __CLASS__, 'render_box' ), $type, 'side', 'default' );
		}
	}

	public static function render_box( $post ) {
		if ( 'publish' !== $post->post_status ) {
			echo '<p>' . esc_html__( 'Publish the page to see its AI-ready score.', 'rankciter' ) . '</p>';
			return;
		}
		list( $score, $checks ) = self::analyze( $post );
		list( $cls, $label )    = self::grade( $score );
		echo '<p class="rankciter-score rankciter-' . esc_attr( $cls ) . '"><strong>' . esc_html( $score ) . '/100</strong> ' . esc_html( $label ) . '</p><ul class="rankciter-checks">';
		foreach ( $checks as $c ) {
			echo '<li class="' . ( $c[1] ? 'ok' : 'no' ) . '"><span aria-hidden="true">' . ( $c[1] ? '&#10003;' : '&#10007;' ) . '</span> ' . esc_html( $c[2] );
			if ( ! $c[1] ) {
				echo '<br><small>' . esc_html( $c[3] ) . '</small>';
			}
			echo '</li>';
		}
		echo '</ul><p><small>' . esc_html__( 'Updates when you save the page.', 'rankciter' ) . '</small></p>';
	}

	public static function column( $cols ) {
		$cols['rankciter_ready'] = __( 'AI-ready', 'rankciter' );
		return $cols;
	}

	public static function column_value( $col, $id ) {
		if ( 'rankciter_ready' !== $col ) {
			return;
		}
		$r = self::get( $id, false );
		if ( ! $r ) {
			echo '<span aria-hidden="true">&ndash;</span>';
			return;
		}
		list( $cls ) = self::grade( (int) $r['s'] );
		echo '<span class="rankciter-pill rankciter-' . esc_attr( $cls ) . '">' . esc_html( (int) $r['s'] ) . '</span>';
	}
}
