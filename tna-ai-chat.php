<?php
/**
 * Plugin Name: Tuấn Nguyễn AI Chat
 * Description: Trợ lý tư vấn xe bằng AI (Google Gemini) cho web đại lý ô tô: học từ chữ, ảnh, PDF, trang web; xin SĐT khách, gửi hội thoại về email, lưu lead, tracking nguồn khách và bắn sự kiện chuyển đổi.
 * Version: 1.2.0
 * Author: Tuấn Nguyễn Ads
 * Author URI: https://dichvuquangcaooto.online/
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: tna-ai-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TNAC_VERSION', '1.2.0' );
define( 'TNAC_FILE', __FILE__ );
define( 'TNAC_DIR', plugin_dir_path( __FILE__ ) );
define( 'TNAC_URL', plugin_dir_url( __FILE__ ) );

require_once TNAC_DIR . 'includes/helpers.php';
require_once TNAC_DIR . 'includes/class-tnac-updater.php';
require_once TNAC_DIR . 'includes/class-tnac-gemini.php';
require_once TNAC_DIR . 'includes/class-tnac-knowledge.php';
require_once TNAC_DIR . 'includes/class-tnac-chat.php';
require_once TNAC_DIR . 'includes/class-tnac-live.php';
require_once TNAC_DIR . 'includes/class-tnac-frontend.php';
if ( is_admin() ) {
	require_once TNAC_DIR . 'includes/class-tnac-admin.php';
}

TNAC_Updater::init();
TNAC_Knowledge::init();
TNAC_Chat::init();
TNAC_Live::init();
TNAC_Frontend::init();
if ( is_admin() ) {
	TNAC_Admin::init();
}

register_activation_hook( __FILE__, function () {
	if ( false === get_option( 'tnac_settings' ) ) {
		add_option( 'tnac_settings', tnac_defaults(), '', false );
	}
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=tnac-settings' ) ) . '">Cài đặt</a>' );
	return $links;
} );
