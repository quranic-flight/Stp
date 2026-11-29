<?php
/**
 * class-stp-role-requests.php — مدیریتِ درخواست‌های نقش
 *
 * کاربر نقشی را پیشنهاد می‌دهد (در stp_role_request ذخیره می‌شود)؛
 * مدیر نقش‌های تولیدکننده/مربی/ناظر را تأیید می‌کند، و مربی رابطه‌ی
 * والد↔فرزند را برای دانش‌آموزانِ خودش تأیید می‌کند.
 *
 * @package ShajarehTayyebah
 * @since   3.0.0
 */

defined( 'ABSPATH' ) || exit;

class STP_Role_Requests {

	/** فهرستِ همه‌ی درخواست‌های در انتظار: [ ['uid'=>, 'user'=>, 'req'=>], ... ] */
	public static function pending(): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key='stp_role_request'"
		) ?: [];
		$out = [];
		foreach ( $rows as $r ) {
			$req = maybe_unserialize( $r->meta_value );
			if ( is_array($req) && ($req['status'] ?? '') === 'pending' ) {
				$u = get_userdata( $r->user_id );
				if ( $u ) $out[] = [ 'uid' => (int)$r->user_id, 'user' => $u, 'req' => $req ];
			}
		}
		return $out;
	}

	/** درخواست‌های والدی که فرزندشان دانش‌آموزِ این مربی است */
	public static function pending_parent_for_coach( int $coach_id ): array {
		global $wpdb;
		$out = [];
		foreach ( self::pending() as $p ) {
			if ( ($p['req']['role'] ?? '') !== 'stp_parent' ) continue;
			$child_login = $p['req']['child_login'] ?? '';
			if ( $child_login === '' ) continue;
			$child = get_user_by('login',$child_login) ?: get_user_by('email',$child_login);
			if ( ! $child ) continue;
			// آیا این فرزند دانش‌آموزِ این مربی است؟
			$ok = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments WHERE student_id=%d AND coach_id=%d AND status='active'",
				$child->ID, $coach_id
			) );
			if ( $ok ) {
				$p['child'] = $child;
				$out[] = $p;
			}
		}
		return $out;
	}

	/** تأیید: نقش را اعطا کن؛ برای والد، رابطه‌ی والد↔فرزند را هم بساز */
	public static function approve( int $uid ): array {
		$req = get_user_meta( $uid, 'stp_role_request', true );
		if ( ! is_array($req) || ($req['status'] ?? '')!=='pending' ) {
			return ['ok'=>false,'msg'=>'درخواستی یافت نشد.'];
		}
		$role = $req['role'] ?? '';
		$allowed = ['stp_parent','stp_creator','stp_coach','stp_validator'];
		if ( ! in_array($role,$allowed,true) ) return ['ok'=>false,'msg'=>'نقش نامعتبر است.'];

		$user = get_userdata( $uid );
		if ( ! $user ) return ['ok'=>false,'msg'=>'کاربر یافت نشد.'];
		$user->add_role( $role ); // افزودنی؛ نقشِ دانش‌آموز حفظ می‌شود

		// برای والد: ساختِ رابطه‌ی والد↔فرزند
		if ( $role === 'stp_parent' && ! empty($req['child_login']) ) {
			$child = get_user_by('login',$req['child_login']) ?: get_user_by('email',$req['child_login']);
			if ( $child ) {
				global $wpdb;
				$exists = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->prefix}stp_relationships WHERE parent_id=%d AND student_id=%d",
					$uid, $child->ID
				) );
				if ( ! $exists ) {
					$wpdb->insert( $wpdb->prefix.'stp_relationships', [
						'parent_id'=>$uid, 'student_id'=>$child->ID, 'status'=>'active', 'created_at'=>current_time('mysql'),
					] );
				}
			}
		}

		$req['status'] = 'approved';
		update_user_meta( $uid, 'stp_role_request', $req );
		if ( class_exists('STP_Notify') ) {
			$labels = ['stp_parent'=>'والد','stp_creator'=>'تولیدکننده','stp_coach'=>'مربی','stp_validator'=>'ناظر'];
			STP_Notify::push( $uid, '🎭 نقشِ تازه فعال شد',
				'نقشِ «'.($labels[$role]??$role).'» برایت تأیید و فعال شد.', 'success', '', STP_Notify::sms_on('role_approved') );
		}
		return ['ok'=>true,'msg'=>'نقش با موفقیت اعطا شد.'];
	}

	public static function reject( int $uid ): void {
		$req = get_user_meta( $uid, 'stp_role_request', true );
		if ( is_array($req) ) {
			$req['status'] = 'rejected';
			update_user_meta( $uid, 'stp_role_request', $req );
		}
	}
}
