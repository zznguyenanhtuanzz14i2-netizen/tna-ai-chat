<?php
/**
 * Trang quản trị: Cài đặt, Dạy AI, Hội thoại & Lead.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TNAC_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_tnac_test', array( __CLASS__, 'do_test' ) );
		add_action( 'admin_post_tnac_teach', array( __CLASS__, 'do_teach' ) );
		add_action( 'admin_post_tnac_check_update', array( __CLASS__, 'do_check_update' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );

		// Danh sách hội thoại.
		add_filter( 'manage_' . TNAC_Chat::PT . '_posts_columns', array( __CLASS__, 'chat_cols' ) );
		add_action( 'manage_' . TNAC_Chat::PT . '_posts_custom_column', array( __CLASS__, 'chat_col' ), 10, 2 );
		add_action( 'add_meta_boxes_' . TNAC_Chat::PT, array( __CLASS__, 'chat_box' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'chat_row_actions' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'chat_filter' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'chat_filter_query' ) );

		// Kiến thức.
		add_filter( 'manage_' . TNAC_Knowledge::PT . '_posts_columns', array( __CLASS__, 'kb_cols' ) );
		add_action( 'manage_' . TNAC_Knowledge::PT . '_posts_custom_column', array( __CLASS__, 'kb_col' ), 10, 2 );
		add_filter( 'use_block_editor_for_post_type', function ( $use, $pt ) {
			return in_array( $pt, array( TNAC_Knowledge::PT, TNAC_Chat::PT ), true ) ? false : $use;
		}, 10, 2 );
	}

	public static function menu() {
		add_menu_page( 'Tuấn Nguyễn AI Chat', 'AI Chat', 'manage_options', 'tnac-settings', array( __CLASS__, 'page_settings' ), 'dashicons-format-chat', 58 );
		add_submenu_page( 'tnac-settings', 'Cài đặt AI Chat', 'Cài đặt', 'manage_options', 'tnac-settings', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( 'tnac-settings', 'Dạy AI', 'Dạy AI (chữ, ảnh, PDF, web)', 'manage_options', 'tnac-teach', array( __CLASS__, 'page_teach' ) );
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		$ours   = false !== strpos( (string) $hook, 'tnac' ) || ( $screen && in_array( $screen->post_type, array( TNAC_Chat::PT, TNAC_Knowledge::PT ), true ) );
		if ( ! $ours ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'tnac-admin', TNAC_URL . 'assets/admin.css', array(), TNAC_VERSION );
		wp_enqueue_script( 'tnac-admin', TNAC_URL . 'assets/admin.js', array( 'jquery', 'wp-color-picker' ), TNAC_VERSION, true );
		wp_localize_script( 'tnac-admin', 'TNACA', array( 'nonce' => wp_create_nonce( 'tnac_presence' ) ) );
	}

	/* ---------------------------------------------------------------
	 * Lưu cài đặt
	 * ------------------------------------------------------------- */

	public static function register_setting() {
		register_setting( 'tnac', 'tnac_settings', array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	public static function sanitize( $in ) {
		$d   = tnac_defaults();
		$old = tnac_settings();
		$in  = is_array( $in ) ? $in : array();
		$out = array();

		$checks = array( 'enabled', 'auto_open', 'ask_price', 'ask_finance', 'ask_testdrive', 'save_chats', 'ga4_event', 'fb_lead', 'datalayer', 'notify_email', 'notify_leave', 'notify_zalo' );
		$ints   = array( 'offset_desktop', 'offset_mobile', 'teaser_delay', 'ask_after', 'max_per_session', 'max_per_ip_hour', 'live_wait' );
		$areas  = array( 'greeting', 'quick_replies', 'instructions' );

		foreach ( $d as $k => $def ) {
			if ( in_array( $k, $checks, true ) ) {
				$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
			} elseif ( in_array( $k, $ints, true ) ) {
				$out[ $k ] = isset( $in[ $k ] ) ? max( 0, min( 1000, (int) $in[ $k ] ) ) : $def;
			} elseif ( in_array( $k, $areas, true ) ) {
				$out[ $k ] = isset( $in[ $k ] ) ? sanitize_textarea_field( wp_unslash( $in[ $k ] ) ) : $def;
			} elseif ( 'color' === $k ) {
				$c         = sanitize_hex_color( $in[ $k ] ?? '' );
				$out[ $k ] = $c ? $c : $def;
			} elseif ( 'avatar' === $k ) {
				$out[ $k ] = esc_url_raw( $in[ $k ] ?? '' );
			} elseif ( in_array( $k, array( 'api_key', 'update_token', 'zalo_token' ), true ) ) {
				// Ô mật khẩu để trống = giữ nguyên khóa cũ.
				$v         = trim( sanitize_text_field( wp_unslash( $in[ $k ] ?? '' ) ) );
				$out[ $k ] = ( '' === $v ) ? ( $old[ $k ] ?? '' ) : ( '-' === $v ? '' : $v );
			} elseif ( 'zalo_mode' === $k ) {
				$out[ $k ] = ( 'all' === ( $in[ $k ] ?? '' ) ) ? 'all' : 'first';
			} elseif ( 'position' === $k ) {
				$out[ $k ] = ( 'left' === ( $in[ $k ] ?? '' ) ) ? 'left' : 'right';
			} elseif ( 'temperature' === $k ) {
				$out[ $k ] = (string) max( 0, min( 1.5, (float) str_replace( ',', '.', $in[ $k ] ?? $def ) ) );
			} else {
				$out[ $k ] = isset( $in[ $k ] ) ? sanitize_text_field( wp_unslash( $in[ $k ] ) ) : $def;
			}
		}
		$out['update_repo'] = preg_match( '#^[\w.-]+/[\w.-]+$#', $out['update_repo'] ) ? $out['update_repo'] : '';
		$out['model']       = preg_replace( '/[^a-zA-Z0-9.\-_]/', '', $out['model'] );
		if ( '' === $out['model'] ) {
			$out['model'] = $d['model'];
		}
		delete_site_transient( 'tnac_update_release' );
		return $out;
	}

	/* ---------------------------------------------------------------
	 * Trang Cài đặt
	 * ------------------------------------------------------------- */

	private static function field( $type, $key, $label, $help = '', $extra = array() ) {
		$s    = tnac_settings();
		$name = 'tnac_settings[' . $key . ']';
		$val  = $s[ $key ] ?? '';
		echo '<tr><th scope="row"><label for="tnac-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		switch ( $type ) {
			case 'check':
				echo '<label><input type="checkbox" id="tnac-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( 1, (int) $val, false ) . '> ' . esc_html( $extra['text'] ?? 'Bật' ) . '</label>';
				break;
			case 'textarea':
				echo '<textarea class="large-text" rows="' . (int) ( $extra['rows'] ?? 4 ) . '" id="tnac-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( $val ) . '</textarea>';
				break;
			case 'secret':
				$has = '' !== (string) $val;
				echo '<input type="password" autocomplete="new-password" class="regular-text" id="tnac-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="" placeholder="' . esc_attr( $has ? '•••••••• đã lưu (để trống = giữ nguyên, gõ - để xóa)' : '' ) . '">';
				break;
			case 'number':
				echo '<input type="number" class="small-text" id="tnac-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" min="0" step="' . esc_attr( $extra['step'] ?? '1' ) . '">' . ( isset( $extra['unit'] ) ? ' ' . esc_html( $extra['unit'] ) : '' );
				break;
			case 'select':
				echo '<select id="tnac-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( $extra['options'] as $ov => $ol ) {
					echo '<option value="' . esc_attr( $ov ) . '" ' . selected( $val, $ov, false ) . '>' . esc_html( $ol ) . '</option>';
				}
				echo '</select>';
				break;
			case 'color':
				echo '<input type="text" class="tnac-color" id="tnac-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '">';
				break;
			case 'image':
				echo '<input type="url" class="regular-text" id="tnac-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '"> <button type="button" class="button tnac-pick-image" data-target="tnac-' . esc_attr( $key ) . '">Chọn ảnh</button>';
				break;
			default:
				echo '<input type="text" class="regular-text" id="tnac-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '"' . ( isset( $extra['list'] ) ? ' list="tnac-' . esc_attr( $key ) . '-list"' : '' ) . ( isset( $extra['placeholder'] ) ? ' placeholder="' . esc_attr( $extra['placeholder'] ) . '"' : '' ) . '>';
				if ( isset( $extra['list'] ) ) {
					echo '<datalist id="tnac-' . esc_attr( $key ) . '-list">';
					foreach ( $extra['list'] as $o ) {
						echo '<option value="' . esc_attr( $o ) . '">';
					}
					echo '</datalist>';
				}
		}
		if ( $help ) {
			echo '<p class="description">' . wp_kses_post( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	public static function page_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = tnac_settings();
		$stats = TNAC_Knowledge::stats();
		$leads = (int) ( new WP_Query( array( 'post_type' => TNAC_Chat::PT, 'post_status' => 'any', 'meta_key' => '_tnac_phone', 'posts_per_page' => 1, 'fields' => 'ids' ) ) )->found_posts;
		?>
		<div class="wrap tnac-wrap">
			<h1>Tuấn Nguyễn AI Chat <span class="tnac-ver">v<?php echo esc_html( TNAC_VERSION ); ?></span></h1>

			<div class="tnac-cards">
				<div class="tnac-card"><b><?php echo $s['api_key'] ? '<span class="ok">Đã nhập</span>' : '<span class="bad">Chưa nhập</span>'; ?></b><span>Gemini API key</span></div>
				<div class="tnac-card"><b><?php echo (int) $stats['on']; ?></b><span>Mục kiến thức đang dùng<?php echo $stats['off'] ? ' (' . (int) $stats['off'] . ' tắt)' : ''; ?></span></div>
				<div class="tnac-card"><b><?php echo esc_html( number_format_i18n( $stats['chars'] ) ); ?></b><span>Ký tự kiến thức (tối đa 300.000)</span></div>
				<div class="tnac-card"><b><?php echo (int) $leads; ?></b><span>Lead có SĐT</span></div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tnac-inline">
				<input type="hidden" name="action" value="tnac_test">
				<?php wp_nonce_field( 'tnac_test' ); ?>
				<button class="button">Kiểm tra kết nối Gemini</button>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=tnac-teach' ) ); ?>">Dạy AI</a>
				<a class="button" href="<?php echo esc_url( home_url( '/#tro-ly-ai' ) ); ?>" target="_blank">Mở web để chat thử</a>
			</form>

			<form method="post" action="options.php">
				<?php settings_fields( 'tnac' ); ?>

				<h2>1. Kết nối AI</h2>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'check', 'enabled', 'Bật trợ lý', 'Khi chưa nhập API key, nút chat chỉ hiện với quản trị viên (để thử).', array( 'text' => 'Hiện nút trợ lý trên web' ) );
					self::field( 'secret', 'api_key', 'Gemini API key', 'Lấy miễn phí tại <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">Google AI Studio → Get API key</a>. Khóa chỉ lưu trên máy chủ, không lộ ra trình duyệt.' );
					self::field( 'text', 'model', 'Model', 'Khuyên dùng <code>gemini-flash-lite-latest</code> (nhanh, rẻ, ít bị quá tải). Cần trả lời kỹ hơn thì dùng <code>gemini-flash-latest</code>. Model bị Google ngừng sẽ tự chuyển sang <code>gemini-flash-latest</code>.', array( 'list' => array( 'gemini-flash-lite-latest', 'gemini-flash-latest', 'gemini-3.8-flash', 'gemini-pro-latest' ) ) );
					self::field( 'number', 'temperature', 'Độ sáng tạo', '0 = trả lời chặt chẽ, 1 = linh hoạt. Nên để 0.4 – 0.6.', array( 'step' => '0.1' ) );
					?>
				</table>

				<h2>2. Thông tin đại lý</h2>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'text', 'dealer_name', 'Tên đại lý / showroom' );
					self::field( 'text', 'brand', 'Hãng xe', 'Ví dụ: VinFast, Toyota, Hyundai…' );
					self::field( 'text', 'hotline', 'Hotline' );
					self::field( 'text', 'zalo', 'Zalo (số điện thoại)' );
					self::field( 'text', 'address', 'Địa chỉ showroom' );
					self::field( 'text', 'hours', 'Giờ làm việc' );
					self::field( 'textarea', 'instructions', 'Hướng dẫn riêng cho AI', 'Ví dụ: "Luôn giới thiệu chương trình thu cũ đổi mới", "Không báo giá xe đã qua sử dụng"… (giá, khuyến mãi, thông số thì vào <b>Dạy AI</b>).', array( 'rows' => 4 ) );
					?>
				</table>

				<h2>3. Giao diện</h2>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'text', 'bot_name', 'Tên trợ lý' );
					self::field( 'text', 'subtitle', 'Dòng phụ dưới tên' );
					self::field( 'text', 'launcher_text', 'Chữ trên nút' );
					self::field( 'textarea', 'greeting', 'Lời chào', '', array( 'rows' => 3 ) );
					self::field( 'textarea', 'quick_replies', 'Câu hỏi gợi ý', 'Mỗi dòng 1 câu. Hiện thành nút bấm nhanh cho khách.', array( 'rows' => 4 ) );
					self::field( 'color', 'color', 'Màu chủ đạo' );
					self::field( 'image', 'avatar', 'Ảnh đại diện', 'Ảnh vuông. Để trống = biểu tượng robot.' );
					self::field( 'select', 'position', 'Vị trí nút', '', array( 'options' => array( 'right' => 'Góc phải', 'left' => 'Góc trái' ) ) );
					self::field( 'number', 'offset_desktop', 'Cách đáy (máy tính)', '', array( 'unit' => 'px' ) );
					self::field( 'number', 'offset_mobile', 'Cách đáy (điện thoại)', 'Tăng lên nếu web có thanh nút liên hệ ở đáy màn hình (ví dụ 100).', array( 'unit' => 'px' ) );
					self::field( 'text', 'teaser', 'Lời mời hiện cạnh nút', 'Để trống nếu không muốn hiện.' );
					self::field( 'number', 'teaser_delay', 'Hiện lời mời sau', '', array( 'unit' => 'giây' ) );
					self::field( 'check', 'auto_open', 'Tự mở khung chat', '', array( 'text' => 'Tự mở khung chat sau thời gian trên (mỗi phiên 1 lần)' ) );
					self::field( 'text', 'consent', 'Dòng đồng ý dưới ô nhập' );
					?>
				</table>

				<h2>4. Xin số điện thoại &amp; Lead</h2>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'check', 'ask_price', 'Xin SĐT khi', '', array( 'text' => 'Khách hỏi giá / khuyến mãi' ) );
					self::field( 'check', 'ask_finance', '', '', array( 'text' => 'Khách hỏi trả góp' ) );
					self::field( 'check', 'ask_testdrive', '', '', array( 'text' => 'Khách muốn lái thử / xem xe' ) );
					self::field( 'number', 'ask_after', 'Hoặc sau', '0 = tắt.', array( 'unit' => 'tin nhắn của khách' ) );
					self::field( 'text', 'ask_phrase', 'Câu xin Zalo', 'Bot sẽ xin thông tin theo ý câu này (diễn đạt tự nhiên theo ngữ cảnh).' );
					self::field( 'text', 'lead_emails', 'Email nhận lead', 'Nhiều email cách nhau bằng dấu phẩy. Web cần gửi được email (nên cài WP Mail SMTP).' );
					self::field( 'check', 'save_chats', 'Lưu hội thoại', 'Bỏ chọn = chỉ giữ hội thoại có SĐT (hội thoại không SĐT tự xóa sau 3 ngày).', array( 'text' => 'Lưu tất cả hội thoại trong WP Admin' ) );
					self::field( 'number', 'max_per_session', 'Giới hạn mỗi phiên', 'Chống spam / tiết kiệm quota.', array( 'unit' => 'tin nhắn' ) );
					self::field( 'number', 'max_per_ip_hour', 'Giới hạn mỗi IP', '', array( 'unit' => 'tin nhắn / giờ' ) );
					?>
				</table>

				<h2>5. Báo tin &amp; chủ web trả lời</h2>
				<table class="form-table">
					<?php
					self::field( 'check', 'notify_email', 'Báo qua email', 'Gửi tới "Email nhận lead" ở mục 4, kèm link vào trả lời khách.', array( 'text' => 'Gửi email khi có khách bắt đầu chat' ) );
					self::field( 'check', 'notify_leave', '', 'Mỗi cuộc chat 1 email, gửi khoảng 3–5 phút sau khi khách đóng web: khách hỏi gì, có để SĐT chưa.', array( 'text' => 'Gửi email khi khách rời web' ) );
					self::field( 'check', 'notify_zalo', 'Báo qua Zalo', '', array( 'text' => 'Gửi tin Zalo khi có khách chat' ) );
					self::field( 'secret', 'zalo_token', 'Zalo Bot Token', 'Trong Zalo, tìm <b>Zalo Bot Manager</b> → Tạo bot (tên bắt đầu bằng "Bot"). Zalo nhắn lại token. Dán vào đây, bấm Lưu, rồi kéo xuống cuối trang bấm <b>Kết nối bot</b>.' );
					self::field( 'select', 'zalo_mode', 'Zalo báo khi', 'Gói Zalo Bot miễn phí có giới hạn tin mỗi tháng. Khi bạn đang trực tiếp trả lời thì tin nào của khách cũng được báo.', array( 'options' => array( 'first' => 'Khách bắt đầu chat và khi để lại SĐT', 'all' => 'Mọi tin nhắn của khách' ) ) );
					self::field( 'text', 'agent_name', 'Tên người trả lời', 'Khách thấy tên này trên tin của bạn.' );
					self::field( 'number', 'live_wait', 'AI trả lời thay sau', 'Bạn đã vào trả lời nhưng khách chờ quá số phút này thì AI tiếp tục.', array( 'unit' => 'phút' ) );
					?>
				</table>

				<h2>6. Sự kiện chuyển đổi (khi khách để lại SĐT)</h2>
				<p class="description">Web cần có sẵn thẻ Google (gtag.js) / Meta Pixel / Google Tag Manager. Plugin chỉ bắn sự kiện, không tự cài thẻ gốc.</p>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'text', 'gads_send_to', 'Google Ads conversion', 'Dạng <code>AW-123456789/AbCdEfGhIj</code> (Google Ads → Mục tiêu → Chuyển đổi → Gắn thẻ tự làm → "send_to"). Để trống = không bắn.', array( 'placeholder' => 'AW-XXXXXXXXX/XXXXXXXXXXX' ) );
					self::field( 'check', 'ga4_event', 'GA4', '', array( 'text' => 'Bắn sự kiện generate_lead' ) );
					self::field( 'check', 'fb_lead', 'Meta Pixel', '', array( 'text' => 'Bắn sự kiện Lead' ) );
					self::field( 'check', 'datalayer', 'Google Tag Manager', 'Tạo trigger "Sự kiện tùy chỉnh" tên <code>tnac_lead</code> trong GTM.', array( 'text' => 'Đẩy dataLayer event tnac_lead' ) );
					?>
				</table>

				<h2>7. Cập nhật plugin từ GitHub</h2>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'text', 'update_repo', 'Repo GitHub', 'Dạng <code>chu-so-huu/ten-repo</code>. Có bản mới trên nhánh <code>main</code> thì WordPress báo cập nhật như plugin thường.' );
					self::field( 'secret', 'update_token', 'GitHub token', 'Chỉ cần khi repo để riêng tư (token chỉ đọc, quyền Contents: Read).' );
					?>
				</table>
				<?php submit_button( 'Lưu cài đặt' ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tnac_check_update">
				<?php wp_nonce_field( 'tnac_check_update' ); ?>
				<?php
				$r = TNAC_Updater::release();
				if ( ! empty( $r['version'] ) ) {
					echo '<p>Bản trên GitHub: <b>' . esc_html( $r['version'] ) . '</b> – đang dùng: <b>' . esc_html( TNAC_VERSION ) . '</b></p>';
				} elseif ( ! empty( $r['error'] ) ) {
					echo '<p class="tnac-bad">GitHub: ' . esc_html( $r['error'] ) . '</p>';
				}
				?>
				<button class="button">Kiểm tra cập nhật ngay</button>
			</form>

			<?php TNAC_Live::admin_box(); ?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------
	 * Trang Dạy AI
	 * ------------------------------------------------------------- */

	public static function page_teach() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$stats = TNAC_Knowledge::stats();
		$url   = admin_url( 'admin-post.php' );
		?>
		<div class="wrap tnac-wrap">
			<h1>Dạy AI</h1>
			<p>AI đọc tài liệu rồi chép thành <b>mục kiến thức</b> dạng chữ. Bạn kiểm tra / sửa lại trong <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . TNAC_Knowledge::PT ) ); ?>">Kiến thức AI</a>. Mục ở trạng thái <b>Đã đăng</b> là AI đang dùng; chuyển sang <b>Bản nháp</b> để tạm tắt (ví dụ khuyến mãi hết hạn).</p>
			<p>Đang dùng <b><?php echo (int) $stats['on']; ?></b> mục – <b><?php echo esc_html( number_format_i18n( $stats['chars'] ) ); ?></b> / 300.000 ký tự.</p>
			<?php if ( ! tnac_setting( 'api_key' ) ) : ?>
				<div class="notice notice-warning inline"><p>Cần nhập Gemini API key ở trang Cài đặt trước khi học từ ảnh / PDF / web. Dạy bằng chữ thì không cần.</p></div>
			<?php endif; ?>

			<div class="tnac-teach">
				<form method="post" action="<?php echo esc_url( $url ); ?>" class="tnac-box">
					<h2>Ảnh hoặc PDF</h2>
					<p>Bảng giá, brochure, ảnh chụp chương trình khuyến mãi, bảng thông số… (JPG, PNG, WEBP, PDF, TXT, CSV – tối đa 18 MB / file).</p>
					<input type="hidden" name="action" value="tnac_teach">
					<input type="hidden" name="mode" value="files">
					<input type="hidden" name="files" id="tnac-files" value="">
					<?php wp_nonce_field( 'tnac_teach' ); ?>
					<p><button type="button" class="button" id="tnac-pick-files">Chọn / tải file lên</button></p>
					<ul id="tnac-file-list" class="tnac-file-list"></ul>
					<p><label>Ghi chú cho AI (không bắt buộc)<br><input type="text" class="large-text" name="hint" placeholder="Ví dụ: Bảng giá tháng 12/2026, áp dụng tại Đà Nẵng"></label></p>
					<button class="button button-primary">Học từ file</button>
				</form>

				<form method="post" action="<?php echo esc_url( $url ); ?>" class="tnac-box">
					<h2>Trang web</h2>
					<p>Dán link trang sản phẩm / bảng giá / khuyến mãi (mỗi dòng 1 link, tối đa 10).</p>
					<input type="hidden" name="action" value="tnac_teach">
					<input type="hidden" name="mode" value="urls">
					<?php wp_nonce_field( 'tnac_teach' ); ?>
					<p><textarea class="large-text" rows="5" name="urls" placeholder="https://..."></textarea></p>
					<p><label>Ghi chú cho AI (không bắt buộc)<br><input type="text" class="large-text" name="hint"></label></p>
					<button class="button button-primary">Học từ web</button>
				</form>

				<form method="post" action="<?php echo esc_url( $url ); ?>" class="tnac-box">
					<h2>Nhập chữ</h2>
					<p>Dán thẳng nội dung: giá, khuyến mãi, chính sách trả góp, câu hỏi thường gặp… AI dùng y nguyên, không cần API.</p>
					<input type="hidden" name="action" value="tnac_teach">
					<input type="hidden" name="mode" value="text">
					<?php wp_nonce_field( 'tnac_teach' ); ?>
					<p><input type="text" class="large-text" name="title" placeholder="Tiêu đề, ví dụ: Khuyến mãi VF 5 tháng 12" required></p>
					<p><textarea class="large-text" rows="8" name="content" required></textarea></p>
					<button class="button button-primary">Lưu kiến thức</button>
				</form>
			</div>
		</div>
		<?php
	}

	public static function do_teach() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'tnac_teach' ) ) {
			wp_die( 'Không có quyền.' );
		}
		@set_time_limit( 600 ); // phpcs:ignore
		$mode = sanitize_key( $_POST['mode'] ?? '' );
		$hint = sanitize_text_field( wp_unslash( $_POST['hint'] ?? '' ) );
		$ok   = array();
		$err  = array();

		if ( 'text' === $mode ) {
			$title   = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
			$content = sanitize_textarea_field( wp_unslash( $_POST['content'] ?? '' ) );
			if ( $title && $content ) {
				$id = TNAC_Knowledge::add( $title, $content, 'text' );
				is_wp_error( $id ) ? ( $err[] = $id->get_error_message() ) : ( $ok[] = $title );
			} else {
				$err[] = 'Cần nhập tiêu đề và nội dung.';
			}
		} elseif ( 'files' === $mode ) {
			$ids = array_filter( array_map( 'absint', explode( ',', (string) ( $_POST['files'] ?? '' ) ) ) );
			if ( ! $ids ) {
				$err[] = 'Chưa chọn file nào.';
			}
			foreach ( array_slice( $ids, 0, 10 ) as $aid ) {
				$r = TNAC_Knowledge::learn_attachment( $aid, $hint );
				is_wp_error( $r ) ? ( $err[] = get_the_title( $aid ) . ': ' . $r->get_error_message() ) : ( $ok[] = get_the_title( $aid ) );
			}
		} elseif ( 'urls' === $mode ) {
			$urls = array_filter( array_map( 'trim', preg_split( '/\s+/', (string) wp_unslash( $_POST['urls'] ?? '' ) ) ) );
			if ( ! $urls ) {
				$err[] = 'Chưa nhập link nào.';
			}
			foreach ( array_slice( $urls, 0, 10 ) as $u ) {
				$r = TNAC_Knowledge::learn_url( $u, $hint );
				is_wp_error( $r ) ? ( $err[] = $r->get_error_message() ) : ( $ok[] = $u );
			}
		}
		set_transient( 'tnac_notice_' . get_current_user_id(), array( 'ok' => $ok, 'err' => $err, 'kind' => 'teach' ), 120 );
		wp_safe_redirect( $ok ? admin_url( 'edit.php?post_type=' . TNAC_Knowledge::PT ) : admin_url( 'admin.php?page=tnac-teach' ) );
		exit;
	}

	public static function do_test() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'tnac_test' ) ) {
			wp_die( 'Không có quyền.' );
		}
		$r = TNAC_Gemini::test();
		set_transient(
			'tnac_notice_' . get_current_user_id(),
			is_wp_error( $r ) ? array( 'err' => array( $r->get_error_message() ), 'kind' => 'test' ) : array( 'ok' => array( 'Kết nối Gemini thành công (model ' . tnac_setting( 'model' ) . ').' ), 'kind' => 'test' ),
			120
		);
		wp_safe_redirect( admin_url( 'admin.php?page=tnac-settings' ) );
		exit;
	}

	public static function do_check_update() {
		if ( ! current_user_can( 'update_plugins' ) || ! check_admin_referer( 'tnac_check_update' ) ) {
			wp_die( 'Không có quyền.' );
		}
		TNAC_Updater::release( true );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	public static function notices() {
		$key = 'tnac_notice_' . get_current_user_id();
		$n   = get_transient( $key );
		if ( ! $n ) {
			return;
		}
		delete_transient( $key );
		if ( ! empty( $n['ok'] ) ) {
			$head = ( 'teach' === ( $n['kind'] ?? '' ) ) ? 'AI đã học xong – kiểm tra lại nội dung bên dưới:' : '';
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $head ) . '</p><ul style="list-style:disc;padding-left:20px">';
			foreach ( $n['ok'] as $l ) {
				echo '<li>' . esc_html( $l ) . '</li>';
			}
			echo '</ul></div>';
		}
		if ( ! empty( $n['err'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><ul style="list-style:disc;padding-left:20px">';
			foreach ( $n['err'] as $l ) {
				echo '<li>' . esc_html( $l ) . '</li>';
			}
			echo '</ul></div>';
		}
	}

	/* ---------------------------------------------------------------
	 * Danh sách Kiến thức
	 * ------------------------------------------------------------- */

	public static function kb_cols( $cols ) {
		return array(
			'cb'          => $cols['cb'] ?? '',
			'title'       => 'Tiêu đề',
			'tnac_source' => 'Nguồn',
			'tnac_len'    => 'Độ dài',
			'date'        => 'Ngày',
		);
	}

	public static function kb_col( $col, $id ) {
		if ( 'tnac_source' === $col ) {
			$src = (string) get_post_meta( $id, '_tnac_source', true );
			if ( 0 === strpos( $src, 'url:' ) ) {
				$u = substr( $src, 4 );
				echo 'Web: <a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $u, PHP_URL_HOST ) . wp_parse_url( $u, PHP_URL_PATH ) ) . '</a>';
			} elseif ( 0 === strpos( $src, 'file:' ) ) {
				$aid = (int) substr( $src, 5 );
				echo 'File: <a href="' . esc_url( (string) wp_get_attachment_url( $aid ) ) . '" target="_blank">' . esc_html( get_the_title( $aid ) ) . '</a>';
			} else {
				echo 'Nhập tay';
			}
		} elseif ( 'tnac_len' === $col ) {
			echo esc_html( number_format_i18n( strlen( (string) get_post_field( 'post_content', $id ) ) ) ) . ' ký tự';
		}
	}

	/* ---------------------------------------------------------------
	 * Danh sách Hội thoại
	 * ------------------------------------------------------------- */

	public static function chat_cols( $cols ) {
		return array(
			'cb'         => $cols['cb'] ?? '',
			'title'      => 'Khách',
			'tnac_live'  => 'Trạng thái',
			'tnac_phone' => 'SĐT',
			'tnac_count' => 'Tin nhắn',
			'tnac_src'   => 'Nguồn',
			'tnac_mail'  => 'Email',
			'date'       => 'Bắt đầu',
		);
	}

	public static function chat_col( $col, $id ) {
		switch ( $col ) {
			case 'tnac_live':
				$p = TNAC_Live::presence( $id );
				echo '<span class="tnac-pres' . ( $p['online'] ? ' on' : '' ) . '" data-id="' . (int) $id . '">' . esc_html( $p['text'] ) . '</span>';
				break;
			case 'tnac_phone':
				$p = (string) get_post_meta( $id, '_tnac_phone', true );
				echo $p ? '<a href="tel:' . esc_attr( $p ) . '"><b>' . esc_html( $p ) . '</b></a>' : '—';
				break;
			case 'tnac_count':
				echo (int) get_post_meta( $id, '_tnac_count', true );
				break;
			case 'tnac_src':
				$t   = (array) get_post_meta( $id, '_tnac_track', true );
				$src = self::source_label( $t );
				echo esc_html( $src );
				break;
			case 'tnac_mail':
				$m = (string) get_post_meta( $id, '_tnac_mail', true );
				echo 'sent' === $m ? '<span class="tnac-ok">Đã gửi</span>' : ( 'failed' === $m ? '<span class="tnac-bad">Lỗi gửi</span>' : '—' );
				break;
		}
	}

	/** Nhãn nguồn ngắn: Google Ads, Facebook, Google tìm kiếm, Trực tiếp… */
	public static function source_label( $t ) {
		$land = (string) ( $t['land'] ?? '' );
		$ref  = (string) ( $t['ref'] ?? '' );
		if ( preg_match( '/[?&](gclid|gbraid|wbraid)=/', $land ) ) {
			return 'Google Ads';
		}
		if ( preg_match( '/[?&]fbclid=/', $land ) ) {
			return 'Facebook';
		}
		if ( preg_match( '/[?&]ttclid=/', $land ) ) {
			return 'TikTok';
		}
		if ( preg_match( '/[?&]utm_source=([^&]+)/', $land, $m ) ) {
			return 'utm: ' . sanitize_text_field( urldecode( $m[1] ) );
		}
		if ( $ref ) {
			$h = (string) wp_parse_url( $ref, PHP_URL_HOST );
			if ( preg_match( '/google\./', $h ) ) {
				return 'Google tìm kiếm';
			}
			if ( preg_match( '/(facebook|fb)\.com/', $h ) ) {
				return 'Facebook';
			}
			if ( preg_match( '/zalo/', $h ) ) {
				return 'Zalo';
			}
			return $h;
		}
		return 'Trực tiếp';
	}

	public static function chat_row_actions( $actions, $post ) {
		if ( TNAC_Chat::PT === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
			if ( isset( $actions['edit'] ) ) {
				$actions['edit'] = str_replace( '>Chỉnh sửa<', '>Xem hội thoại<', $actions['edit'] );
			}
		}
		return $actions;
	}

	public static function chat_filter( $pt ) {
		if ( TNAC_Chat::PT !== $pt ) {
			return;
		}
		$v = sanitize_key( $_GET['tnac_lead'] ?? '' ); // phpcs:ignore
		echo '<select name="tnac_lead"><option value="">Tất cả hội thoại</option><option value="yes" ' . selected( $v, 'yes', false ) . '>Chỉ có SĐT</option><option value="no" ' . selected( $v, 'no', false ) . '>Chưa có SĐT</option></select>';
	}

	public static function chat_filter_query( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || TNAC_Chat::PT !== $q->get( 'post_type' ) ) {
			return;
		}
		$v = sanitize_key( $_GET['tnac_lead'] ?? '' ); // phpcs:ignore
		if ( 'yes' === $v ) {
			$q->set( 'meta_query', array( array( 'key' => '_tnac_phone', 'compare' => 'EXISTS' ) ) );
		} elseif ( 'no' === $v ) {
			$q->set( 'meta_query', array( array( 'key' => '_tnac_phone', 'compare' => 'NOT EXISTS' ) ) );
		}
	}

	public static function chat_box() {
		remove_meta_box( 'submitdiv', TNAC_Chat::PT, 'side' );
		add_meta_box( 'tnac_transcript', 'Cuộc trò chuyện', array( __CLASS__, 'render_transcript' ), TNAC_Chat::PT, 'normal', 'high' );
		add_meta_box( 'tnac_info', 'Thông tin khách', array( __CLASS__, 'render_info' ), TNAC_Chat::PT, 'side', 'high' );
	}

	public static function render_transcript( $post ) {
		$msgs = (array) get_post_meta( $post->ID, '_tnac_msgs', true );
		$bot  = tnac_setting( 'bot_name' );
		echo '<div class="tnac-transcript">';
		foreach ( $msgs as $m ) {
			$u   = 'user' === ( $m['r'] ?? '' );
			$who = $u ? 'Khách' : ( 'owner' === ( $m['r'] ?? '' ) ? tnac_setting( 'agent_name' ) : $bot );
			echo '<div class="tnac-t ' . ( $u ? 'u' : 'b' ) . '"><small>' . esc_html( $who . ' · ' . wp_date( 'H:i d/m', (int) ( $m['at'] ?? 0 ) ) ) . '</small>' . nl2br( esc_html( $m['t'] ?? '' ) ) . '</div>';
		}
		echo '</div>';
		$err = (string) get_post_meta( $post->ID, '_tnac_last_error', true );
		if ( $err ) {
			echo '<p class="tnac-bad">Lỗi AI gần nhất: ' . esc_html( $err ) . '</p>';
		}
	}

	public static function render_info( $post ) {
		$p = (string) get_post_meta( $post->ID, '_tnac_phone', true );
		$t = (array) get_post_meta( $post->ID, '_tnac_track', true );
		echo '<p><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( TNAC_Live::link( $post->ID ) ) . '">Vào trả lời khách</a></p>';
		$pr = TNAC_Live::presence( $post->ID );
		echo '<p><span class="tnac-pres' . ( $pr['online'] ? ' on' : '' ) . '" data-id="' . (int) $post->ID . '">' . esc_html( $pr['text'] ) . '</span></p>';
		echo '<p><b>SĐT:</b> ' . ( $p ? '<a href="tel:' . esc_attr( $p ) . '">' . esc_html( $p ) . '</a>' : 'chưa có' ) . '</p>';
		echo '<p><b>Nguồn:</b> ' . esc_html( self::source_label( $t ) ) . '</p>';
		echo '<pre class="tnac-track">' . esc_html( TNAC_Chat::tracking_text( $t ) ) . '</pre>';
		echo '<p><a class="button button-link-delete" href="' . esc_url( get_delete_post_link( $post->ID, '', true ) ) . '" onclick="return confirm(\'Xóa hẳn hội thoại này?\')">Xóa hội thoại</a></p>';
	}
}
