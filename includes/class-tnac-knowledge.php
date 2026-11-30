<?php
/**
 * Kho kiến thức của AI: mỗi mục là một bài (post type tnac_knowledge).
 * Đăng = AI đang dùng; Bản nháp = tạm tắt.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TNAC_Knowledge {

	const PT    = 'tnac_knowledge';
	const CACHE = 'tnac_knowledge_ctx';
	/** Giới hạn tổng số ký tự kiến thức gửi cho AI mỗi lượt (≈ 100k token). */
	const MAX_CHARS = 300000;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'save_post_' . self::PT, array( __CLASS__, 'flush' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush' ) );
		add_action( 'trashed_post', array( __CLASS__, 'flush' ) );
		add_action( 'transition_post_status', function ( $new, $old, $post ) {
			if ( $post && self::PT === $post->post_type ) {
				self::flush();
			}
		}, 10, 3 );
	}

	public static function register() {
		register_post_type(
			self::PT,
			array(
				'labels'          => array(
					'name'          => 'Kiến thức AI',
					'singular_name' => 'Mục kiến thức',
					'add_new'       => 'Thêm bằng chữ',
					'add_new_item'  => 'Thêm kiến thức bằng chữ',
					'edit_item'     => 'Sửa kiến thức',
					'all_items'     => 'Kiến thức AI',
					'search_items'  => 'Tìm kiến thức',
					'not_found'     => 'Chưa có kiến thức nào. Vào "Dạy AI" để thêm.',
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'tnac-settings',
				'show_in_rest'    => false,
				'supports'        => array( 'title', 'editor', 'page-attributes' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	public static function flush() {
		delete_transient( self::CACHE );
	}

	/** Toàn bộ kiến thức đang bật, dạng chữ để đưa vào system prompt. */
	public static function context() {
		$ctx = get_transient( self::CACHE );
		if ( false !== $ctx ) {
			return $ctx;
		}
		$posts = get_posts(
			array(
				'post_type'      => self::PT,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'orderby'        => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
				'no_found_rows'  => true,
			)
		);
		$ctx = '';
		foreach ( $posts as $p ) {
			$body = trim( wp_strip_all_tags( $p->post_content ) );
			if ( '' === $body ) {
				continue;
			}
			$block = '### ' . $p->post_title . "\n" . $body . "\n\n";
			if ( strlen( $ctx ) + strlen( $block ) > self::MAX_CHARS ) {
				break;
			}
			$ctx .= $block;
		}
		set_transient( self::CACHE, $ctx, DAY_IN_SECONDS );
		return $ctx;
	}

	public static function stats() {
		$c = wp_count_posts( self::PT );
		return array(
			'on'    => (int) ( $c->publish ?? 0 ),
			'off'   => (int) ( $c->draft ?? 0 ),
			'chars' => strlen( self::context() ),
		);
	}

	public static function add( $title, $content, $source = '', $status = 'publish' ) {
		$id = wp_insert_post(
			array(
				'post_type'    => self::PT,
				'post_status'  => $status,
				'post_title'   => wp_strip_all_tags( $title ),
				'post_content' => $content,
			),
			true
		);
		if ( ! is_wp_error( $id ) && $source ) {
			update_post_meta( $id, '_tnac_source', $source );
		}
		self::flush();
		return $id;
	}

	/** Học từ 1 file trong Thư viện (ảnh hoặc PDF). */
	public static function learn_attachment( $att_id, $hint = '' ) {
		$path = get_attached_file( $att_id );
		$mime = (string) get_post_mime_type( $att_id );
		$ok   = array( 'application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'text/plain', 'text/csv' );
		if ( ! $path || ! in_array( $mime, $ok, true ) ) {
			return new WP_Error( 'tnac_type', 'Chỉ nhận ảnh (JPG, PNG, WEBP), PDF hoặc file chữ (TXT, CSV). File: ' . basename( (string) $path ) );
		}
		if ( 0 === strpos( $mime, 'text/' ) ) {
			$text = TNAC_Gemini::extract_text( (string) file_get_contents( $path ), $hint ); // phpcs:ignore
		} else {
			$text = TNAC_Gemini::extract_file( $path, $mime, $hint );
		}
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		$title = get_the_title( $att_id );
		return self::add( $title ? $title : basename( $path ), $text, 'file:' . $att_id );
	}

	/** Học từ 1 trang web. */
	public static function learn_url( $url, $hint = '' ) {
		$url = esc_url_raw( trim( $url ) );
		if ( ! $url ) {
			return new WP_Error( 'tnac_url', 'Đường dẫn không hợp lệ.' );
		}
		$res = wp_safe_remote_get( $url, array( 'timeout' => 25, 'user-agent' => 'Mozilla/5.0 (TNA AI Chat)' ) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'tnac_url', 'Không tải được ' . $url . ': ' . $res->get_error_message() );
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return new WP_Error( 'tnac_url', 'Trang ' . $url . ' trả về mã ' . wp_remote_retrieve_response_code( $res ) );
		}
		$html  = (string) wp_remote_retrieve_body( $res );
		$title = preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ? html_entity_decode( trim( $m[1] ), ENT_QUOTES, 'UTF-8' ) : $url;
		$html  = preg_replace( '#<(script|style|noscript|svg|iframe)[^>]*>.*?</\1>#is', ' ', $html );
		$html  = preg_replace( '#<(br|/p|/div|/li|/h[1-6]|/tr)[^>]*>#i', "\n", $html );
		$text  = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text  = trim( preg_replace( "/[ \t]+/", ' ', preg_replace( "/\n\s*\n+/", "\n", $text ) ) );
		if ( strlen( $text ) < 50 ) {
			return new WP_Error( 'tnac_url', 'Trang ' . $url . ' gần như không có chữ (có thể trang tải bằng JavaScript).' );
		}
		$out = TNAC_Gemini::extract_text( "Nguồn: $url\n\n" . $text, $hint );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return self::add( wp_strip_all_tags( $title ), $out, 'url:' . $url );
	}
}
