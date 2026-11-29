<?php
/**
 * مدیریت بسته‌های بازیِ خارجی در پیشخوان وردپرس
 *
 * @package shajareh-tayyebah
 */

defined( 'ABSPATH' ) || exit;

class STP_Game_Packages_Admin {

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'register_menu' ], 20 );
		add_action( 'admin_post_stp_game_package_save', [ __CLASS__, 'handle_save' ] );
		add_action( 'admin_post_stp_game_package_review', [ __CLASS__, 'handle_review' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
	}

	public static function register_menu(): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) {
			return;
		}
		add_submenu_page(
			'stp-dashboard',
			'بسته‌های بازی خارجی',
			'🎮 بسته‌های بازی',
			'manage_stp_users',
			'stp-game-packages',
			[ __CLASS__, 'page_dispatcher' ]
		);
	}

	public static function enqueue_assets( string $hook ): void {
		if ( strpos( $hook, 'stp-game-packages' ) === false ) {
			return;
		}
		wp_enqueue_style( 'stp-admin-game-packages', STP_URL . 'admin/css/game-packages.css', [], STP_VERSION );
		wp_enqueue_script( 'stp-admin-game-packages', STP_URL . 'admin/js/game-packages.js', [ 'jquery', 'wp-util' ], STP_VERSION, true );
		wp_localize_script( 'stp-admin-game-packages', 'stpGamePackages', [
			'nonce' => wp_create_nonce( 'stp_game_packages' ),
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'strings' => [
				'confirmDelete' => 'آیا مطمئنید می‌خواهید این بسته را حذف کنید؟ این عمل برگشت‌ناپذیر است.',
				'confirmApprove' => 'با تأیید این بسته، بازی برای اتصال به درس‌های خارجی آزاد می‌شود. آیا ادامه می‌دهید؟',
				'confirmReject' => 'با رد این بسته، بازی غیرفعال می‌شود و در درس‌های موجود نمایش داده نمی‌شود. آیا ادامه می‌دهید؟',
			],
		] );
	}

	public static function page_dispatcher(): void {
		$action = sanitize_text_field( $_GET['action'] ?? '' );
		$id     = intval( $_GET['id'] ?? 0 );
		switch ( $action ) {
			case 'add':
			case 'edit':
				self::page_edit( $id );
				break;
			case 'review':
				self::page_review( $id );
				break;
			default:
				self::page_list();
				break;
		}
	}

	public static function page_list(): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}

		global $wpdb;
		$p = $wpdb->prefix;

		$status = sanitize_text_field( $_GET['status'] ?? '' );
		$search = sanitize_text_field( $_GET['s'] ?? '' );
		$paged  = max( 1, intval( $_GET['paged'] ?? 1 ) );
		$limit  = 20;
		$offset = ( $paged - 1 ) * $limit;

		$where = [];
		$prepare = [];
		if ( $status && in_array( $status, [ 'pending', 'approved', 'rejected' ], true ) ) {
			$where[] = 'gp.review_status = %s';
			$prepare[] = $status;
		}
		if ( $search !== '' ) {
			$where[] = '(gp.slug LIKE %s OR gp.title LIKE %s OR u.display_name LIKE %s)';
			$prepare[] = '%' . $wpdb->esc_like( $search ) . '%';
			$prepare[] = '%' . $wpdb->esc_like( $search ) . '%';
			$prepare[] = '%' . $wpdb->esc_like( $search ) . '%';
		}
		$where_sql = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';

		$count_sql = "SELECT COUNT(*) FROM {$p}stp_game_packages gp LEFT JOIN {$wpdb->users} u ON u.ID = gp.author_id {$where_sql}";
		$total_items = $prepare ? $wpdb->get_var( $wpdb->prepare( $count_sql, $prepare ) ) : $wpdb->get_var( $count_sql );
		$total_pages = ceil( $total_items / $limit );

		$query = "SELECT gp.*, u.display_name AS author_name FROM {$p}stp_game_packages gp LEFT JOIN {$wpdb->users} u ON u.ID = gp.author_id {$where_sql} ORDER BY gp.created_at DESC LIMIT %d OFFSET %d";
		$prepare[] = $limit;
		$prepare[] = $offset;
		$packages = $wpdb->get_results( $wpdb->prepare( $query, $prepare ), ARRAY_A );
		?>
		<div class="wrap stp-admin" dir="rtl">
			<h1 class="wp-heading-inline">🎮 بسته‌های بازی خارجی</h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=stp-game-packages&action=add' ) ); ?>" class="page-title-action">➕ افزودن بسته جدید</a>
			<hr class="wp-header-end">

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="stp-game-packages">
				<label for="status">وضعیت بررسی:</label>
				<select name="status" id="status">
					<option value="">همه</option>
					<option value="pending" <?php selected( $status, 'pending' ); ?>>در انتظار</option>
					<option value="approved" <?php selected( $status, 'approved' ); ?>>تأیید شده</option>
					<option value="rejected" <?php selected( $status, 'rejected' ); ?>>رد شده</option>
				</select>
				<label for="s">جستجو (اسلاگ، عنوان، نویسنده):</label>
				<input type="search" name="s" id="s" value="<?php echo esc_attr( $search ); ?>">
				<button type="submit" class="button">فیلتر</button>
				<?php if ( $status || $search !== '' ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=stp-game-packages' ) ); ?>" class="button">پاک کردن فیلتر</a>
				<?php endif; ?>
			</form>

			<?php if ( empty( $packages ) ) : ?>
				<div class="notice notice-info"><p>هیچ بسته‌ای یافت نشد.</p></div>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th scope="col">اسلاگ</th>
							<th scope="col">عنوان</th>
							<th scope="col">نویسنده</th>
							<th scope="col">نسخه</th>
							<th scope="col">وضعیت</th>
							<th scope="col">تاریخ ایجاد</th>
							<th scope="col">عملیات</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $packages as $pkg ) : ?>
							<tr>
								<td><code><?php echo esc_html( $pkg['slug'] ); ?></code></td>
								<td><strong><?php echo esc_html( $pkg['title'] ); ?></strong></td>
								<td><?php echo esc_html( $pkg['author_name'] ?? '—' ); ?></td>
								<td><?php echo esc_html( $pkg['version'] ); ?></td>
								<td>
									<?php
									$status_label = [
										'pending'  => '⏳ در انتظار',
										'approved' => '✅ تأیید شده',
										'rejected' => '❌ رد شده',
									][ $pkg['review_status'] ] ?? $pkg['review_status'];
									$class = 'stp-status-' . esc_attr( $pkg['review_status'] );
									echo '<span class="stp-status ' . esc_attr( $class ) . '">' . $status_label . '</span>';
									?>
								</td>
								<td><?php echo esc_html( date_i18n( 'Y/m/d H:i', strtotime( $pkg['created_at'] ) ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=stp-game-packages&action=view&id=' . $pkg['id'] ) ); ?>" class="button button-small">مشاهده</a>
									<?php if ( 'approved' !== $pkg['review_status'] ) : ?>
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=stp-game-packages&action=edit&id=' . $pkg['id'] ) ); ?>" class="button button-small">ویرایش</a>
									<?php endif; ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=stp-game-packages&action=review&id=' . $pkg['id'] ) ); ?>" class="button button-small button-primary">بررسی</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo paginate_links( [
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'prev_text' => '&laquo; قبلی',
							'next_text' => 'بعدی &raquo;',
							'total'     => $total_pages,
							'current'   => $paged,
						] );
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function page_edit( int $id = 0 ): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}

		global $wpdb;

		$is_new = $id < 1;
		$package = $is_new ? null : $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}stp_game_packages WHERE id = %d", $id ), ARRAY_A );

		if ( ! $is_new && ! $package ) {
			wp_die( 'بسته یافت نشد.' );
		}

		$author_user = $is_new ? wp_get_current_user() : get_userdata( (int) ( $package['author_id'] ?? 0 ) );
		$defaults = [
			'slug'         => '',
			'title'        => '',
			'version'      => '2.0.0',
			'manifest'     => wp_json_encode( [
				'schema_version' => '1.3',
				'slug'           => '',
				'version'        => '2.0.0',
				'dimensions'     => [],
				'traits'         => [],
				'events'         => [],
				'pledge'         => [ 'enabled' => false, 'options' => [] ],
			], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ),
			'review_status' => 'pending',
		];
		$data = $is_new ? $defaults : array_merge( $defaults, $package );
		$data['author_name'] = ( $author_user && ! is_wp_error( $author_user ) ) ? $author_user->display_name : 'کاربر حذف‌شده';
		?>
		<div class="wrap stp-admin" dir="rtl">
			<h1><?php echo $is_new ? '➕ افزودن بسته بازی جدید' : '✏️ ویرایش بسته: ' . esc_html( $data['title'] ); ?></h1>
			<hr class="wp-header-end">

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="stp_game_package_save">
				<?php wp_nonce_field( 'stp_game_package_save_' . ( $is_new ? 'new' : $id ), '_stp_nonce' ); ?>
				<input type="hidden" name="id" value="<?php echo $id; ?>">

				<table class="form-table">
					<tr>
						<th scope="row"><label for="slug">اسلاگ بازی <span class="required">*</span></label></th>
						<td>
							<input type="text" id="slug" name="slug" value="<?php echo esc_attr( $data['slug'] ); ?>" class="regular-text" required pattern="[a-z0-9\-]+" title="فقط حروف کوچک انگلیسی، اعداد و خط تیره مجاز است. مثال: hamrah-mahdi">
							<p class="description">شناسه یکتا برای بازی. فقط حروف کوچک انگلیسی، اعداد و خط تیره مجاز است.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="title">عنوان فارسی <span class="required">*</span></label></th>
						<td>
							<input type="text" id="title" name="title" value="<?php echo esc_attr( $data['title'] ); ?>" class="regular-text" required>
							<p class="description">عنوان نمایشی بازی به فارسی.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label>نویسنده</label></th>
						<td><input type="text" value="<?php echo esc_attr( $data['author_name'] ); ?>" class="regular-text" disabled><p class="description">نویسنده از حساب کاربری وردپرس ثبت می‌شود.</p></td>
					</tr>
					<tr>
						<th scope="row"><label for="version">نسخهٔ بازی <span class="required">*</span></label></th>
						<td><input type="text" id="version" name="version" value="<?php echo esc_attr( $data['version'] ); ?>" class="regular-text" required pattern="[A-Za-z0-9._-]+"><p class="description">نسخهٔ محتوای بازی، مستقل از نسخهٔ افزونه؛ باید با نسخهٔ مانیفست یکسان باشد.</p></td>
					</tr>
					<tr>
						<th scope="row"><label for="manifest">مانیفست (JSON) <span class="required">*</span></label></th>
						<td>
							<textarea id="manifest" name="manifest" rows="14" class="large-text code" required><?php echo esc_textarea( $data['manifest'] ); ?></textarea>
							<p class="description">ساختار مانیفست مطابق schema_version 1.3. ابعاد اخلاقی، صفت‌های بازی، رویدادها و گزینه‌های پیمان را تعریف کنید.</p>
							<button type="button" class="button button-secondary" id="validate_manifest">اعتبارسنجی مانیفست</button>
							<div id="manifest-validation-result" style="margin-top:8px;"></div>
						</td>
					</tr>
				</table>

				<p class="submit">
					<button type="submit" class="button button-primary">ذخیره بسته</button>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=stp-game-packages' ) ); ?>" class="button">انصراف</a>
				</p>
			</form>
		</div>

		<script>
		document.getElementById('validate_manifest').addEventListener('click', function() {
			const textarea = document.getElementById('manifest');
			const result = document.getElementById('manifest-validation-result');
			try {
				const json = JSON.parse(textarea.value);
				if (json.schema_version !== '1.3') {
					result.innerHTML = '<div class="notice notice-warning"><p>⚠️ schema_version باید "1.3" باشد.</p></div>';
					return;
				}
				result.innerHTML = '<div class="notice notice-success"><p>✅ مانیفست معتبر است.</p></div>';
			} catch (e) {
				result.innerHTML = '<div class="notice notice-error"><p>❌ JSON نامعتبر: ' + e.message + '</p></div>';
			}
		});
		</script>
		<?php
	}

	public static function page_review( int $id = 0 ): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}

		global $wpdb;
		$package = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}stp_game_packages WHERE id = %d", $id ), ARRAY_A ) : null;
		if ( ! $package ) {
			wp_die( 'بسته یافت نشد.' );
		}

		$manifest = null;
		$author_user = get_userdata( (int) ( $package['author_id'] ?? 0 ) );
		if ( ! empty( $package['manifest'] ) ) {
			$manifest = json_decode( $package['manifest'], true );
			if ( ! $manifest || ! is_array( $manifest ) ) {
				$manifest = null;
			}
		}
		?>
		<div class="wrap stp-admin" dir="rtl">
			<h1>🔍 بررسی بسته: <?php echo esc_html( $package['title'] ); ?></h1>
			<hr class="wp-header-end">

			<div class="stp-review-grid">
				<div class="stp-review-sidebar">
					<h3>وضعیت فعلی</h3>
					<ul>
						<li><strong>اسلاگ:</strong> <code><?php echo esc_html( $package['slug'] ); ?></code></li>
						<li><strong>نسخه:</strong> <?php echo esc_html( $package['version'] ); ?></li>
						<li><strong>نویسنده:</strong> <?php echo esc_html( ( $author_user && ! is_wp_error( $author_user ) ) ? $author_user->display_name : 'کاربر حذف‌شده' ); ?></li>
						<li><strong>مسیر:</strong> <code><?php echo esc_html( $package['base_path'] . $package['entry'] ); ?></code></li>
						<li><strong>تاریخ ایجاد:</strong> <?php echo esc_html( date_i18n( 'Y/m/d H:i', strtotime( $package['created_at'] ) ) ); ?></li>
						<li>
							<strong>وضعیت بررسی:</strong>
							<span class="stp-status stp-status-<?php echo esc_attr( $package['review_status'] ); ?>">
								<?php
								$label = [
									'pending'  => 'در انتظار',
									'approved' => 'تأیید شده',
									'rejected' => 'رد شده',
								][ $package['review_status'] ] ?? $package['review_status'];
								echo esc_html( $label );
								?>
							</span>
						</li>
					</ul>

					<h3>اقدام بررسی</h3>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="stp_game_package_review">
						<?php wp_nonce_field( 'stp_game_package_review_' . $id, '_stp_nonce' ); ?>
						<input type="hidden" name="id" value="<?php echo $id; ?>">

						<p>
							<label for="review_decision">تصمیم:</label><br>
							<select name="review_decision" id="review_decision" required>
								<option value="">— انتخاب کنید —</option>
								<option value="approve">✅ تأیید (بازی برای اتصال به درس‌ها آزاد می‌شود)</option>
								<option value="reject">❌ رد (بازی غیرفعال می‌شود)</option>
							</select>
						</p>
						<p>
							<label for="review_notes">یادداشت بررسی (اختیاری):</label><br>
							<textarea name="review_notes" id="review_notes" rows="4" class="large-text"></textarea>
						</p>
						<p class="submit">
							<button type="submit" class="button button-primary">اعمال تصمیم</button>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=stp-game-packages' ) ); ?>" class="button">بازگشت به لیست</a>
						</p>
					</form>
				</div>

				<div class="stp-review-main">
					<h3>مانیفست بازی</h3>
					<pre class="stp-manifest-json"><code><?php echo esc_html( json_encode( $manifest ?: [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></code></pre>

					<h3>کلیدهای مجاز در این بازی</h3>
					<?php if ( $manifest && class_exists( 'STP_Game_Packages' ) ) : ?>
						<?php $allowed = STP_Game_Packages::allowed_keys( $manifest ); ?>
						<ul class="stp-allowed-keys">
							<?php foreach ( $allowed as $key ) : ?>
								<li><code><?php echo esc_html( $key ); ?></code></li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p>مانیفست معتبری برای نمایش کلیدها وجود ندارد.</p>
					<?php endif; ?>

					<h3>یادداشت بازبینی</h3>
					<?php if ( ! empty( $package['review_note'] ) ) : ?>
						<div class="stp-notes"><?php echo nl2br( esc_html( $package['review_note'] ) ); ?></div>
					<?php else : ?>
						<p>یادداشتی ثبت نشده.</p>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}

		$id = intval( $_POST['id'] ?? 0 );
		$nonce_action = 'stp_game_package_save_' . ( $id ? $id : 'new' );

		if ( ! isset( $_POST['_stp_nonce'] ) || ! wp_verify_nonce( $_POST['_stp_nonce'], $nonce_action ) ) {
			wp_die( 'اعتبارسنجی ناکام. لطفاً صفحه را بروزرسانی کنید.' );
		}

		global $wpdb;

		$slug         = sanitize_text_field( $_POST['slug'] ?? '' );
		$title        = sanitize_text_field( $_POST['title'] ?? '' );
		$version      = sanitize_text_field( $_POST['version'] ?? '' );
		$manifest_raw = stripslashes( $_POST['manifest'] ?? '' );

		if ( $slug === '' ) {
			wp_die( 'اسلاگ الزامی است.' );
		}
		if ( ! preg_match( '/^[a-z0-9\-]+$/', $slug ) ) {
			wp_die( 'اسلاگ نامعتبر. فقط حروف کوچک انگلیسی، اعداد و خط تیره مجاز است.' );
		}

		if ( '' === $version || ! preg_match( '/^[A-Za-z0-9._-]+$/', $version ) ) wp_die( 'نسخهٔ بازی نامعتبر است.' );
		$manifest = json_decode( $manifest_raw, true );
		if ( ! is_array( $manifest ) || ( $manifest['schema_version'] ?? '' ) !== '1.3' ) {
			wp_die( 'مانیفست نامعتبر. باید schema_version = "1.3" داشته باشد.' );
		}
		$manifest['slug'] = $slug;
		$manifest['version'] = $version;
		foreach ( [ 'dimensions', 'traits', 'events' ] as $list_key ) if ( ! isset( $manifest[ $list_key ] ) || ! is_array( $manifest[ $list_key ] ) ) $manifest[ $list_key ] = [];
		if ( ! isset( $manifest['pledge'] ) || ! is_array( $manifest['pledge'] ) ) $manifest['pledge'] = [ 'enabled' => false, 'options' => [] ];
		$manifest_json = wp_json_encode( $manifest, JSON_UNESCAPED_UNICODE );
		if ( ! $manifest_json ) wp_die( 'مانیفست قابل ذخیره نیست.' );
		$existing_row = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT author_id, review_status FROM {$wpdb->prefix}stp_game_packages WHERE id = %d", $id ) ) : null;
			if ( $id && ! $existing_row ) wp_die( 'بسته یافت نشد.' );
			if ( $id && (string) $existing_row->review_status === 'approved' ) wp_die( 'بستهٔ تأییدشده را ویرایش نکنید؛ نسخهٔ جدید با مسیر بازبینی جدا بسازید.' );

			$existing = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}stp_game_packages WHERE slug = %s AND id != %d",
			$slug,
			$id
		) );
		if ( $existing ) {
			wp_die( 'این اسلاگ قبلاً برای بسته دیگری ثبت شده است.' );
		}

		$table = $wpdb->prefix . 'stp_game_packages';
		$author_id = $id ? (int) $existing_row->author_id : get_current_user_id();
		$data = [
			'slug'          => $slug,
			'title'         => $title,
			'version'       => $version,
			'locale'        => 'fa',
			'direction'     => 'rtl',
			'age_group'     => '10-12',
			'source_origin' => 'installed_plugin',
			'author_id'     => $author_id,
			'entry'         => 'index.html',
			'base_path'     => 'games/' . $slug . '/',
			'manifest'      => $manifest_json,
			'manifest_hash' => hash( 'sha256', $manifest_json ),
			'updated_at'    => current_time( 'mysql' ),
		];

		if ( ! $id ) {
			$data['created_at'] = current_time( 'mysql' );
			$data['review_status'] = 'pending';
			$wpdb->insert( $table, $data );
			$new_id = (int) $wpdb->insert_id;
		} else {
			$data['review_status'] = 'pending';
			$data['reviewed_by'] = 0;
			$data['reviewed_at'] = null;
			$data['review_note'] = '';
			$wpdb->update( $table, $data, [ 'id' => $id ] );
			$new_id = $id;
		}
		if ( ! $new_id || $wpdb->last_error ) wp_die( 'ذخیرهٔ بسته انجام نشد: ' . esc_html( $wpdb->last_error ?: 'خطای نامشخص پایگاه داده' ) );

		wp_safe_redirect( add_query_arg( [
			'page'    => 'stp-game-packages',
			'updated' => '1',
			'id'      => $new_id,
		], admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_review(): void {
		if ( ! current_user_can( 'manage_stp_users' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}

		$id = intval( $_POST['id'] ?? 0 );
		if ( ! $id ) {
			wp_die( 'شناسه بسته نامعتبر.' );
		}

		if ( ! isset( $_POST['_stp_nonce'] ) || ! wp_verify_nonce( $_POST['_stp_nonce'], 'stp_game_package_review_' . $id ) ) {
			wp_die( 'اعتبارسنجی ناکام. لطفاً صفحه را بروزرسانی کنید.' );
		}

		$decision = sanitize_text_field( $_POST['review_decision'] ?? '' );
		$notes    = sanitize_textarea_field( $_POST['review_notes'] ?? '' );

			if ( ! in_array( $decision, [ 'approve', 'reject' ], true ) ) {
				wp_die( 'تصمیم نامعتبر.' );
			}

			global $wpdb;
			$package = $wpdb->get_row( $wpdb->prepare( "SELECT slug, version, entry, base_path, manifest FROM {$wpdb->prefix}stp_game_packages WHERE id = %d", $id ) );
			if ( ! $package ) wp_die( 'بسته یافت نشد.' );
			if ( $decision === 'approve' ) {
				$manifest = STP_Game_Packages::decode_manifest( (string) $package->manifest );
				$full_path = STP_PATH . (string) $package->base_path . ltrim( (string) $package->entry, '/' );
				if ( ! $manifest || (string) ( $manifest['slug'] ?? '' ) !== (string) $package->slug || (string) ( $manifest['version'] ?? '' ) !== (string) $package->version || ! STP_Game_Packages::is_safe_path( (string) $package->base_path, (string) $package->entry ) || ! is_file( $full_path ) ) wp_die( 'بسته پیش‌نیازهای لازم برای تأیید را ندارد: مانیفست، هویت، مسیر امن یا فایل index.html.' );
			}
			$new_status = $decision === 'approve' ? 'approved' : 'rejected';

		$wpdb->update(
			$wpdb->prefix . 'stp_game_packages',
				[
					'review_status' => $new_status,
					'reviewed_by'   => get_current_user_id(),
					'reviewed_at'   => current_time( 'mysql' ),
					'review_note'   => $notes,
				'updated_at'    => current_time( 'mysql' ),
			],
			[ 'id' => $id ]
		);

		wp_safe_redirect( add_query_arg( [
			'page'    => 'stp-game-packages',
			'reviewed' => '1',
		], admin_url( 'admin.php' ) ) );
		exit;
	}
}
