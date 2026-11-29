<?php
/**
 * STP_Notify — API واحدِ اعلان (درون‌برنامه‌ای + پیامکِ مشروط)
 * همه‌جا فقط: STP_Notify::push( $user_id, $title, $message, $type, $link, $sms )
 */
defined( 'ABSPATH' ) || exit;

class STP_Notify {

	/** ثبتِ یک اعلانِ درون‌برنامه‌ای + (در صورتِ لزوم) پیامک */
	public static function push( int $user_id, string $title, string $message, string $type = 'info', string $link = '', bool $sms = false, string $dedupe_key = '' ): bool {
		if ( $user_id <= 0 ) return false;

		// ۱) اعلانِ درون‌برنامه‌ای (برای زنگ)
		$list = get_user_meta( $user_id, 'stp_notifications', true );
		if ( ! is_array($list) ) $list = [];
		// 3.24: deduplication — اعلانی با همان کلید (در ۳۰ اعلان اخیر) دوباره ساخته نمی‌شود.
		if ( $dedupe_key !== '' ) {
			foreach ( $list as $n ) {
				if ( isset( $n['dedupe'] ) && $n['dedupe'] === $dedupe_key ) return false;
			}
		}
		array_unshift( $list, [
			'title'   => self::truncate_utf8( $title, 120 ),
			'message' => self::truncate_utf8( $message, 240 ),
			'type'    => $type,
			'link'    => $link,
			'read'    => false,
			'time'    => current_time( 'timestamp' ),
			'dedupe'  => $dedupe_key,
		] );
		update_user_meta( $user_id, 'stp_notifications', array_slice( $list, 0, 30 ) );

		// ۲) پیامک (اگر خواسته شد و درگاه فعال بود)
		if ( $sms ) {
			$phone = get_user_meta( $user_id, 'stp_phone', true );
			if ( $phone ) self::send_sms( $phone, $title . ' — ' . $message );
		}
		return true;
	}

	/** UTF-8-safe length limit without requiring the optional mbstring extension. */
	private static function truncate_utf8( string $value, int $limit ): string {
		if ( function_exists( 'mb_substr' ) ) return mb_substr( $value, 0, $limit, 'UTF-8' );
		$characters = preg_split( '//u', $value, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $characters ) ) return '';
		return implode( '', array_slice( $characters, 0, max( 0, $limit ) ) );
	}

	/** ارسالِ پیامک از طریقِ افزونه‌ی WP SMS (ملی‌پیامک و درگاه‌های ایرانی) */
	public static function send_sms( string $phone, string $message ): bool {
		if ( ! self::sms_active() ) return false;
		do_action( 'wp_sms_send', $phone, $message );
		return true;
	}

	public static function sms_active(): bool {
		return function_exists( 'wp_sms_send' ) || has_action( 'wp_sms_send' );
	}

	/** آیا این رویداد باید پیامک شود؟ (پیش‌فرض از جدولِ سند؛ مدیر/مربی override) */
	public static function sms_on( string $event, int $room_id = 0 ): bool {
		$defaults = [
			'gift_received'    => true,
			'growth_confirmed' => true,
			'content_approved' => true,
			'withdrawal_done'  => true,
			// بقیه پیش‌فرض خاموش
			'purchase'         => false,
			'waqf_received'    => false,
			'share_received'   => false,
			'content_rejected' => false,
			'payment_confirmed'=> false,
			'session_created'  => false,
			'role_approved'    => false,
		];
		// override در سطحِ کلاس (مربی) یا سراسری (مدیر)
		$global = get_option( 'stp_sms_events', [] );
		if ( ! is_array($global) ) $global = [];
		$val = $global[ $event ] ?? ( $defaults[ $event ] ?? false );

		if ( $room_id > 0 ) {
			$rooms = get_option( 'stp_sms_events_room', [] );
			if ( is_array($rooms) && isset($rooms[$room_id][$event]) ) {
				$val = (bool) $rooms[$room_id][$event];
			}
		}
		return (bool) $val;
	}
}
