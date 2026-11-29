<?php
/**
 * مدیریت سازمان‌ها (مدارس، مساجد، مؤسسات) و اشتراک‌های B2B
 *
 * @package ShajarehTayyebah
 */

defined( 'ABSPATH' ) || exit;

class STP_Organizations_Admin {

public static function init() {
    add_action( 'admin_menu', [ __CLASS__, 'add_menu' ], 20 );
}

	/**
	 * افزودن منو به پیشخوان وردپرس
	 */
	public static function add_menu() {
		add_submenu_page(
			'stp-dashboard',
			'سازمان‌ها',
			'سازمان‌ها',
			'manage_stp_users',
			'stp-organizations',
			[ __CLASS__, 'page' ]
		);
	}

	/**
	 * صفحهٔ اصلی لیست سازمان‌ها
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_stp_users' ) ) {
			wp_die( 'دسترسی لازم را ندارید.' );
		}

		global $wpdb;
		$p = $wpdb->prefix;

		// شمارش دانش‌آموزان هر سازمان
		$orgs = $wpdb->get_results("
			SELECT o.*,
			       COUNT(DISTINCT e.student_id) AS student_count
			FROM {$p}stp_organizations o
			LEFT JOIN {$p}stp_enrollments e ON e.organization_id = o.id AND e.status = 'active'
			GROUP BY o.id
			ORDER BY o.id DESC
		");

		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">سازمان‌ها</h1>
			<a href="#" class="page-title-action">سازمان جدید</a>
			<hr class="wp-header-end">

			<div class="notice notice-info">
				<p>در این صفحه می‌توانید سازمان‌های ثبت‌شده (مدارس، مساجد، مؤسسات) را مشاهده، تعداد دانش‌آموزان فعال و وضعیت اشتراک هر سازمان را ببینید.</p>
			</div>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th>شناسه</th>
						<th>نام</th>
						<th>نوع</th>
						<th>مدیر</th>
						<th>تعداد دانش‌آموزان فعال</th>
						<th>وضعیت اشتراک</th>
						<th>تاریخ ایجاد</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $orgs ) ) : ?>
						<tr><td colspan="7" style="text-align:center">هیچ سازمانی ثبت نشده است.</td></tr>
					<?php else : ?>
						<?php foreach ( $orgs as $org ) : 
							$manager = get_userdata( $org->manager_id );
							$manager_name = $manager ? $manager->display_name : '(بدون مدیر)';
							$created_at = $org->created_at ? date_i18n( 'Y/m/d H:i', strtotime( $org->created_at ) ) : '—';
						?>
							<tr>
								<td><?php echo (int) $org->id; ?></td>
								<td><strong><?php echo esc_html( $org->name ); ?></strong></td>
								<td><?php echo esc_html( $org->type ); ?></td>
								<td><?php echo esc_html( $manager_name ); ?></td>
								<td><?php echo (int) $org->student_count; ?></td>
								<td><span class="stp-status stp-status-<?php echo esc_attr( $org->subscription_status ); ?>"><?php echo esc_html( self::status_label( $org->subscription_status ) ); ?></span></td>
								<td><?php echo $created_at; ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<style>
				.stp-status { padding: 2px 8px; border-radius: 3px; font-size: 12px; }
				.stp-status-active { background: #d4edda; color: #155724; }
				.stp-status-free_tier { background: #fff3cd; color: #856404; }
				.stp-status-inactive { background: #f8d7da; color: #721c24; }
			</style>
		</div>
		<?php
	}

	/**
	 * برچسب وضعیت اشتراک
	 */
	private static function status_label( $status ) {
		$map = [
			'active'   => 'فعال',
			'inactive' => 'غیرفعال',
			'suspended'=> 'معلق',
			'free_tier' => 'رایگان سه‌ماهه',
		];
		return $map[ $status ] ?? $status;
	}

	/**
	 * برچسب طرح اشتراک (مطابقت با نسخه‌های قبلی)
	 */
	private static function plan_label( $plan ) {
		return self::status_label( $plan );
	}
}
