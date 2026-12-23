<?php
/**
 * Nạp widget chat ra ngoài web.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TNAC_Frontend {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/** Cấu hình gửi xuống trình duyệt (KHÔNG chứa API key). */
	public static function config() {
		$s = tnac_settings();
		return array(
			'api'          => esc_url_raw( rest_url( 'tnac/v1/chat' ) ),
			'poll'         => esc_url_raw( rest_url( 'tnac/v1/poll' ) ),
			'agent'        => $s['agent_name'],
			'botName'      => $s['bot_name'],
			'subtitle'     => $s['subtitle'],
			'greeting'     => $s['greeting'],
			'quick'        => array_values( array_filter( array_map( 'trim', explode( "\n", (string) $s['quick_replies'] ) ) ) ),
			'launcher'     => $s['launcher_text'],
			'color'        => sanitize_hex_color( $s['color'] ) ? sanitize_hex_color( $s['color'] ) : '#1464F4',
			'avatar'       => esc_url_raw( $s['avatar'] ),
			'position'     => 'left' === $s['position'] ? 'left' : 'right',
			'offsetDesk'   => (int) $s['offset_desktop'],
			'offsetMobile' => (int) $s['offset_mobile'],
			'autoOpen'     => (int) $s['auto_open'],
			'teaser'       => $s['teaser'],
			'teaserDelay'  => (int) $s['teaser_delay'],
			'consent'      => $s['consent'],
			'hotline'      => $s['hotline'],
			'zalo'         => preg_replace( '/\D/', '', (string) $s['zalo'] ),
			'conv'         => array(
				'gads'  => trim( (string) $s['gads_send_to'] ),
				'ga4'   => (int) $s['ga4_event'],
				'fb'    => (int) $s['fb_lead'],
				'dl'    => (int) $s['datalayer'],
			),
		);
	}

	public static function enqueue() {
		if ( ! tnac_setting( 'enabled' ) || is_admin() ) {
			return;
		}
		// Chưa có API key thì chỉ hiện cho quản trị viên (để thử), khách không thấy.
		if ( '' === trim( (string) tnac_setting( 'api_key' ) ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! apply_filters( 'tnac_show_widget', true ) ) {
			return;
		}
		wp_enqueue_style( 'tnac-widget', TNAC_URL . 'assets/widget.css', array(), TNAC_VERSION );
		wp_enqueue_script( 'tnac-widget', TNAC_URL . 'assets/widget.js', array(), TNAC_VERSION, true );
		wp_localize_script( 'tnac-widget', 'TNAC', self::config() );
	}
}
