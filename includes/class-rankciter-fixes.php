<?php
/**
 * Site Fixes: applies the page titles, meta descriptions and image alt text approved in RankCiter, with backups and undo.
 * Only active after a site key from RankCiter is saved. The site contacts rankciter.com; rankciter.com never connects to the site.
 *
 * @package RankCiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RankCiter_Fixes {
	const OPT_KEY     = 'rankciter_connect_key';
	const OPT_STATUS  = 'rankciter_connect_status';
	const HOOK        = 'rankciter_connect_sync';
	const LOCK        = 'rankciter_connect_lock';
	const META_TITLE  = '_rankciter_title';
	const META_DESC   = '_rankciter_description';
	const META_BACKUP = '_rankciter_backup';

	public static function init() {
		self::keep_key();
		// The older "RankCiter Connect" plugin does the same job; let it keep doing it until it is removed.
		if ( class_exists( 'RankCiter_Connect' ) ) {
			return;
		}
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( self::HOOK, array( __CLASS__, 'sync' ) );
		add_action( 'admin_post_rankciter_connect_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_rankciter_connect_sync', array( __CLASS__, 'sync_now' ) );
		add_action( 'admin_post_rankciter_connect_remove', array( __CLASS__, 'remove' ) );

		// Used only when no SEO plugin is active: print our own title and description.
		add_filter( 'pre_get_document_title', array( __CLASS__, 'fallback_title' ), 99 );
		add_action( 'wp_head', array( __CLASS__, 'fallback_description' ), 1 );

		if ( get_option( self::OPT_KEY ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'rankciter_5min', self::HOOK );
		}
	}

	/**
	 * Keep a copy of the site key. Deleting the older RankCiter Connect plugin removes its key option;
	 * the copy puts it back, so the site stays connected.
	 */
	private static function keep_key() {
		$key    = get_option( self::OPT_KEY );
		$backup = get_option( 'rankciter_key_backup' );
		if ( $key && $key !== $backup ) {
			update_option( 'rankciter_key_backup', $key, false );
		} elseif ( ! $key && $backup ) {
			update_option( self::OPT_KEY, $backup, false );
		}
	}

	public static function connected() {
		return (bool) get_option( self::OPT_KEY );
	}

	public static function schedules( $s ) {
		$s['rankciter_5min'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 minutes (RankCiter)', 'rankciter' ),
		);
		return $s;
	}

	public static function activate() {
		if ( get_option( self::OPT_KEY ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'rankciter_5min', self::HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/* ---------- SEO plugin fields ---------- */

	public static function seo_plugin() {
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return 'aioseo';
		}
		return 'none';
	}

	private static function meta_key( $field ) {
		$map = array(
			'rankmath' => array( 'title' => 'rank_math_title', 'description' => 'rank_math_description' ),
			'yoast'    => array( 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc' ),
			'seopress' => array( 'title' => '_seopress_titles_title', 'description' => '_seopress_titles_desc' ),
			'none'     => array( 'title' => self::META_TITLE, 'description' => self::META_DESC ),
		);
		$p = self::seo_plugin();
		return isset( $map[ $p ][ $field ] ) ? $map[ $p ][ $field ] : null;
	}

	/* ---------- Finding the post for a URL ---------- */

	private static function host( $h ) {
		return preg_replace( '/^www\./i', '', strtolower( (string) $h ) );
	}

	private static function resolve( $url ) {
		$u    = wp_parse_url( $url );
		$home = wp_parse_url( home_url( '/' ) );
		if ( empty( $u['host'] ) || empty( $home['host'] ) ) {
			return new WP_Error( 'bad_url', 'Invalid URL.' );
		}
		if ( self::host( $u['host'] ) !== self::host( $home['host'] ) ) {
			return new WP_Error( 'other_site', 'This URL belongs to a different website.' );
		}
		$path      = isset( $u['path'] ) ? trim( $u['path'], '/' ) : '';
		$home_path = isset( $home['path'] ) ? trim( $home['path'], '/' ) : '';
		if ( $path === $home_path && empty( $u['query'] ) ) {
			$front = (int) get_option( 'page_on_front' );
			if ( 'page' === get_option( 'show_on_front' ) && $front ) {
				return $front;
			}
			return new WP_Error( 'home_posts', 'The homepage shows the latest posts, so its title is set in the SEO plugin settings. Change it there.' );
		}
		$id = url_to_postid( $url );
		if ( ! $id ) {
			$id = url_to_postid( '/' === substr( $url, -1 ) ? rtrim( $url, '/' ) : $url . '/' );
		}
		if ( ! $id ) {
			return new WP_Error( 'not_found', 'No post or page was found for this URL. Category and archive pages are not supported yet.' );
		}
		return (int) $id;
	}

	/* ---------- Applying and undoing ---------- */

	private static function backups( $id ) {
		$b = get_post_meta( $id, self::META_BACKUP, true );
		return is_array( $b ) ? $b : array();
	}

	private static function apply_fix( $job ) {
		$field = isset( $job['field'] ) ? $job['field'] : '';
		if ( 'alt' === $field ) {
			return self::apply_alt( $job );
		}
		if ( 'title' !== $field && 'description' !== $field ) {
			return new WP_Error( 'bad_field', 'Only titles, meta descriptions and alt text can be changed.' );
		}
		$key = self::meta_key( $field );
		if ( ! $key ) {
			return new WP_Error( 'seo_plugin', 'All in One SEO is not supported yet. Rank Math, Yoast and SEOPress are.' );
		}
		$value = sanitize_text_field( isset( $job['value'] ) ? (string) $job['value'] : '' );
		$value = mb_substr( $value, 0, 'title' === $field ? 120 : 320 );
		if ( '' === $value ) {
			return new WP_Error( 'empty', 'The new text is empty.' );
		}
		$id = self::resolve( isset( $job['url'] ) ? (string) $job['url'] : '' );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$fix_id  = (string) $job['id'];
		$backups = self::backups( $id );
		if ( ! isset( $backups[ $fix_id ] ) ) {
			$had                = metadata_exists( 'post', $id, $key );
			$backups[ $fix_id ] = array(
				'key'     => $key,
				'had'     => $had,
				'value'   => $had ? (string) get_post_meta( $id, $key, true ) : '',
				'applied' => $value,
				'at'      => time(),
			);
			if ( count( $backups ) > 50 ) {
				$backups = array_slice( $backups, -50, null, true );
			}
			update_post_meta( $id, self::META_BACKUP, $backups );
		}
		update_post_meta( $id, $key, wp_slash( $value ) );
		self::purge( $id );
		return array( 'post_id' => $id );
	}

	private static function undo_fix( $job ) {
		$fix_id = (string) $job['id'];
		$id     = isset( $job['post_id'] ) ? (int) $job['post_id'] : 0;
		if ( ! $id ) {
			$id = self::resolve( isset( $job['url'] ) ? (string) $job['url'] : '' );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
		}
		$backups = self::backups( $id );
		if ( ! isset( $backups[ $fix_id ] ) ) {
			return new WP_Error( 'no_backup', 'No backup was found for this fix.' );
		}
		$b = $backups[ $fix_id ];
		if ( ! empty( $b['undone'] ) ) {
			return array( 'post_id' => $id ); // already undone (the report back may have failed last time)
		}
		if ( isset( $b['type'] ) && 'alt' === $b['type'] ) {
			$res = self::undo_alt( $b );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$backups[ $fix_id ]['undone'] = time();
			update_post_meta( $id, self::META_BACKUP, $backups );
			return array( 'post_id' => $id );
		}
		$now = (string) get_post_meta( $id, $b['key'], true );
		if ( isset( $b['applied'] ) && $now !== $b['applied'] ) {
			return new WP_Error( 'changed', 'The text was changed on the site after this fix, so it was left as it is.' );
		}
		if ( $b['had'] ) {
			update_post_meta( $id, $b['key'], wp_slash( $b['value'] ) );
		} else {
			delete_post_meta( $id, $b['key'] );
		}
		$backups[ $fix_id ]['undone'] = time();
		update_post_meta( $id, self::META_BACKUP, $backups );
		self::purge( $id );
		return array( 'post_id' => $id );
	}

	/* ---------- Image alt text ---------- */

	private static function image_path( $u ) {
		$p    = wp_parse_url( html_entity_decode( (string) $u ) );
		$path = isset( $p['path'] ) ? strtolower( $p['path'] ) : '';
		// Thumbnail sizes (-300x200) and big-image copies (-scaled) are the same image.
		return preg_replace( '/(-\d+x\d+|-scaled)(?=\.[a-z0-9]+$)/', '', $path );
	}

	private static function same_image( $a, $b ) {
		$pa = self::image_path( $a );
		return '' !== $pa && self::image_path( $b ) === $pa;
	}

	private static function find_attachment( $src ) {
		$id = attachment_url_to_postid( $src );
		if ( ! $id ) {
			$full = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+(\?.*)?$)/i', '', $src );
			if ( $full !== $src ) {
				$id = attachment_url_to_postid( $full );
			}
		}
		if ( ! $id ) {
			$scaled = preg_replace( '/(\.[a-z0-9]+)(\?.*)?$/i', '-scaled$1', preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+(\?.*)?$)/i', '', $src ) );
			$id     = attachment_url_to_postid( $scaled );
		}
		return (int) $id;
	}

	/**
	 * Set (or with $alt = null, remove) the alt of matching <img> tags in post content.
	 * $only = null matches images with no or empty alt; a string matches images whose alt is exactly that.
	 */
	private static function content_alt( $html, $src, $only, $alt ) {
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) || false === stripos( (string) $html, '<img' ) ) {
			return null;
		}
		$p       = new WP_HTML_Tag_Processor( $html );
		$changed = false;
		while ( $p->next_tag( 'img' ) ) {
			$s = $p->get_attribute( 'src' );
			if ( ! is_string( $s ) || 0 === strpos( $s, 'data:' ) ) {
				$s = $p->get_attribute( 'data-src' );
			}
			if ( ! is_string( $s ) || ! self::same_image( $s, $src ) ) {
				continue;
			}
			$cur = $p->get_attribute( 'alt' );
			$cur = is_string( $cur ) ? $cur : ( null === $cur ? null : '' );
			$hit = null === $only ? ( null === $cur || '' === trim( $cur ) ) : $cur === $only;
			if ( ! $hit ) {
				continue;
			}
			if ( null === $alt ) {
				$p->remove_attribute( 'alt' );
			} else {
				$p->set_attribute( 'alt', $alt );
			}
			$changed = true;
		}
		return $changed ? $p->get_updated_html() : null;
	}

	private static function save_content( $id, $html ) {
		wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( $html ) ) );
		delete_post_meta( $id, '_elementor_element_cache' );
	}

	private static function apply_alt( $job ) {
		$src = isset( $job['image'] ) ? esc_url_raw( (string) $job['image'] ) : '';
		if ( ! preg_match( '#^https?://#i', $src ) ) {
			return new WP_Error( 'bad_image', 'Invalid image URL.' );
		}
		$value = mb_substr( sanitize_text_field( isset( $job['value'] ) ? (string) $job['value'] : '' ), 0, 150 );
		if ( '' === $value ) {
			return new WP_Error( 'empty', 'The new text is empty.' );
		}
		$fix_id = (string) $job['id'];
		$page   = self::resolve( isset( $job['url'] ) ? (string) $job['url'] : '' );
		$page   = is_wp_error( $page ) ? 0 : (int) $page;
		$att    = self::find_attachment( $src );
		$holder = $page ? $page : $att;
		if ( ! $holder ) {
			return new WP_Error( 'not_found', 'This image is not in the Media Library and the page was not found, so it can\'t be changed from WordPress.' );
		}
		$backups = self::backups( $holder );
		if ( isset( $backups[ $fix_id ] ) ) {
			return array( 'post_id' => $holder ); // applied before; the report back may have failed
		}

		$rec = array( 'type' => 'alt', 'src' => $src, 'applied' => $value, 'page' => $page, 'at' => time() );
		if ( $att ) {
			$cur = (string) get_post_meta( $att, '_wp_attachment_image_alt', true );
			if ( '' === trim( $cur ) ) {
				$rec['att']     = $att;
				$rec['att_had'] = metadata_exists( 'post', $att, '_wp_attachment_image_alt' );
				update_post_meta( $att, '_wp_attachment_image_alt', wp_slash( $value ) );
			}
		}
		if ( $page ) {
			$post = get_post( $page );
			$html = $post ? self::content_alt( $post->post_content, $src, null, $value ) : null;
			if ( null !== $html ) {
				self::save_content( $page, $html );
				$rec['content'] = true;
			}
		}
		if ( empty( $rec['att'] ) && empty( $rec['content'] ) ) {
			return new WP_Error( 'nothing', $att ? 'The image already has alt text in the Media Library, and it isn\'t in the page content. It may be set by the theme or page builder.' : 'This image already has alt text in the page content, or it comes from the theme or page builder.' );
		}
		$backups[ $fix_id ] = $rec;
		if ( count( $backups ) > 50 ) {
			$backups = array_slice( $backups, -50, null, true );
		}
		update_post_meta( $holder, self::META_BACKUP, $backups );
		if ( $page ) {
			self::purge( $page );
		}
		return array( 'post_id' => $holder );
	}

	private static function undo_alt( $b ) {
		$done = false;
		if ( ! empty( $b['att'] ) ) {
			$cur = (string) get_post_meta( $b['att'], '_wp_attachment_image_alt', true );
			if ( $cur === $b['applied'] ) {
				if ( ! empty( $b['att_had'] ) ) {
					update_post_meta( $b['att'], '_wp_attachment_image_alt', '' );
				} else {
					delete_post_meta( $b['att'], '_wp_attachment_image_alt' );
				}
				$done = true;
			}
		}
		if ( ! empty( $b['content'] ) && ! empty( $b['page'] ) ) {
			$post = get_post( $b['page'] );
			$html = $post ? self::content_alt( $post->post_content, $b['src'], $b['applied'], null ) : null;
			if ( null !== $html ) {
				self::save_content( $b['page'], $html );
				$done = true;
			}
		}
		if ( ! $done ) {
			return new WP_Error( 'changed', 'The alt text was changed on the site after this fix, so it was left as it is.' );
		}
		if ( ! empty( $b['page'] ) ) {
			self::purge( $b['page'] );
		}
		return true;
	}

	private static function purge( $id ) {
		clean_post_cache( $id );
		do_action( 'litespeed_purge_post', $id );
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $id );
		}
		if ( function_exists( 'w3tc_flush_post' ) ) {
			w3tc_flush_post( $id );
		}
		if ( function_exists( 'wp_cache_post_change' ) ) {
			wp_cache_post_change( $id );
		}
		do_action( 'rankciter_connect_changed', $id );
	}

	/* ---------- Talking to RankCiter ---------- */

	public static function request( $method, $path, $body = null ) {
		$key = get_option( self::OPT_KEY );
		if ( ! $key ) {
			return new WP_Error( 'no_key', 'Add your site key first.' );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/json',
				'X-RC-Site'     => home_url( '/' ),
				'X-RC-WP'       => get_bloginfo( 'version' ),
				'X-RC-Plugin'   => RANKCITER_VERSION,
				'X-RC-SEO'      => self::seo_plugin(),
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$r = wp_remote_request( RANKCITER_API . $path, $args );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( $code >= 300 ) {
			return new WP_Error( 'http', is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : 'RankCiter returned an error (' . $code . ').' );
		}
		return is_array( $data ) ? $data : array();
	}

	public static function sync() {
		if ( get_transient( self::LOCK ) ) {
			return get_option( self::OPT_STATUS );
		}
		set_transient( self::LOCK, 1, 2 * MINUTE_IN_SECONDS );
		$status        = array( 'time' => time(), 'done' => 0 );
		$data          = self::request( 'GET', '/jobs' );
		if ( is_wp_error( $data ) ) {
			$status['error'] = $data->get_error_message();
		} else {
			$results = array();
			$jobs    = isset( $data['jobs'] ) && is_array( $data['jobs'] ) ? $data['jobs'] : array();
			foreach ( $jobs as $job ) {
				if ( ! is_array( $job ) || empty( $job['id'] ) ) {
					continue;
				}
				$res       = ( isset( $job['action'] ) && 'undo' === $job['action'] ) ? self::undo_fix( $job ) : self::apply_fix( $job );
				$results[] = is_wp_error( $res )
					? array( 'id' => $job['id'], 'ok' => false, 'error' => $res->get_error_message() )
					: array_merge( array( 'id' => $job['id'], 'ok' => true ), $res );
			}
			if ( $results ) {
				$r = self::request( 'POST', '/jobs', array( 'results' => $results ) );
				if ( is_wp_error( $r ) ) {
					$status['error'] = $r->get_error_message();
				}
			}
			$status['done'] = count( $results );
		}
		update_option( self::OPT_STATUS, $status, false );
		delete_transient( self::LOCK );
		return $status;
	}

	/* ---------- Output when there is no SEO plugin ---------- */

	public static function fallback_title( $title ) {
		if ( 'none' !== self::seo_plugin() || ! is_singular() ) {
			return $title;
		}
		$t = get_post_meta( get_queried_object_id(), self::META_TITLE, true );
		return $t ? $t : $title;
	}

	public static function fallback_description() {
		if ( 'none' !== self::seo_plugin() || ! is_singular() ) {
			return;
		}
		$d = get_post_meta( get_queried_object_id(), self::META_DESC, true );
		if ( $d ) {
			echo '<meta name="description" content="' . esc_attr( $d ) . '" />' . "\n";
		}
	}

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'rankciter' ) );
		}
		check_admin_referer( $action );
	}

	private static function back( $msg ) {
		wp_safe_redirect( admin_url( 'admin.php?page=rankciter&tab=connect&rcc=' . $msg ) );
		exit;
	}

	public static function save() {
		self::guard( 'rankciter_connect_save' );
		$key = isset( $_POST['key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key'] ) ) ) : '';
		if ( preg_match( '/^rc_[A-Za-z0-9_-]{20,}$/', $key ) ) {
			update_option( self::OPT_KEY, $key, false );
			delete_option( self::OPT_STATUS );
			wp_clear_scheduled_hook( self::HOOK );
			wp_schedule_event( time() + 300, 'rankciter_5min', self::HOOK );
			delete_transient( 'rankciter_summary' );
			self::sync();
			self::back( 'saved' );
		}
		self::back( 'badkey' );
	}

	public static function sync_now() {
		self::guard( 'rankciter_connect_sync' );
		self::sync();
		self::back( 'synced' );
	}

	public static function remove() {
		self::guard( 'rankciter_connect_remove' );
		delete_option( self::OPT_KEY );
		delete_option( self::OPT_STATUS );
		delete_option( 'rankciter_key_backup' );
		delete_transient( 'rankciter_summary' );
		wp_clear_scheduled_hook( self::HOOK );
		self::back( 'removed' );
	}


	/** The site's AI visibility and audit health from RankCiter, cached for 6 hours. Only called when a site key is saved. */
	public static function summary( $refresh = false ) {
		if ( ! self::connected() ) {
			return null;
		}
		$s = $refresh ? false : get_transient( 'rankciter_summary' );
		if ( false === $s ) {
			$r = self::request( 'GET', '/summary' );
			$s = is_wp_error( $r ) ? array( 'error' => $r->get_error_message() ) : $r;
			set_transient( 'rankciter_summary', $s, is_wp_error( $r ) ? 30 * MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS );
		}
		return $s;
	}

	public static function status() {
		return get_option( self::OPT_STATUS );
	}
}
