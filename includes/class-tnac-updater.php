<?php
/**
 * Tự cập nhật plugin từ GitHub Releases.
 * Cài đặt → "Cập nhật plugin": repo dạng chu-so-huu/ten-repo, token (chỉ cần khi repo riêng tư).
 * Bản mới = đổi "Version:" trong tna-ai-chat.php rồi đẩy lên nhánh main.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TNAC_Updater {

	const SLUG  = 'tna-ai-chat';
	const CACHE = 'tnac_update_release';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'purge' ), 10, 2 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'rename' ), 10, 4 );
	}

	/** Zip của GitHub giải nén ra thư mục "chu-repo-abc123" → đổi về "tna-ai-chat". */
	public static function rename( $source, $remote_source, $upgrader, $extra = array() ) {
		global $wp_filesystem;
		if ( ( $extra['plugin'] ?? '' ) !== self::basename() || ! file_exists( trailingslashit( $source ) . 'tna-ai-chat.php' ) ) {
			return $source;
		}
		$target = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $target ) ) {
			return $source;
		}
		return $wp_filesystem->move( $source, $target, true ) ? $target : new WP_Error( 'tnac_upd', 'Không đổi được tên thư mục cập nhật.' );
	}

	private static function basename() {
		return plugin_basename( TNAC_DIR . 'tna-ai-chat.php' );
	}

	private static function repo() {
		$r = trim( (string) tnac_setting( 'update_repo' ) );
		return preg_match( '#^[\w.-]+/[\w.-]+$#', $r ) ? $r : '';
	}

	public static function headers() {
		$h     = array(
			'Accept'     => 'application/vnd.github+json',
			'User-Agent' => 'TNA-AI-Chat-Updater',
		);
		$token = trim( (string) tnac_setting( 'update_token' ) );
		if ( $token ) {
			$h['Authorization'] = 'Bearer ' . $token;
		}
		return $h;
	}

	/**
	 * Bản mới nhất = phiên bản ghi trong tna-ai-chat.php trên nhánh main (cache 6 giờ).
	 * Gói cập nhật = zip của nhánh main. $force = bỏ cache.
	 */
	public static function release( $force = false ) {
		$repo = self::repo();
		if ( ! $repo ) {
			return null;
		}
		$c = get_site_transient( self::CACHE );
		if ( ! $force && is_array( $c ) && ( $c['repo'] ?? '' ) === $repo ) {
			return $c['data'];
		}
		$api  = 'https://api.github.com/repos/' . $repo;
		$h    = self::headers();
		$res  = wp_remote_get( $api . '/contents/tna-ai-chat.php?ref=main', array( 'headers' => array( 'Accept' => 'application/vnd.github.raw' ) + $h, 'timeout' => 15 ) );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$data = null;
		if ( 200 === $code && preg_match( '/^\s*\*\s*Version:\s*([0-9.]+)/mi', wp_remote_retrieve_body( $res ), $m ) ) {
			$data = array(
				'version' => $m[1],
				'notes'   => '',
				'date'    => '',
				'url'     => 'https://github.com/' . $repo,
				'asset'   => $api . '/zipball/main',
			);
			$cm = wp_remote_get( $api . '/commits/main', array( 'headers' => $h, 'timeout' => 15 ) );
			if ( ! is_wp_error( $cm ) && 200 === (int) wp_remote_retrieve_response_code( $cm ) ) {
				$j             = json_decode( wp_remote_retrieve_body( $cm ), true );
				$data['notes'] = (string) ( $j['commit']['message'] ?? '' );
				$data['date']  = (string) ( $j['commit']['committer']['date'] ?? '' );
			}
		} else {
			$data = array( 'error' => is_wp_error( $res ) ? $res->get_error_message() : ( 404 === $code ? 'Không thấy repo (sai tên, hoặc repo riêng tư mà chưa có token).' : 'GitHub trả về mã ' . $code ) );
		}
		set_site_transient( self::CACHE, array( 'repo' => $repo, 'data' => $data ), empty( $data['error'] ) ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $data;
	}

	public static function inject( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		$r = self::release();
		if ( empty( $r['version'] ) ) {
			return $transient;
		}
		$item = (object) array(
			'id'          => self::basename(),
			'slug'        => self::SLUG,
			'plugin'      => self::basename(),
			'new_version' => $r['version'],
			'url'         => $r['url'],
			'package'     => $r['asset'],
			'icons'       => array( '1x' => TNAC_URL . 'assets/img/icon.png' ),
		);
		if ( version_compare( $r['version'], TNAC_VERSION, '>' ) ) {
			$transient->response[ self::basename() ] = $item;
		} else {
			$transient->no_update[ self::basename() ] = $item; // Cho phép bật "Tự động cập nhật".
		}
		return $transient;
	}

	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $res;
		}
		$r = self::release();
		return (object) array(
			'name'          => 'Tuấn Nguyễn AI Chat',
			'slug'          => self::SLUG,
			'version'       => $r['version'] ?? TNAC_VERSION,
			'author'        => 'Tuấn Nguyễn Ads',
			'homepage'      => $r['url'] ?? '',
			'last_updated'  => $r['date'] ?? '',
			'download_link' => $r['asset'] ?? '',
			'sections'      => array( 'changelog' => wpautop( esc_html( $r['notes'] ?? '' ) ) ),
		);
	}

	/**
	 * Tải gói từ API GitHub: gọi kèm token, không tự theo chuyển hướng,
	 * rồi tải link đã ký (không gửi token sang máy chủ lưu file).
	 */
	public static function download( $reply, $package, $upgrader ) {
		if ( false !== $reply || 0 !== strpos( (string) $package, 'https://api.github.com/repos/' . self::repo() . '/zipball/' ) ) {
			return $reply;
		}
		$h = self::headers();
		$res         = wp_remote_get( $package, array( 'headers' => $h, 'redirection' => 0, 'timeout' => 30 ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
			$loc = wp_remote_retrieve_header( $res, 'location' );
			return $loc ? download_url( $loc, 300 ) : new WP_Error( 'tnac_upd', 'Không lấy được link tải.' );
		}
		if ( 200 === $code ) {
			$tmp = wp_tempnam( self::SLUG . '.zip' );
			file_put_contents( $tmp, wp_remote_retrieve_body( $res ) ); // phpcs:ignore
			return $tmp;
		}
		return new WP_Error( 'tnac_upd', 'GitHub trả về mã ' . $code . ' khi tải bản cập nhật.' );
	}

	public static function purge( $upgrader, $opts ) {
		if ( 'update' === ( $opts['action'] ?? '' ) && 'plugin' === ( $opts['type'] ?? '' ) ) {
			delete_site_transient( self::CACHE );
		}
	}
}
