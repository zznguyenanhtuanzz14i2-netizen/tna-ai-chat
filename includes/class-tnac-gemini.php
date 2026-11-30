<?php
/**
 * Gọi Google Gemini API (REST). Khóa API chỉ nằm trên máy chủ, không bao giờ gửi xuống trình duyệt.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TNAC_Gemini {

	const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/';

	/** Dung lượng tối đa của 1 file gửi thẳng cho Gemini (inline). */
	const MAX_INLINE = 18 * 1024 * 1024;

	/**
	 * Gửi yêu cầu generateContent. Trả về chuỗi trả lời hoặc WP_Error.
	 *
	 * @param array $payload Nội dung theo định dạng Gemini (contents, system_instruction, generationConfig).
	 */
	public static function generate( array $payload, $timeout = 45, $model = '' ) {
		$key = trim( (string) tnac_setting( 'api_key' ) );
		if ( '' === $key ) {
			return new WP_Error( 'tnac_no_key', 'Chưa nhập Gemini API key trong Cài đặt.' );
		}
		$model = $model ? $model : trim( (string) tnac_setting( 'model' ) );
		$model = preg_replace( '/[^a-zA-Z0-9.\-_]/', '', $model ? $model : 'gemini-flash-lite-latest' );

		// Giảm thời gian "suy nghĩ" để trả lời nhanh, rẻ và không bị hết token giữa chừng.
		// Gemini 3 trở lên: thinkingLevel = low. Gemini 2.x flash: thinkingBudget = 0.
		if ( ! isset( $payload['generationConfig']['thinkingConfig'] ) ) {
			$major = preg_match( '/gemini-(\d+)/i', $model, $mv ) ? (int) $mv[1] : 0;
			if ( $major >= 3 || false !== stripos( $model, 'latest' ) ) {
				$payload['generationConfig']['thinkingConfig'] = array( 'thinkingLevel' => 'low' );
			} elseif ( false !== stripos( $model, 'flash' ) ) {
				$payload['generationConfig']['thinkingConfig'] = array( 'thinkingBudget' => 0 );
			}
		}

		$args = array(
			'timeout' => $timeout,
			'headers' => array(
				'Content-Type'   => 'application/json',
				'x-goog-api-key' => $key,
			),
			'body'    => wp_json_encode( $payload ),
		);

		$res     = null;
		$retried = false;
		for ( $try = 0; $try < 4; $try++ ) {
			$res  = wp_remote_post( self::ENDPOINT . $model . ':generateContent', $args );
			$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			// Model không hỗ trợ tắt suy nghĩ → gửi lại không kèm thinkingConfig.
			if ( 400 === $code && isset( $payload['generationConfig']['thinkingConfig'] ) ) {
				unset( $payload['generationConfig']['thinkingConfig'] );
				$args['body'] = wp_json_encode( $payload );
				continue;
			}
			// Model đã bị Google ngừng / không mở cho tài khoản này → chuyển sang model Flash mới nhất.
			if ( 404 === $code && 'gemini-flash-latest' !== $model ) {
				$model = 'gemini-flash-latest';
				unset( $payload['generationConfig']['thinkingConfig'] );
				$payload['generationConfig']['thinkingConfig'] = array( 'thinkingLevel' => 'low' );
				$args['body'] = wp_json_encode( $payload );
				continue;
			}
			// Máy chủ Google quá tải / lỗi tạm thời → thử lại 1 lần.
			if ( in_array( $code, array( 500, 502, 503, 504 ), true ) && ! $retried ) {
				$retried = true;
				sleep( 1 );
				continue;
			}
			break;
		}

		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'tnac_http', 'Không kết nối được Gemini: ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );

		if ( 200 !== $code ) {
			$msg = (string) ( $body['error']['message'] ?? '' );
			$map = array(
				400 => 'Yêu cầu không hợp lệ (kiểm tra API key / tên model)',
				401 => 'API key không hợp lệ',
				403 => 'API key không có quyền hoặc đã bị khóa',
				404 => 'Không tìm thấy model "' . $model . '"',
				429 => 'Vượt giới hạn sử dụng (quota) của API key',
			);
			$label = $map[ $code ] ?? ( 'Gemini trả về mã ' . $code );
			return new WP_Error( 'tnac_api_' . $code, $label . ( $msg ? ' – ' . $msg : '' ) );
		}

		$text = '';
		foreach ( (array) ( $body['candidates'][0]['content']['parts'] ?? array() ) as $part ) {
			if ( isset( $part['text'] ) && empty( $part['thought'] ) ) {
				$text .= $part['text'];
			}
		}
		$text = trim( $text );
		if ( '' === $text ) {
			$reason = (string) ( $body['candidates'][0]['finishReason'] ?? ( $body['promptFeedback']['blockReason'] ?? '' ) );
			return new WP_Error( 'tnac_empty', 'Gemini không trả lời' . ( $reason ? ' (' . $reason . ')' : '' ) . '.' );
		}
		return $text;
	}

	/** Hội thoại: system prompt + lịch sử [ ['role'=>'user'|'model','text'=>...], ... ]. */
	public static function chat( $system, array $history ) {
		$contents = array();
		foreach ( $history as $m ) {
			$role = ( 'user' === $m['role'] ) ? 'user' : 'model';
			$text = (string) $m['text'];
			if ( '' === trim( $text ) ) {
				continue;
			}
			// Gemini yêu cầu xen kẽ vai; gộp các tin liên tiếp cùng vai.
			$last = count( $contents ) - 1;
			if ( $last >= 0 && $contents[ $last ]['role'] === $role ) {
				$contents[ $last ]['parts'][0]['text'] .= "\n" . $text;
			} else {
				$contents[] = array( 'role' => $role, 'parts' => array( array( 'text' => $text ) ) );
			}
		}
		// Hội thoại phải bắt đầu bằng lượt của khách.
		while ( $contents && 'user' !== $contents[0]['role'] ) {
			array_shift( $contents );
		}
		if ( ! $contents ) {
			return new WP_Error( 'tnac_empty_history', 'Chưa có tin nhắn.' );
		}
		return self::generate(
			array(
				'system_instruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
				'contents'           => $contents,
				'generationConfig'   => array(
					'temperature'     => max( 0, min( 1.5, (float) tnac_setting( 'temperature' ) ) ),
					'maxOutputTokens' => 2048,
				),
			),
			60
		);
	}

	/** Lời dặn chung khi "học" tài liệu. */
	private static function extract_prompt( $hint ) {
		return "Bạn là trợ lý số hóa tài liệu cho đại lý ô tô. Hãy đọc tài liệu đính kèm và chép lại TOÀN BỘ thông tin hữu ích cho việc tư vấn bán xe thành văn bản tiếng Việt có cấu trúc rõ ràng (tiêu đề, gạch đầu dòng, bảng dạng dòng).\n"
			. "- Giữ NGUYÊN mọi con số: giá, phiên bản, màu, thông số kỹ thuật, khuyến mãi, lãi suất, thời hạn, điều kiện.\n"
			. "- Ghi rõ tên mẫu xe và phiên bản cho từng con số.\n"
			. "- Không bịa thêm, không bình luận, không bỏ sót. Bỏ qua phần trang trí không có thông tin.\n"
			. ( $hint ? '- Ghi chú của người tải lên: ' . $hint . "\n" : '' )
			. 'Chỉ trả về nội dung đã chép.';
	}

	/** Học từ file ảnh / PDF (gửi inline). */
	public static function extract_file( $path, $mime, $hint = '' ) {
		if ( ! is_readable( $path ) ) {
			return new WP_Error( 'tnac_file', 'Không đọc được file.' );
		}
		$size = filesize( $path );
		if ( $size > self::MAX_INLINE ) {
			return new WP_Error( 'tnac_file', 'File lớn hơn 18 MB. Hãy tách nhỏ hoặc nén lại.' );
		}
		$data = base64_encode( file_get_contents( $path ) ); // phpcs:ignore
		return self::generate(
			array(
				'contents'         => array(
					array(
						'role'  => 'user',
						'parts' => array(
							array( 'inline_data' => array( 'mime_type' => $mime, 'data' => $data ) ),
							array( 'text' => self::extract_prompt( $hint ) ),
						),
					),
				),
				'generationConfig' => array( 'temperature' => 0.1, 'maxOutputTokens' => 16384 ),
			),
			120
		);
	}

	/** Học từ chữ thô (ví dụ nội dung một trang web). */
	public static function extract_text( $text, $hint = '' ) {
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 120000 ) : substr( $text, 0, 120000 );
		return self::generate(
			array(
				'contents'         => array(
					array(
						'role'  => 'user',
						'parts' => array( array( 'text' => self::extract_prompt( $hint ) . "\n\n=== TÀI LIỆU ===\n" . $text ) ),
					),
				),
				'generationConfig' => array( 'temperature' => 0.1, 'maxOutputTokens' => 16384 ),
			),
			120
		);
	}

	/** Kiểm tra kết nối. */
	public static function test() {
		return self::generate(
			array(
				'contents'         => array( array( 'role' => 'user', 'parts' => array( array( 'text' => 'Trả lời đúng 1 từ: OK' ) ) ) ),
				'generationConfig' => array( 'maxOutputTokens' => 256 ),
			),
			45
		);
	}
}
