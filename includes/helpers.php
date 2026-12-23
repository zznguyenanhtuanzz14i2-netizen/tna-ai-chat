<?php
/**
 * Hàm dùng chung.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Giá trị mặc định của mọi cài đặt. */
function tnac_defaults() {
	return array(
		// Kết nối AI.
		'enabled'        => 1,
		'api_key'        => '',
		'model'          => 'gemini-flash-lite-latest',
		'temperature'    => '0.5',

		// Đại lý.
		'dealer_name'    => get_bloginfo( 'name' ),
		'brand'          => 'VinFast',
		'hotline'        => '',
		'zalo'           => '',
		'address'        => '',
		'hours'          => '8:00 – 17:30, thứ 2 – chủ nhật',
		'instructions'   => '',

		// Giao diện.
		'bot_name'       => 'Trợ lý tư vấn xe',
		'subtitle'       => 'Thường trả lời ngay',
		'greeting'       => "Xin chào anh/chị! Em là trợ lý tư vấn xe.\nAnh/chị đang quan tâm mẫu xe nào để em tư vấn giá, khuyến mãi và trả góp ạ?",
		'quick_replies'  => "Bảng giá xe mới nhất\nKhuyến mãi tháng này\nTính trả góp\nĐăng ký lái thử",
		'launcher_text'  => 'Trợ lý ảo',
		'color'          => '#1464F4',
		'avatar'         => '',
		'position'       => 'right',
		'offset_desktop' => 24,
		'offset_mobile'  => 16,
		'auto_open'      => 0,
		'teaser'         => 'Anh/chị cần báo giá lăn bánh? Hỏi em ngay nhé!',
		'teaser_delay'   => 8,
		'consent'        => 'Bằng việc để lại số Zalo/SĐT, anh/chị đồng ý để đại lý liên hệ tư vấn.',

		// Xin số điện thoại.
		'ask_price'      => 1,
		'ask_finance'    => 1,
		'ask_testdrive'  => 1,
		'ask_after'      => 3,
		'ask_phrase'     => 'Anh/chị cho em xin số Zalo để em tư vấn và gửi báo giá chi tiết ạ?',

		// Lead.
		'lead_emails'    => get_option( 'admin_email' ),
		'save_chats'     => 1,

		// Báo tin & chủ web trả lời.
		'notify_email'   => 1,
		'notify_leave'   => 1,
		'notify_zalo'    => 1,
		'zalo_token'     => '',
		'zalo_mode'      => 'first',
		'agent_name'     => 'Nhân viên tư vấn',
		'live_wait'      => 5,

		// Chuyển đổi.
		'gads_send_to'   => '',
		'ga4_event'      => 1,
		'fb_lead'        => 1,
		'datalayer'      => 1,

		// Chống spam.
		'max_per_session' => 40,
		'max_per_ip_hour' => 80,

		// Cập nhật.
		'update_repo'    => 'zznguyenanhtuanzz14i2-netizen/tna-ai-chat',
		'update_token'   => '',
	);
}

function tnac_settings() {
	static $cache = null;
	if ( null === $cache ) {
		$saved = get_option( 'tnac_settings', array() );
		$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), tnac_defaults() );
	}
	return $cache;
}

function tnac_setting( $key ) {
	$s = tnac_settings();
	return $s[ $key ] ?? '';
}

/**
 * Tìm số điện thoại Việt Nam trong đoạn chữ. Trả về dạng 0xxxxxxxxx hoặc ''.
 * Chấp nhận 0912 345 678, 0912.345.678, +84 912345678, 84912345678.
 */
function tnac_find_phone( $text ) {
	if ( ! preg_match_all( '/(?<![\d])(?:\+?84|0)[\s.\-]?(?:\d[\s.\-]?){8,10}(?![\d])/', (string) $text, $m ) ) {
		return '';
	}
	foreach ( $m[0] as $raw ) {
		$d = preg_replace( '/\D/', '', $raw );
		if ( 0 === strpos( $d, '84' ) ) {
			$d = '0' . substr( $d, 2 );
		}
		// Di động 10 số (03, 05, 07, 08, 09) hoặc cố định 11 số (02x).
		if ( preg_match( '/^0[35789]\d{8}$/', $d ) || preg_match( '/^02\d{9}$/', $d ) ) {
			return $d;
		}
	}
	return '';
}

function tnac_client_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
}

/** Làm sạch URL hoặc chữ ngắn đến từ trình duyệt. */
function tnac_clean( $v, $max = 1000 ) {
	$v = trim( wp_unslash( (string) $v ) );
	$v = function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	return preg_match( '#^https?://#i', $v ) ? esc_url_raw( $v ) : sanitize_text_field( $v );
}
