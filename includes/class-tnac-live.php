<?php
/**
 * Chat trực tiếp: báo Zalo / email khi khách nhắn, chủ web vào trả lời, AI tự nhường.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TNAC_Live {

	const OPT      = 'tnac_zalo';
	const API      = 'https://bot-api.zaloplatforms.com/bot';
	const LINK_TTL = 604800; // Link trả lời dùng được 7 ngày.
	const SESSION  = 1800;   // Chủ web giữ cuộc chat 30 phút kể từ lần trả lời cuối.
	const MAX_HOUR = 60;     // Tối đa số lượt báo mỗi giờ (chống spam làm ngập Zalo / email).

	private static $queue = array();

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'page' ), 0 );
		add_action( 'admin_post_tnac_zalo', array( __CLASS__, 'do_admin' ) );
	}

	public static function routes() {
		foreach ( array( 'poll', 'live', 'zalo' ) as $r ) {
			register_rest_route(
				'tnac/v1',
				'/' . $r,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_' . $r ),
					'permission_callback' => '__return_true', // Mỗi hàm tự kiểm tra mã phiên / chữ ký / secret.
				)
			);
		}
	}

	/* ---------------------------------------------------------------
	 * Trạng thái: AI hay chủ web đang trả lời
	 * ------------------------------------------------------------- */

	/** Chủ web đang giữ cuộc chat? Khách chờ quá số phút cài đặt mà chưa ai trả lời → coi như không. */
	public static function is_human( $id ) {
		$h = self::human( $id );
		if ( ! $h || time() >= $h['until'] ) {
			return false;
		}
		$since = self::waiting_since( TNAC_Chat::msgs( $id ) );
		return ! $since || time() - max( $since, $h['at'] ) < self::wait_seconds();
	}

	public static function take( $id ) {
		update_post_meta( $id, '_tnac_human', array( 'at' => time(), 'until' => time() + self::SESSION ) );
	}

	public static function release( $id ) {
		delete_post_meta( $id, '_tnac_human' );
	}

	private static function human( $id ) {
		wp_cache_delete( $id, 'post_meta' );
		$h = get_post_meta( $id, '_tnac_human', true );
		return is_array( $h ) && isset( $h['at'], $h['until'] ) ? $h : null;
	}

	private static function wait_seconds() {
		return MINUTE_IN_SECONDS * max( 1, (int) tnac_setting( 'live_wait' ) );
	}

	/** Thời điểm tin đầu tiên của khách chưa được ai trả lời (0 = không có). */
	private static function waiting_since( $msgs ) {
		$at = 0;
		for ( $i = count( $msgs ) - 1; $i >= 0 && 'user' === $msgs[ $i ]['r']; $i-- ) {
			$at = (int) $msgs[ $i ]['at'];
		}
		return $at;
	}

	/** Chủ web gửi 1 tin cho khách. */
	public static function say( $id, $text ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 2000 ) : substr( $text, 0, 2000 );
		if ( '' === $text ) {
			return false;
		}
		self::take( $id );
		return null !== TNAC_Chat::append( $id, 'owner', $text );
	}

	/* ---------------------------------------------------------------
	 * Khung chat của khách hỏi tin mới
	 * ------------------------------------------------------------- */

	public static function rest_poll( WP_REST_Request $req ) {
		$sid   = (string) $req->get_param( 'sid' );
		$after = (int) $req->get_param( 'after' );
		$id    = preg_match( '/^[A-Za-z0-9]{16,64}$/', $sid ) ? TNAC_Chat::find( $sid ) : 0;
		if ( ! $id || $after < 1 ) {
			return new WP_REST_Response( array( 'msgs' => array() ), 200 );
		}
		if ( time() - (int) get_post_meta( $id, '_tnac_seen', true ) > 20 ) {
			update_post_meta( $id, '_tnac_seen', time() );
		}
		// Chủ web đã vào nhưng để khách chờ quá lâu → AI trả lời thay.
		if ( self::human( $id ) && self::waiting_since( TNAC_Chat::msgs( $id ) ) && ! self::is_human( $id ) ) {
			TNAC_Chat::ai_fallback( $id );
		}
		return new WP_REST_Response( self::since( $id, $after ), 200 );
	}

	/** Các tin KHÔNG phải của khách kể từ vị trí $after. */
	public static function since( $id, $after ) {
		$msgs = TNAC_Chat::msgs( $id );
		$out  = array();
		foreach ( $msgs as $i => $m ) {
			if ( $i >= $after && 'user' !== $m['r'] ) {
				$out[] = array( 'i' => $i, 'r' => $m['r'], 't' => $m['t'] );
			}
		}
		return array( 'n' => count( $msgs ), 'msgs' => $out, 'human' => self::is_human( $id ) );
	}

	/* ---------------------------------------------------------------
	 * Link trả lời (không cần đăng nhập, có chữ ký + hạn dùng)
	 * ------------------------------------------------------------- */

	private static function sign( $id, $exp ) {
		return substr( hash_hmac( 'sha256', 'tnac_live|' . $id . '|' . $exp, wp_salt( 'auth' ) ), 0, 40 );
	}

	public static function link( $id ) {
		$exp = time() + self::LINK_TTL;
		return home_url( '/?tnac_live=' . (int) $id . '&k=' . $exp . '-' . self::sign( $id, $exp ) );
	}

	private static function check_key( $id, $key ) {
		if ( ! $id || ! is_string( $key ) || ! preg_match( '/^(\d{10,11})-([a-f0-9]{40})$/', $key, $m ) ) {
			return false;
		}
		return time() < (int) $m[1] && hash_equals( self::sign( $id, (int) $m[1] ), $m[2] ) && TNAC_Chat::PT === get_post_type( $id );
	}

	public static function rest_live( WP_REST_Request $req ) {
		$id = (int) $req->get_param( 'id' );
		if ( ! self::check_key( $id, $req->get_param( 'k' ) ) ) {
			return new WP_REST_Response( array( 'error' => 'Link hết hạn hoặc không đúng. Mở lại từ thông báo mới nhất hoặc trong WP Admin.' ), 403 );
		}
		switch ( (string) $req->get_param( 'do' ) ) {
			case 'send':
				if ( ! self::say( $id, $req->get_param( 'text' ) ) ) {
					return new WP_REST_Response( array( 'error' => 'Chưa gửi được, thử lại giúp em.' ), 500 );
				}
				break;
			case 'take':
				self::take( $id );
				break;
			case 'release':
				self::release( $id );
				if ( self::waiting_since( TNAC_Chat::msgs( $id ) ) ) {
					TNAC_Chat::ai_fallback( $id );
				}
				break;
		}
		$t    = (array) get_post_meta( $id, '_tnac_track', true );
		$seen = max( (int) get_post_meta( $id, '_tnac_seen', true ), self::last_user_at( $id ) );
		return new WP_REST_Response(
			array(
				'msgs'   => TNAC_Chat::msgs( $id ),
				'human'  => self::is_human( $id ),
				'phone'  => (string) get_post_meta( $id, '_tnac_phone', true ),
				'source' => self::source( $t ),
				'page'   => (string) ( $t['title'] ?? '' ),
				'away'   => $seen ? time() - $seen : -1,
			),
			200
		);
	}

	private static function last_user_at( $id ) {
		$at = 0;
		foreach ( TNAC_Chat::msgs( $id ) as $m ) {
			$at = 'user' === $m['r'] ? (int) $m['at'] : $at;
		}
		return $at;
	}

	private static function source( $t ) {
		if ( ! class_exists( 'TNAC_Admin' ) ) {
			require_once TNAC_DIR . 'includes/class-tnac-admin.php';
		}
		return TNAC_Admin::source_label( $t );
	}

	/** Trang trả lời khách, mở từ link trong Zalo / email. */
	public static function page() {
		if ( empty( $_GET['tnac_live'] ) ) { // phpcs:ignore
			return;
		}
		$id  = absint( $_GET['tnac_live'] ); // phpcs:ignore
		$key = sanitize_text_field( wp_unslash( $_GET['k'] ?? '' ) ); // phpcs:ignore
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'tnac live' );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		header( 'Content-Type: text/html; charset=utf-8' );
		$ok = self::check_key( $id, $key );
		status_header( $ok ? 200 : 403 );
		$cfg = array(
			'api'   => esc_url_raw( rest_url( 'tnac/v1/live' ) ),
			'id'    => $id,
			'k'     => $key,
			'bot'   => (string) tnac_setting( 'bot_name' ),
			'agent' => (string) tnac_setting( 'agent_name' ),
			'wait'  => (int) ( self::wait_seconds() / MINUTE_IN_SECONDS ),
		);
		include TNAC_DIR . 'includes/live-page.php';
		exit;
	}

	/* ---------------------------------------------------------------
	 * Báo tin
	 * ------------------------------------------------------------- */

	/**
	 * Xếp hàng báo tin, gửi sau khi khách đã nhận câu trả lời để khung chat không bị chậm.
	 * $kind: new = tin đầu tiên, lead = vừa để lại SĐT, msg = tin tiếp theo.
	 */
	public static function notify( $id, $kind, $msg, $reply, $human ) {
		$zalo  = self::zalo_ready() && ( 'msg' !== $kind || $human || 'all' === tnac_setting( 'zalo_mode' ) );
		$email = 'new' === $kind && tnac_setting( 'notify_email' ); // Có SĐT thì đã có email lead riêng.
		if ( ! $zalo && ! $email ) {
			return;
		}
		$key = 'tnac_notify_' . gmdate( 'YmdH' );
		$n   = (int) get_transient( $key );
		if ( $n >= self::MAX_HOUR && 'lead' !== $kind ) {
			return;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		if ( ! self::$queue ) {
			add_action( 'shutdown', array( __CLASS__, 'flush' ), 20 );
		}
		self::$queue[] = compact( 'id', 'kind', 'msg', 'reply', 'human', 'zalo', 'email' );
	}

	public static function flush() {
		ignore_user_abort( true );
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		foreach ( self::$queue as $q ) {
			$q['zalo'] && self::zalo_broadcast( self::text( $q, true ) );
			$q['email'] && self::email( $q );
		}
		self::$queue = array();
	}

	private static function cut( $s, $n ) {
		$s = trim( str_replace( '**', '', (string) $s ) );
		return mb_strlen( $s ) > $n ? mb_substr( $s, 0, $n ) . '…' : $s;
	}

	private static function text( $q, $zalo ) {
		$id    = $q['id'];
		$t     = (array) get_post_meta( $id, '_tnac_track', true );
		$phone = (string) get_post_meta( $id, '_tnac_phone', true );
		$heads = array( 'new' => 'KHÁCH MỚI ĐANG CHAT', 'lead' => 'KHÁCH VỪA ĐỂ LẠI SĐT', 'msg' => 'KHÁCH NHẮN TIẾP' );
		$s     = $heads[ $q['kind'] ] . ' #' . $id . "\n" . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . "\n\n";
		$s    .= 'Khách: ' . self::cut( $q['msg'], 500 ) . "\n";
		if ( '' !== (string) $q['reply'] ) {
			$s .= 'AI: ' . self::cut( $q['reply'], 350 ) . "\n";
		}
		$s .= $phone ? "SĐT: $phone\n" : '';
		if ( 'msg' !== $q['kind'] ) {
			$s .= 'Nguồn: ' . self::source( $t ) . "\n";
			$s .= ! empty( $t['title'] ) ? 'Đang xem: ' . self::cut( $t['title'], 120 ) . "\n" : '';
		}
		$s .= "\nVào trả lời khách: " . self::link( $id );
		if ( $zalo ) {
			$s .= "\nHoặc nhắn ngay tại đây: #$id nội dung trả lời";
		}
		return $s;
	}

	private static function email( $q ) {
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = '[Chatbot] Khách đang chat #' . $q['id'] . ' – ' . $site;
		wp_mail( TNAC_Chat::emails(), $subject, self::text( $q, false ) . "\n\nLink dùng được 7 ngày. Ai có link đều trả lời được khách, đừng chuyển tiếp cho người ngoài.\n" );
	}

	/* ---------------------------------------------------------------
	 * Zalo Bot
	 * ------------------------------------------------------------- */

	public static function state() {
		$o = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $o ) ? $o : array(), array( 'bot' => '', 'secret' => '', 'token' => '', 'code' => '', 'code_exp' => 0, 'chats' => array(), 'error' => '' ) );
	}

	private static function save( $changes ) {
		update_option( self::OPT, array_merge( self::state(), $changes ), false );
	}

	private static function zalo_ready() {
		$z = self::state();
		return tnac_setting( 'notify_zalo' ) && $z['chats'] && '' !== (string) tnac_setting( 'zalo_token' );
	}

	/** @return array|WP_Error Phần "result" của Zalo. */
	private static function zalo( $method, $body = array() ) {
		$token = trim( (string) tnac_setting( 'zalo_token' ) );
		if ( '' === $token ) {
			return new WP_Error( 'tnac_zalo', 'Chưa nhập Zalo Bot Token.' );
		}
		$res = wp_remote_post(
			self::API . $token . '/' . $method,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( (object) $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			// Không để lộ token nằm trong địa chỉ API.
			return new WP_Error( 'tnac_zalo', 'Không gọi được Zalo: ' . str_replace( $token, '***', $res->get_error_message() ) );
		}
		$j = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $j['ok'] ) ) {
			$code = (int) ( $j['error_code'] ?? wp_remote_retrieve_response_code( $res ) );
			$why  = 429 === $code ? 'hết hạn mức tin nhắn của gói Zalo Bot' : sanitize_text_field( (string) ( $j['description'] ?? '' ) );
			return new WP_Error( 'tnac_zalo', "Zalo báo lỗi $code" . ( $why ? ": $why" : '' ) );
		}
		return (array) ( $j['result'] ?? array() );
	}

	private static function zalo_send( $chat, $text ) {
		return self::zalo( 'sendMessage', array( 'chat_id' => (string) $chat, 'text' => mb_substr( $text, 0, 2000 ) ) );
	}

	/** Gửi cho mọi người đã liên kết. Trả về lỗi cuối cùng ('' = ổn). */
	private static function zalo_broadcast( $text ) {
		$z   = self::state();
		$err = '';
		foreach ( $z['chats'] as $chat => $name ) {
			$r = self::zalo_send( $chat, $text );
			if ( is_wp_error( $r ) ) {
				$err = wp_date( 'H:i d/m' ) . ' – ' . $name . ': ' . $r->get_error_message();
			}
		}
		if ( $err !== $z['error'] ) {
			self::save( array( 'error' => $err ) );
		}
		return $err;
	}

	/** Zalo gọi về khi có người nhắn cho bot. */
	public static function rest_zalo( WP_REST_Request $req ) {
		$z      = self::state();
		$secret = (string) $req->get_header( 'x_bot_api_secret_token' );
		if ( '' === $z['secret'] || ! hash_equals( $z['secret'], $secret ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 403 );
		}
		$b    = (array) $req->get_json_params();
		$b    = isset( $b['result'] ) && is_array( $b['result'] ) ? $b['result'] : $b;
		$m    = isset( $b['message'] ) && is_array( $b['message'] ) ? $b['message'] : array();
		$chat = isset( $m['chat']['id'] ) ? sanitize_text_field( (string) $m['chat']['id'] ) : '';
		$text = isset( $m['text'] ) ? trim( (string) $m['text'] ) : '';
		$mid  = (string) ( $m['message_id'] ?? '' );
		$done = new WP_REST_Response( array( 'ok' => true ), 200 );
		if ( '' === $chat || ! empty( $m['from']['is_bot'] ) ) {
			return $done;
		}
		if ( '' !== $mid ) { // Zalo gửi lại cùng 1 tin → bỏ qua, tránh trả lời khách 2 lần.
			$k = 'tnac_zm_' . md5( $mid );
			if ( get_transient( $k ) ) {
				return $done;
			}
			set_transient( $k, 1, HOUR_IN_SECONDS );
		}

		if ( ! isset( $z['chats'][ $chat ] ) ) {
			if ( $z['code'] && time() < $z['code_exp'] && false !== stripos( $text, $z['code'] ) ) {
				$name                = sanitize_text_field( (string) ( $m['from']['display_name'] ?? 'Người nhận' ) );
				$z['chats'][ $chat ] = $name ? $name : 'Người nhận';
				self::save( array( 'chats' => $z['chats'] ) );
				self::zalo_send( $chat, 'Đã kết nối. Từ giờ có khách chat trên ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' em sẽ báo ngay tại đây.' );
			}
			return $done; // Người lạ: im lặng.
		}

		self::zalo_send( $chat, self::zalo_command( $text ) );
		return $done;
	}

	/** Người đã liên kết nhắn "#123 nội dung" → chuyển tới khách. Trả về câu bot đáp lại. */
	private static function zalo_command( $text ) {
		$live = self::live_ids();
		if ( preg_match( '/#(\d+)\s*(.*)$/su', $text, $m ) ) {
			$id   = (int) $m[1];
			$text = trim( $m[2] );
			if ( TNAC_Chat::PT !== get_post_type( $id ) ) {
				return "Không thấy cuộc chat #$id.";
			}
		} elseif ( 1 === count( $live ) ) {
			$id = $live[0];
		} else {
			return $live
				? 'Đang có ' . count( $live ) . " khách chat. Ghi rõ số ở đầu tin để em gửi đúng người, ví dụ:\n#" . $live[0] . " Dạ xe có sẵn ạ\n\nĐang chat: #" . implode( ', #', $live )
				: "Không có khách nào chat trong 30 phút qua. Muốn nhắn cuộc cũ thì ghi: #số nội dung";
		}
		if ( '' === $text ) {
			return "Ghi thêm nội dung sau #$id, hoặc mở: " . self::link( $id );
		}
		if ( 'ai' === strtolower( $text ) ) {
			self::release( $id );
			return "Đã trả cuộc chat #$id lại cho AI.";
		}
		if ( ! self::say( $id, $text ) ) {
			return "CHƯA gửi được cho khách #$id. Anh/chị thử lại hoặc mở: " . self::link( $id );
		}
		$gone = time() - max( (int) get_post_meta( $id, '_tnac_seen', true ), self::last_user_at( $id ) ) > 120;
		return "Đã gửi cho khách #$id." . ( $gone ? ' Khách có thể đã rời web, chỉ thấy tin khi quay lại.' : '' ) . " Nhắn \"#$id ai\" để AI trả lời tiếp.";
	}

	/** Các cuộc chat có tin trong 30 phút qua, mới nhất trước. */
	private static function live_ids() {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => TNAC_Chat::PT,
					'post_status'    => 'any',
					'posts_per_page' => 10,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'orderby'        => 'modified',
					'date_query'     => array( array( 'column' => 'post_modified_gmt', 'after' => '30 minutes ago' ) ),
				)
			)
		);
	}

	/* ---------------------------------------------------------------
	 * Quản trị: kết nối Zalo Bot
	 * ------------------------------------------------------------- */

	public static function admin_box() {
		$z = self::state();
		$token = '' !== (string) tnac_setting( 'zalo_token' );
		$btn   = function ( $do, $label, $class = '', $extra = '' ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 6px 6px 0"><input type="hidden" name="action" value="tnac_zalo"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="chat" value="' . esc_attr( $extra ) . '">';
			wp_nonce_field( 'tnac_zalo' );
			echo '<button class="button ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
		};
		echo '<div class="tnac-box" id="tnac-zalo-box"><h2>Kết nối Zalo Bot</h2>';
		if ( ! $token ) {
			echo '<p>Dán <b>Zalo Bot Token</b> ở mục 5 rồi bấm Lưu cài đặt, nút kết nối sẽ hiện ở đây.</p></div>';
			return;
		}
		if ( ! self::connected( $z ) ) {
			echo '<p>Đã có token. Bấm nút dưới để nối bot với web này.</p>';
			$btn( 'connect', 'Kết nối bot', 'button-primary' );
			echo '</div>';
			return;
		}
		echo '<p class="tnac-ok">Đã nối với bot <b>' . esc_html( $z['bot'] ) . '</b>.</p>';
		if ( $z['chats'] ) {
			echo '<p><b>Người nhận thông báo:</b></p>';
			foreach ( $z['chats'] as $chat => $name ) {
				echo '<p>' . esc_html( $name ) . ' ';
				$btn( 'remove', 'Gỡ', '', $chat );
				echo '</p>';
			}
		}
		if ( $z['code'] && time() < $z['code_exp'] ) {
			echo '<p><b>Thêm người nhận:</b> trên Zalo cần nhận thông báo, mở bot <b>' . esc_html( $z['bot'] ) . '</b> và nhắn mã này (dùng được tới ' . esc_html( wp_date( 'H:i d/m', $z['code_exp'] ) ) . '):</p><p style="font-size:22px;letter-spacing:2px"><code>' . esc_html( $z['code'] ) . '</code></p><p>Nhắn xong thì tải lại trang này để xem tên người nhận.</p>';
		}
		if ( $z['error'] ) {
			echo '<p class="tnac-bad">Lỗi gửi gần nhất: ' . esc_html( $z['error'] ) . '</p>';
		}
		$btn( 'code', 'Tạo mã thêm người nhận' );
		if ( $z['chats'] ) {
			$btn( 'test', 'Gửi thử', 'button-primary' );
		}
		$btn( 'connect', 'Kết nối lại' );
		echo '</div>';
	}

	/** Đổi token thì phải kết nối lại. */
	private static function connected( $z ) {
		return '' !== $z['bot'] && hash_equals( (string) $z['token'], wp_hash( (string) tnac_setting( 'zalo_token' ) ) );
	}

	private static function new_code() {
		return array( 'code' => strtoupper( wp_generate_password( 8, false ) ), 'code_exp' => time() + DAY_IN_SECONDS );
	}

	public static function do_admin() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'tnac_zalo' ) ) {
			wp_die( 'Không có quyền.' );
		}
		$ok  = '';
		$err = '';
		$z   = self::state();
		switch ( sanitize_key( $_POST['do'] ?? '' ) ) {
			case 'connect':
				$me = self::zalo( 'getMe' );
				if ( is_wp_error( $me ) ) {
					$err = $me->get_error_message();
					break;
				}
				$secret = wp_generate_password( 40, false );
				$old    = $z['secret'];
				self::save( array( 'secret' => $secret ) ); // Lưu trước: Zalo có thể gọi thử ngay.
				$r = self::zalo( 'setWebhook', array( 'url' => rest_url( 'tnac/v1/zalo' ), 'secret_token' => $secret ) );
				if ( is_wp_error( $r ) ) {
					self::save( array( 'secret' => $old ) );
					$err = $r->get_error_message();
					break;
				}
				$name    = sanitize_text_field( (string) ( $me['display_name'] ?? $me['account_name'] ?? $me['id'] ?? 'Zalo Bot' ) );
				$changes = array( 'bot' => $name, 'token' => wp_hash( (string) tnac_setting( 'zalo_token' ) ), 'error' => '' ) + self::new_code();
				if ( ! self::connected( $z ) ) {
					$changes['chats'] = array(); // Bot khác → mã người nhận cũ không dùng được.
				}
				self::save( $changes );
				$ok = "Đã nối với bot $name. Giờ nhắn mã bên dưới cho bot để nhận thông báo.";
				break;
			case 'code':
				self::save( self::new_code() );
				$ok = 'Đã tạo mã mới.';
				break;
			case 'remove':
				unset( $z['chats'][ sanitize_text_field( wp_unslash( $_POST['chat'] ?? '' ) ) ] );
				self::save( array( 'chats' => $z['chats'] ) );
				$ok = 'Đã gỡ người nhận.';
				break;
			case 'test':
				$err = self::zalo_broadcast( 'Tin thử từ ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ': thông báo chat đang hoạt động.' );
				$ok  = $err ? '' : 'Đã gửi tin thử, kiểm tra Zalo.';
				break;
		}
		set_transient( 'tnac_notice_' . get_current_user_id(), array( 'ok' => array_filter( array( $ok ) ), 'err' => array_filter( array( $err ) ), 'kind' => 'zalo' ), 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=tnac-settings#tnac-zalo-box' ) );
		exit;
	}
}
