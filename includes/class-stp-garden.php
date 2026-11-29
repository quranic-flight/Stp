<?php
/**
 * STP_Garden — باغ شخصی (CPT شهید، پیمان، مرور شبانه‌ی فانوس، و API باغ)
 *
 * هماهنگ با ساختار واقعی شجره طیبه (3.36.10-dev.10):
 *  - ستون دانش‌آموز در همه‌ی جداول: student_id (نه user_id)
 *  - درخت‌ها: stp_enrollments → stp_courses، میوه‌ها: stp_lesson_progress ⋈ stp_lessons (lesson_number)
 *  - وضعیت میوه از STP_Progress_State::ui_state() (تنها مرجع رسمی وضعیت progress)
 *  - پاسخ‌ها با envelope رسمی STP_API_Contract و در namespace موجود stp/v2
 *  - جداول جدید با نسخه‌ی مستقل (stp_garden_db_ver)؛ نیازی به دست‌زدن به STP_DB_VERSION نیست
 *
 * @since 3.37.0-garden
 */
defined( 'ABSPATH' ) || exit;

class STP_Garden {

	const DB_VER   = '3';
	const SEED_VER = '1';

	/** نوع‌های مجاز پیمان (برای تجمیع؛ متن آزاد قابل تجمیع نیست) */
	const PLEDGE_TYPES = [ 'suggested', 'mother_help', 'charity', 'greeting', 'friend_help', 'custom', 'other', 'game_value' ];

	/** جمله‌های شفافیت برای نوجوان (در متاباکس شهید قابل ویرایش‌اند؛ خالی = این پیش‌فرض) */
	const DEFAULT_PRIVACY_PARENT = 'والدت کارهای خوبت و پیمانت رو می‌بینه، ولی متن اشتباهت رو نه.';
	const DEFAULT_PRIVACY_COACH  = 'متن اشتباهت رو فقط خودت، مربیات و مسئول فنی سایت (فقط برای پشتیبانی) می‌بینن. والدت و دوستات نه.';
	const SUMMARY_ONLY_LINE      = 'مربی و والدت فقط می‌بینن چند روز مرور کردی، پیمانت چیه و چقدر بهش عمل کردی؛ متن مرورهات رو نه.';

	public static function init(): void {
		add_action( 'init', [ __CLASS__, 'register_cpt' ] );
		add_action( 'init', [ __CLASS__, 'maybe_seed' ], 20 );
		add_action( 'add_meta_boxes', [ __CLASS__, 'add_metabox' ] );
		add_action( 'save_post_stp_martyr', [ __CLASS__, 'save_metabox' ] );
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
		add_action( 'init', [ __CLASS__, 'register_bricks_element' ], 99 );
		add_action( 'admin_menu', [ __CLASS__, 'register_b2b_admin_menu' ], 15 );

		// B2B table (مستقیم، نه با hook)
		if ( version_compare( '3.37.0-dev.6', (string) get_option( 'stp_db_version', '0' ), '>' ) ) {
			self::create_b2b_table();
		}

		// Garden tables
		if ( get_option( 'stp_garden_db_ver' ) !== self::DB_VER || ! self::required_columns_ready() ) {
			self::create_tables();
		}
	}

	/* ==================================================================
	 * ۱) جداول
	 * ================================================================ */
	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		// ستاره‌های هر دانش‌آموز (رفاقت با شهدا)
		dbDelta( "CREATE TABLE {$wpdb->prefix}stp_user_martyrs (
            id         bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            martyr_id  bigint(20) NOT NULL,
            created_at datetime   DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY student_martyr (student_id, martyr_id)
        ) $charset;" );

		// پیمان با رفیق (خصوصی)
		dbDelta( "CREATE TABLE {$wpdb->prefix}stp_user_pledges (
            id          bigint(20)  NOT NULL AUTO_INCREMENT,
            student_id  bigint(20)  NOT NULL,
            martyr_id   bigint(20)  NOT NULL,
            pledge_text text        NOT NULL,
            pledge_type varchar(40) NOT NULL DEFAULT 'other',
            source_game varchar(50) NOT NULL DEFAULT '',
            is_active   tinyint(1)  NOT NULL DEFAULT 1,
            created_at  datetime    DEFAULT NULL,
            updated_at  datetime    DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_student_active (student_id, is_active),
            KEY idx_student_type (student_id, pledge_type)
        ) $charset;" );

        // مرور شبانه‌ی فانوس (خصوصی). توجه: جدول stp_reflections موجود برای «سرنخ‌های درس» است، نه این.
		dbDelta( "CREATE TABLE {$wpdb->prefix}stp_user_reflections (
            id              bigint(20) NOT NULL AUTO_INCREMENT,
            student_id      bigint(20) NOT NULL,
            martyr_id       bigint(20) NOT NULL DEFAULT 0,
            pledge_id       bigint(20) NOT NULL DEFAULT 0,
            reflection_date date       NOT NULL,
            good_deed       text       NOT NULL,
            mistake         text       NOT NULL,
            pledge_kept     varchar(10) NOT NULL DEFAULT '',
            created_at      datetime   DEFAULT NULL,
            updated_at      datetime   DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY student_day (student_id, reflection_date),
            KEY idx_student_kept (student_id, pledge_kept)
        ) $charset;" );

		// نسخه فقط پس از تأیید واقعی ستون‌ها موفق ثبت می‌شود؛ اگر migration
		// ناقص باشد، درخواست بعدی دوباره dbDelta را اجرا خواهد کرد.
		if ( self::required_columns_ready() ) {
			update_option( 'stp_garden_db_ver', self::DB_VER, false );
		}
	}

	private static function required_columns_ready(): bool {
		global $wpdb;
		$requirements = [
			[ $wpdb->prefix . 'stp_user_pledges', 'pledge_type' ],
			[ $wpdb->prefix . 'stp_user_pledges', 'source_game' ],
			[ $wpdb->prefix . 'stp_user_reflections', 'pledge_kept' ],
		];
		foreach ( $requirements as $req ) {
			[ $table, $column ] = $req;
			if ( ! $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $column ) ) ) return false;
		}
		return true;
	}

	/* ==================================================================
	 * ۱.۵) جدول درخواست‌های B2B (طرح خادم-مربی)
	 * ================================================================ */
	public static function maybe_create_b2b_table(): void {
		global $wpdb;
		if ( version_compare( '3.37.0-dev.6', (string) get_option( 'stp_db_version', '0' ), '>' ) ) {
			self::create_b2b_table();
		}
	}

	public static function create_b2b_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$wpdb->prefix}stp_b2b_requests (
			id            bigint(20)   NOT NULL AUTO_INCREMENT,
			center_name   varchar(255) NOT NULL,
			manager_name  varchar(255) NOT NULL,
			city          varchar(100) NOT NULL DEFAULT '',
			student_count int(11)      NOT NULL DEFAULT 0,
			phone         varchar(50)  NOT NULL DEFAULT '',
			status        varchar(20)  NOT NULL DEFAULT 'new',
			notes         text         DEFAULT NULL,
			ip_address    varchar(45)  NOT NULL DEFAULT '',
			created_at    datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at    datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_status (status),
			KEY idx_created (created_at)
		) $charset;" );
		update_option( 'stp_db_version', '3.37.0-dev.6', false );
	}

	/* ==================================================================
	 * ۱.۶) منوی ادمین برای مدیریت درخواست‌های B2B
	 * ================================================================ */
	public static function register_b2b_admin_menu(): void {
		add_submenu_page(
			'stp-dashboard',
			'درخواست‌های خادم-مربی',
			'درخواست‌های خادم-مربی',
			'manage_options',
			'stp-b2b-requests',
			[ __CLASS__, 'render_b2b_admin_page' ]
		);
	}

	public static function render_b2b_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'stp_b2b_requests';

		// تغییر وضعیت درخواست
		if ( isset( $_POST['b2b_action'] ) && isset( $_POST['request_id'] ) && isset( $_POST['new_status'] ) ) {
			check_admin_referer( 'stp_b2b_action' );
			$request_id = absint( $_POST['request_id'] );
			$new_status = sanitize_key( $_POST['new_status'] );
			if ( in_array( $new_status, [ 'new', 'contacted', 'approved', 'rejected' ], true ) && $request_id > 0 ) {
				$wpdb->update( $table, [ 'status' => $new_status ], [ 'id' => $request_id ], [ '%s' ], [ '%d' ] );
			}
		}

		// فیلتر وضعیت
		$status_filter = sanitize_key( $_GET['status'] ?? '' );
		$where = '';
		if ( $status_filter !== '' && in_array( $status_filter, [ 'new', 'contacted', 'approved', 'rejected' ], true ) ) {
			$where = $wpdb->prepare( 'WHERE status = %s', $status_filter );
		}

		$requests = $wpdb->get_results( "SELECT * FROM {$table} {$where} ORDER BY created_at DESC" );
		?>
		<div class="wrap">
			<h1>درخواست‌های خادم-مربی</h1>

			<form method="get" action="admin.php?page=stp-b2b-requests">
				<input type="hidden" name="page" value="stp-b2b-requests">
				<label for="status">فیلتر بر اساس وضعیت:</label>
				<select name="status" id="status">
					<option value="" <?php echo $status_filter === '' ? 'selected' : ''; ?>>همه</option>
					<option value="new" <?php echo $status_filter === 'new' ? 'selected' : ''; ?>>جدید</option>
					<option value="contacted" <?php echo $status_filter === 'contacted' ? 'selected' : ''; ?>>تماس گرفته شده</option>
					<option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>تأیید شده</option>
					<option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>رد شده</option>
				</select>
				<button type="submit" class="button">اعمال فیلتر</button>
			</form>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th>کد درخواست</th>
						<th>نام مرکز</th>
						<th>نام مدیر</th>
						<th>شهر</th>
						<th>تعداد دانش‌آموز</th>
						<th>شماره تماس</th>
						<th>وضعیت</th>
						<th>تاریخ ثبت</th>
						<th>عملیات</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( (array) $requests as $r ) : ?>
					<tr>
						<td>#<?php echo (int) $r->id; ?></td>
						<td><?php echo esc_html( $r->center_name ); ?></td>
						<td><?php echo esc_html( $r->manager_name ); ?></td>
						<td><?php echo esc_html( $r->city ); ?></td>
						<td><?php echo (int) $r->student_count; ?></td>
						<td><?php echo esc_html( $r->phone ); ?></td>
						<td>
							<?php
							$status_labels = [
								'new'        => 'جدید',
								'contacted'  => 'تماس گرفته شده',
								'approved'   => 'تأیید شده',
								'rejected'   => 'رد شده',
							];
							echo esc_html( $status_labels[$r->status] ?? $r->status );
							?>
						</td>
						<td><?php echo esc_html( $r->created_at ); ?></td>
						<td>
							<form method="post" action="" style="display:inline">
								<?php wp_nonce_field( 'stp_b2b_action' ); ?>
								<input type="hidden" name="b2b_action" value="update_status">
								<input type="hidden" name="request_id" value="<?php echo (int) $r->id; ?>">
								<select name="new_status">
									<?php foreach ( [ 'new' => 'جدید', 'contacted' => 'تماس گرفته شده', 'approved' => 'تأیید شده', 'rejected' => 'رد شده' ] as $val => $label ) : ?>
										<option value="<?php echo esc_attr( $val ); ?>" <?php echo $r->status === $val ? 'selected' : ''; ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
								<button type="submit" class="button button-small">تغییر</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/* ==================================================================
	 * ۲) CPT شهید + متاباکس
	 * ================================================================ */
	public static function register_cpt(): void {
		/* زیرمنوی «شجره طیبه»: والد (stp-dashboard) در STP_Admin_Core::register_menus با اولویت ۵ روی admin_menu
		 * ثبت می‌شود، پس زیرمنوی CPT (اولویت ۱۰ هسته) همیشه بعد از والد می‌آید. اسلاگ با فیلتر قابل تغییر است. */
		$parent = apply_filters( 'stp_garden_admin_parent', 'stp-dashboard' );
		$cap    = 'manage_options';   // محتوای شهدا فقط توسط مدیر سایت ویرایش شود (نه مربی/والد)
		register_post_type( 'stp_martyr', [
			'labels'       => [
				'name' => 'شهدای باغ', 'singular_name' => 'شهید', 'menu_name' => 'شهدای باغ',
				'all_items' => '🌟 شهدای باغ', 'add_new' => 'افزودن شهید', 'add_new_item' => 'افزودن شهید', 'edit_item' => 'ویرایش شهید',
			],
			'public'       => false,   // فقط از طریق API لاگین‌شده
			'show_ui'      => true,
			'show_in_menu' => $parent,   // زیرمنو، نه منوی مستقل
			'show_in_rest' => false,
			'supports'     => [ 'title', 'thumbnail' ],
			'map_meta_cap' => true,
			'capabilities' => [
				'edit_posts' => $cap, 'edit_others_posts' => $cap, 'edit_published_posts' => $cap, 'edit_private_posts' => $cap,
				'publish_posts' => $cap, 'read_private_posts' => $cap, 'create_posts' => $cap,
				'delete_posts' => $cap, 'delete_others_posts' => $cap, 'delete_published_posts' => $cap, 'delete_private_posts' => $cap,
			],
		] );
	}

	private static function fields(): array {
		return [
			'stp_date_text'         => [ 'تاریخ شهادت (متن آزاد، از منبع تأییدشده)', 'text' ],
			'stp_quote'             => [ 'جمله‌ی کوتاه روی کارت', 'text' ],
			'stp_pledge_suggestion' => [ 'پیمان پیشنهادی', 'text' ],
			'stp_friend_line'       => [ 'جمله‌ی رفیق (بعد از مرور فانوس)', 'textarea' ],
			'stp_book_pages'        => [ 'صفحات کتاب زندگی (هر صفحه را با یک خطِ فقط شامل --- جدا کنید)', 'pages' ],
		];
	}

	public static function add_metabox(): void {
		add_meta_box( 'stp_martyr_fields', 'اطلاعات کارت شهید', [ __CLASS__, 'render_metabox' ], 'stp_martyr' );
	}

	public static function render_metabox( $post ): void {
		wp_nonce_field( 'stp_martyr_save', 'stp_martyr_nonce' );
		foreach ( self::fields() as $k => $def ) {
			[ $label, $type ] = $def;
			$v = get_post_meta( $post->ID, $k, true );
			echo '<p><label for="' . esc_attr( $k ) . '"><strong>' . esc_html( $label ) . '</strong></label><br>';
			if ( $type === 'text' ) {
				printf( '<input type="text" class="widefat" id="%1$s" name="%1$s" value="%2$s">', esc_attr( $k ), esc_attr( $v ) );
			} else {
				printf( '<textarea class="widefat" rows="%3$d" id="%1$s" name="%1$s">%2$s</textarea>', esc_attr( $k ), esc_textarea( $v ), $type === 'pages' ? 12 : 3 );
			}
			echo '</p>';
		}
	}

	public static function save_metabox( $id ): void {
		$nonce = isset( $_POST['stp_martyr_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['stp_martyr_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'stp_martyr_save' ) ) return;
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
		if ( ! current_user_can( 'edit_post', $id ) ) return;
		foreach ( array_keys( self::fields() ) as $k ) {
			if ( isset( $_POST[ $k ] ) ) {
				update_post_meta( $id, $k, sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) );
			}
		}
	}

	/** داده‌ی اولیه‌ی شهید مهدی صابری؛ فقط یک‌بار، و بدون بازنویسی ویرایش‌های بعدی. */
	public static function maybe_seed(): void {
		if ( get_option( 'stp_garden_seed_ver' ) === self::SEED_VER ) return;
		$exists = get_posts( [ 'post_type' => 'stp_martyr', 'post_status' => 'any', 'meta_key' => '_stp_seed_key',
			'meta_value' => 'mehdi-saberi', 'numberposts' => 1, 'fields' => 'ids' ] );
		if ( ! $exists ) {
			$pages = implode( "\n---\n", [
				'مهدی ۳-۴ ساله بود که بیشتر سوره‌های جزء ۳۰ را حفظ بود. او عاشق قرآن بود.',
				'او در هیئت حضرت علی‌اکبر(ع) در قم، از آشپزی تا برق‌کشی، هیچ کاری را از خود دریغ نمی‌کرد.',
				'او فرمانده گروهان حضرت علی‌اکبر(ع) در تیپ فاطمیون شد و برای دفاع از حرم به سوریه رفت.',
			] );
			$id = wp_insert_post( [
				'post_type' => 'stp_martyr', 'post_status' => 'publish', 'post_title' => 'مهدی صابری',
				'meta_input' => [
					'_stp_seed_key'         => 'mehdi-saberi',
					'stp_date_text'         => '',   // تکمیل شود (منبع تأییدشده)
					'stp_quote'             => '',   // تکمیل شود
					'stp_pledge_suggestion' => 'امروز به مادرم کمک می‌کنم (مثل مهدی که در هیئت خدمت می‌کرد).',
					'stp_friend_line'       => 'رفیقت مهدی می‌گوید: آفرین که امروز مثل یک سرباز کوچک، به دیگران کمک کردی. من هم در این راه کنارتم.',
					'stp_book_pages'        => $pages,
				],
			] );
			if ( $id && ! is_wp_error( $id ) ) update_option( 'stp_garden_default_martyr', (int) $id, false );
		}
		update_option( 'stp_garden_seed_ver', self::SEED_VER, false );
	}

	/* ==================================================================
	 * ۳) داده
	 * ================================================================ */

	/**
	 * درخت‌ها = دوره‌های فعال دانش‌آموز (stp_enrollments)، میوه‌ها = ردیف‌های stp_lesson_progress.
	 * همان منطق STP_DB_V2::get_tree_data، ولی با یک query برای همه‌ی دوره‌ها (بدون N+1).
	 * رسیده = approved (بازخورد مربی تأیید شده) | نارس = in_progress یا pending_review | قفل = not_started
	 * @return array|null  null یعنی خطای دیتابیس
	 */
	private static function trees( int $uid ): ?array {
		global $wpdb;
		$p = $wpdb->prefix;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT c.id AS course_id, c.title AS course_title, c.tree_style,
			        l.id AS lesson_id, l.lesson_number, l.title AS lesson_title,
			        lp.status AS lp_status, lp.special_badge
			 FROM {$p}stp_enrollments e
			 JOIN {$p}stp_courses c          ON c.id = e.course_id
			 JOIN {$p}stp_lesson_progress lp ON lp.enrollment_id = e.id
			 JOIN {$p}stp_lessons l          ON l.id = lp.lesson_id
			 WHERE e.student_id = %d AND e.status = 'active'
			 ORDER BY e.enrolled_at ASC, c.id ASC, l.lesson_number ASC",
			$uid
		) );
		if ( $wpdb->last_error ) return null;

		$trees = [];
		foreach ( (array) $rows as $r ) {
			$cid = (int) $r->course_id;
			if ( ! isset( $trees[ $cid ] ) ) {
				$trees[ $cid ] = [ 'id' => $cid, 'title' => $r->course_title, 'tree_style' => $r->tree_style ?: 'default',
					'ripe' => 0, 'total' => 0, 'fruits' => [] ];
			}
			$ui = STP_Progress_State::ui_state( (object) [ 'status' => $r->lp_status ] );
			if ( $ui === 'approved' )                                   { $status = 'ripe'; $trees[ $cid ]['ripe']++; }
			elseif ( $ui === 'in_progress' || $ui === 'pending_review' ) { $status = 'unripe'; }
			else                                                        { $status = 'locked'; }
			$trees[ $cid ]['total']++;
			$trees[ $cid ]['fruits'][] = [
				'id'            => (int) $r->lesson_id,
				'number'        => (int) $r->lesson_number,
				'title'         => $r->lesson_title,
				'status'        => $status,   // ripe | unripe | locked
				'ui_state'      => $ui,       // برای متن دقیق‌تر، مثلاً «منتظر بازخورد مربی»
				'special_badge' => (bool) $r->special_badge,
			];
		}
		return array_values( $trees );
	}

	private static function martyr_payload( $post ): array {
		$raw   = (string) get_post_meta( $post->ID, 'stp_book_pages', true );
		$pages = array_values( array_filter( array_map( 'trim', preg_split( '/^\s*---\s*$/m', $raw ) ) ) );
		return [
			'id'                => (int) $post->ID,
			'name'              => get_the_title( $post ),
			'photo'             => get_the_post_thumbnail_url( $post, 'medium' ) ?: null,
			'date_text'         => (string) get_post_meta( $post->ID, 'stp_date_text', true ),
			'quote'             => (string) get_post_meta( $post->ID, 'stp_quote', true ),
			'pledge_suggestion' => (string) get_post_meta( $post->ID, 'stp_pledge_suggestion', true ),
			'book_pages'        => $pages,
		];
	}

	/** ستاره‌های دانش‌آموز؛ اگر هنوز هیچ‌کدام ندارد، شهید پیش‌فرض (بدون نوشتن در دیتابیس) */
	private static function martyr_ids( int $uid ): array {
		global $wpdb;
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
			"SELECT martyr_id FROM {$wpdb->prefix}stp_user_martyrs WHERE student_id = %d ORDER BY id ASC", $uid ) ) );
		if ( ! $ids && ( $d = (int) get_option( 'stp_garden_default_martyr' ) ) ) $ids = [ $d ];
		return $ids;
	}

	private static function stars( int $uid ): array {
		$ids = self::martyr_ids( $uid );
		if ( ! $ids ) return [];
		$posts = get_posts( [ 'post_type' => 'stp_martyr', 'post_status' => 'publish', 'post__in' => $ids,
			'orderby' => 'post__in', 'numberposts' => -1 ] );
		return array_map( [ __CLASS__, 'martyr_payload' ], $posts );
	}

	/** ثبت المان Bricks؛ اگر Bricks فعال نباشد یا فایل نباشد، هیچ اتفاقی نمی‌افتد. */
	public static function register_bricks_element(): void {
		if ( ! class_exists( '\Bricks\Elements' ) ) return;
		$file = STP_PATH . 'integrations/class-stp-bricks-element.php';
		if ( file_exists( $file ) ) {
			\Bricks\Elements::register_element( $file, 'stp-garden', 'STP_Bricks_Garden_Element' );
		}
		$parent_file = STP_PATH . 'includes/class-stp-bricks-parent-panel.php';
		if ( file_exists( $parent_file ) ) {
			\Bricks\Elements::register_element( $parent_file, 'stp-parent-panel', 'STP_Bricks_Parent_Panel_Element' );
		}
		$coach_file = STP_PATH . 'includes/class-stp-bricks-coach-panel.php';
		if ( file_exists( $coach_file ) ) {
			\Bricks\Elements::register_element( $coach_file, 'stp-coach-panel', 'STP_Bricks_Coach_Panel_Element' );
		}
		$b2b_file = STP_PATH . 'includes/class-stp-bricks-b2b-landing.php';
		if ( file_exists( $b2b_file ) ) {
			\Bricks\Elements::register_element( $b2b_file, 'stp-b2b-landing', 'STP_Bricks_B2B_Landing_Element' );
		}

	}

	/* ==================================================================
	 * ۴) REST — /wp-json/stp/v2/garden/...  (envelope رسمی STP_API_Contract)
	 * ================================================================ */
	public static function register_routes(): void {
		$ns   = 'stp/v2';
		$perm = [ __CLASS__, 'can_use' ];
		register_rest_route( $ns, '/garden/me', [ 'methods' => 'GET', 'callback' => [ __CLASS__, 'get_me' ], 'permission_callback' => $perm ] );
		register_rest_route( $ns, '/garden/pledge', [ 'methods' => 'POST', 'callback' => [ __CLASS__, 'save_pledge' ], 'permission_callback' => $perm ] );
        register_rest_route( $ns, '/garden/reflection', [ 'methods' => 'POST', 'callback' => [ __CLASS__, 'save_reflection' ], 'permission_callback' => $perm ] );
        register_rest_route( $ns, '/garden/habits', [ 'methods' => 'GET', 'callback' => [ __CLASS__, 'get_habits' ], 'permission_callback' => [ __CLASS__, 'can_read_habits' ] ] );
		if ( self::summary_enabled() ) {
			register_rest_route( $ns, '/students/(?P<id>\d+)/habit-summary', [
				'methods' => 'GET', 'callback' => [ __CLASS__, 'get_habit_summary' ], 'permission_callback' => [ __CLASS__, 'can_view_summary' ] ] );
		}
		if ( self::reflections_enabled() ) {
			register_rest_route( $ns, '/students/(?P<id>\d+)/reflections', [
				'methods' => 'GET', 'callback' => [ __CLASS__, 'get_reflections' ], 'permission_callback' => [ __CLASS__, 'can_view_summary' ],
				'args' => [ 'from' => [ 'type' => 'string' ], 'to' => [ 'type' => 'string' ] ] ] );
		}
		register_rest_route( $ns, '/garden/coach-students', [ 'methods' => 'GET', 'callback' => [ __CLASS__, 'get_coach_students' ], 'permission_callback' => [ __CLASS__, 'can_read_coach_students' ] ] );
		register_rest_route( $ns, '/b2b/request', [ 'methods' => 'POST', 'callback' => [ __CLASS__, 'post_b2b_request' ], 'permission_callback' => '__return_true' ] );
	}

	/** فقط دانش‌آموز (و مدیر سایت برای تست). والد/مربی هیچ دسترسی‌ای به پیمان و مرور ندارند. */
	public static function can_use(): bool {
		if ( ! is_user_logged_in() ) return false;
		$u = wp_get_current_user();
		return in_array( 'stp_student', (array) $u->roles, true ) || current_user_can( 'manage_options' );
	}

	/** والد/مربی فقط شاخص‌های aggregate را می‌بینند؛ هیچ متن خصوصی از این مسیر خوانده نمی‌شود. */
	public static function can_read_habits( WP_REST_Request $req ): bool {
		if ( ! is_user_logged_in() ) return false;
		$user  = wp_get_current_user();
		$roles = (array) $user->roles;
		if ( ! array_intersect( [ 'stp_parent', 'stp_coach', 'stp_admin', 'administrator' ], $roles ) ) return false;
		$viewer  = (int) $user->ID;
		$student = absint( $req->get_param( 'student_id' ) ?: $viewer );
		if ( in_array( 'administrator', $roles, true ) ) return true;
		return class_exists( 'STP_Authorization' ) && STP_Authorization::can_view_student( $viewer, $student );
	}

	/** فقط مربی (و مدیر برای تست) می‌تواند فهرست دانش‌آموزانِ خود را ببیند. */
	public static function can_read_coach_students( WP_REST_Request $req ): bool {
		if ( ! is_user_logged_in() ) return false;
		$user  = wp_get_current_user();
		$roles = (array) $user->roles;
		return in_array( 'stp_coach', $roles, true ) || in_array( 'administrator', $roles, true ) || current_user_can( 'manage_options' );
	}

	/** فهرست دانش‌آموزانِ متصل به این مربی (شناسه + نام). */
	public static function get_coach_students( WP_REST_Request $req ): WP_REST_Response {
		global $wpdb;
		$user   = wp_get_current_user();
		$roles  = (array) $user->roles;
		$viewer = (int) $user->ID;
		$isAdmin = in_array( 'administrator', $roles, true ) || current_user_can( 'manage_options' );
		$coachFilter = $isAdmin ? absint( $req->get_param( 'coach_id' ) ) : 0;
		if ( $isAdmin && $coachFilter > 0 ) {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT DISTINCT e.student_id, u.display_name
				 FROM {$wpdb->prefix}stp_enrollments e
				 JOIN {$wpdb->users} u ON u.ID = e.student_id
				 WHERE e.coach_id = %d AND e.status = 'active'
				 ORDER BY u.display_name ASC",
				$coachFilter
			) );
		} elseif ( $isAdmin ) {
			$rows = $wpdb->get_results(
				"SELECT DISTINCT e.student_id, u.display_name
				 FROM {$wpdb->prefix}stp_enrollments e
				 JOIN {$wpdb->users} u ON u.ID = e.student_id
				 WHERE e.status = 'active'
				 ORDER BY u.display_name ASC"
			);
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT DISTINCT e.student_id, u.display_name
				 FROM {$wpdb->prefix}stp_enrollments e
				 JOIN {$wpdb->users} u ON u.ID = e.student_id
				 WHERE e.coach_id = %d AND e.status = 'active'
				 ORDER BY u.display_name ASC",
				$viewer
			) );
		}
		$students = [];
		foreach ( (array) $rows as $r ) {
			$students[] = [
				'id'   => (int) $r->student_id,
				'name' => (string) $r->display_name,
			];
		}
		return self::ok( 'fetched', [ 'students' => $students ] );
	}

	/** دریافت درخواست B2B برای طرح خادم-مربی (عمومی، نیازمند ورود نیست). */
	public static function post_b2b_request( WP_REST_Request $req ): WP_REST_Response {
		global $wpdb;

		// ۱) Honeypot — فیلد مخفی website_url؛ اگر پر بود، ربات است و رد می‌شود.
		$params = $req->get_json_params();
		$honeypot = sanitize_text_field( (string) ( $params['website_url'] ?? '' ) );
		if ( $honeypot !== '' ) {
			return new WP_REST_Response( [ 'ok' => false, 'error' => [ 'code' => 'spam_detected', 'details' => (object) [] ], 'message' => 'درخواست نامعتبر است.' ], 400 );
		}

		// ۲) Rate limit — حداکثر ۳ درخواست در ساعت بر اساس IP.
		$ip = sanitize_text_field( $_SERVER['REMOTE_ADDR'] ?? '' );
		$rl_key = 'stp_b2b_rl_' . md5( $ip );
		$rl_count = (int) get_transient( $rl_key );
		if ( $rl_count >= 3 ) {
			return new WP_REST_Response( [ 'ok' => false, 'error' => [ 'code' => 'rate_limited', 'details' => (object) [] ], 'message' => 'تعداد درخواست‌ها بیش از حد مجاز است. لطفاً spätere دوباره تلاش کنید.' ], 429 );
		}

		// ۳) Sanitize و Validation کامل.
		$center_name   = sanitize_text_field( (string) ( $params['center_name'] ?? '' ) );
		$manager_name  = sanitize_text_field( (string) ( $params['director_name'] ?? '' ) );
		$city          = sanitize_text_field( (string) ( $params['city'] ?? '' ) );
		$student_count = absint( $params['student_count'] ?? 0 );
		$phone         = sanitize_text_field( (string) ( $params['phone'] ?? '' ) );

		$errors = [];
		if ( mb_strlen( $center_name ) < 2 || mb_strlen( $center_name ) > 100 ) {
			$errors[] = 'نام مرکز باید بین ۲ تا ۱۰۰ کاراکتر باشد.';
		}
		if ( mb_strlen( $manager_name ) < 2 || mb_strlen( $manager_name ) > 100 ) {
			$errors[] = 'نام مدیر باید بین ۲ تا ۱۰۰ کاراکتر باشد.';
		}
		if ( mb_strlen( $city ) < 2 || mb_strlen( $city ) > 50 ) {
			$errors[] = 'شهر باید بین ۲ تا ۵۰ کاراکتر باشد.';
		}
		if ( $student_count < 1 || $student_count > 5000 ) {
			$errors[] = 'تعداد دانش‌آموز باید بین ۱ تا ۵۰۰۰ باشد.';
		}
		// فرمت موبایل ایران: 09xxxxxxxxx یا تلفن ثابت: 0xxxx-xxxxxxx
		if ( ! preg_match( '/^(09\d{9}|0\d{2,3}-?\d{6,8})$/', $phone ) ) {
			$errors[] = 'شماره تماس معتبر نیست (موبایل: 09xxxxxxxxx یا ثابت: 0xx-xxxxxxx).';
		}

		if ( ! empty( $errors ) ) {
			return self::fail( 'invalid_input', implode( ' ', $errors ) );
		}

		$now = current_time( 'mysql' );

		$ok = $wpdb->insert(
			$wpdb->prefix . 'stp_b2b_requests',
			[
				'center_name'   => $center_name,
				'manager_name'  => $manager_name,
				'city'          => $city,
				'student_count' => $student_count,
				'phone'         => $phone,
				'status'        => 'new',
				'notes'         => '',
				'ip_address'    => $ip,
				'created_at'    => $now,
				'updated_at'    => $now,
			],
			[ '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);

		if ( ! $ok ) {
			return self::fail( 'database_failure', 'ذخیره‌سازی درخواست ناموفق بود.' );
		}

		// ۴) افزایش شمارنده rate limit.
		set_transient( $rl_key, $rl_count + 1, HOUR_IN_SECONDS );

		// ۵) ارسال ایمیل به ادمین.
		$admin_email = get_option( 'admin_email' );
		if ( $admin_email ) {
			$subject = '[شجره طیبه] درخواست جدید خادم-مربی — ' . esc_html( $center_name );
			$body = "درخواست جدید برای طرح خادم-مربی ثبت شد:\n\n";
			$body .= "نام مرکز: $center_name\n";
			$body .= "نام مدیر: $manager_name\n";
			$body .= "شهر: $city\n";
			$body .= "تعداد دانش‌آموز: $student_count\n";
			$body .= "شماره تماس: $phone\n";
			$body .= "آدرس IP: $ip\n";
			$body .= "تاریخ: $now\n";
			@wp_mail( $admin_email, $subject, $body );
		}

		return self::ok( 'recorded', [ 'request_id' => (int) $wpdb->insert_id ], 'درخواست با موفقیت ثبت شد.' );
	}

	private static function ok( string $code, $data, string $msg = '' ): WP_REST_Response {
		$r = STP_API_Contract::success( $code, $data, $msg );
		$r->header( 'Cache-Control', 'no-store, private' );
		return $r;
	}

	private static function fail( string $code, string $msg = '' ): WP_REST_Response {
		$r = STP_API_Contract::error( $code, $msg );
		$r->header( 'Cache-Control', 'no-store, private' );
		return $r;
	}

	public static function get_me( WP_REST_Request $req ): WP_REST_Response {
		global $wpdb;
		$uid   = get_current_user_id();
		$trees = self::trees( $uid );
		if ( $trees === null ) return self::fail( 'database_failure' );
		$stars = self::stars( $uid );

		$pledges = self::active_pledges( $uid );
		$last_pledge = $pledges ? $pledges[0] : null;

		$done = (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}stp_user_reflections WHERE student_id = %d AND reflection_date = %s",
			$uid, wp_date( 'Y-m-d' ) ) );

		$since = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-29 days' )->format( 'Y-m-d' );
		$recent_reflections = [];
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT reflection_date, pledge_kept, good_deed, mistake FROM {$wpdb->prefix}stp_user_reflections
			 WHERE student_id = %d AND reflection_date >= %s ORDER BY reflection_date DESC", $uid, $since ) );
		foreach ( (array) $rows as $r ) {
			$recent_reflections[] = [
				'date'          => $r->reflection_date,
				'pledge_kept'   => $r->pledge_kept,
				'good_deed'     => $r->good_deed,
				'mistake'       => $r->mistake,
				'has_good_deed' => $r->good_deed !== '',
				'has_mistake'   => $r->mistake !== '',
			];
		}

		$u = wp_get_current_user();
		return self::ok( 'fetched', [
			'user'   => [
				'id'     => $uid,
				'name'   => get_user_meta( $uid, 'first_name', true ) ?: $u->display_name,
				'avatar' => get_user_meta( $uid, 'stp_avatar', true ) ?: '🦊',
			],
			'stats'  => [ 'trees' => count( $trees ), 'fruits_ripe' => array_sum( array_column( $trees, 'ripe' ) ), 'stars' => count( $stars ) ],
			'trees'  => $trees,
			'stars'  => $stars,
			'pledges'            => $pledges,
			'pledge'             => $last_pledge,
			'recent_reflections' => $recent_reflections,
			'reflection_today'   => [ 'done' => $done ],
			'privacy_messages'   => self::privacy_messages( $uid ),
			'sharing'            => [ 'reflections' => self::reflections_enabled() ],
		] );
	}

	/** فقط سه شاخص لازم برای نمودار رشد؛ ستون‌های متنی عمداً در SELECT حضور ندارند. */
	public static function get_habits( WP_REST_Request $req ): WP_REST_Response {
		global $wpdb;
		$student = absint( $req->get_param( 'student_id' ) ?: get_current_user_id() );
		$table = $wpdb->prefix . 'stp_user_reflections';
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT COUNT(DISTINCT reflection_date) AS reflection_days
			   FROM {$table} WHERE student_id=%d", $student
		) );
		if ( $wpdb->last_error ) return self::fail( 'database_failure' );

		$counts = $wpdb->get_row( $wpdb->prepare(
			"SELECT SUM(pledge_kept='yes') AS kept, COUNT(NULLIF(pledge_kept,'')) AS answered
			   FROM {$table} WHERE student_id=%d", $student
		) );
		$answered = (int) ( $counts->answered ?? 0 );
		$ratio = $answered > 0 ? round( (int) ( $counts->kept ?? 0 ) / $answered, 4 ) : 0.0;

		$dates = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT reflection_date FROM {$table} WHERE student_id=%d ORDER BY reflection_date DESC", $student
		) ) ?: [];
		$streak = 0;
		$today = wp_date( 'Y-m-d' );
		$yesterday = ( new DateTimeImmutable( $today ) )->modify( '-1 day' )->format( 'Y-m-d' );
		if ( ! empty( $dates ) && ( $dates[0] === $today || $dates[0] === $yesterday ) ) {
			$expected = new DateTimeImmutable( $dates[0] );
			foreach ( $dates as $date ) {
				if ( $date !== $expected->format( 'Y-m-d' ) ) break;
				$streak++;
				$expected = $expected->modify( '-1 day' );
			}
		}
		return self::ok( 'fetched', [
			'reflection_days'   => (int) ( $row->reflection_days ?? 0 ),
			'streak'            => $streak,
			'pledge_kept_ratio' => $ratio,
		] );
	}

	public static function save_pledge( WP_REST_Request $req ): WP_REST_Response {
		global $wpdb;
		$uid = get_current_user_id();
		$mid = (int) $req->get_param( 'martyr_id' );
		$txt = trim( mb_substr( sanitize_textarea_field( (string) $req->get_param( 'text' ) ), 0, 280 ) );
		$src  = substr( sanitize_key( (string) $req->get_param( 'source_game' ) ), 0, 50 );
		$type = sanitize_key( (string) $req->get_param( 'pledge_type' ) );
		if ( ! in_array( $type, self::PLEDGE_TYPES, true ) ) $type = 'other';

		if ( $txt === '' ) return self::fail( 'invalid_input', 'متن پیمان خالی است.' );
		if ( ! in_array( $mid, self::martyr_ids( $uid ), true ) || get_post_status( $mid ) !== 'publish' ) {
			return self::fail( 'forbidden', 'این ستاره برای تو فعال نیست.' );
		}
		$now = current_time( 'mysql' );
		$wpdb->query( $wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->prefix}stp_user_martyrs (student_id, martyr_id, created_at) VALUES (%d, %d, %s)", $uid, $mid, $now ) );
		$ok = $wpdb->insert( $wpdb->prefix . 'stp_user_pledges', [
			'student_id' => $uid, 'martyr_id' => $mid, 'pledge_text' => $txt, 'pledge_type' => $type,
			'source_game' => $src, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now ] );
		if ( ! $ok ) return self::fail( 'database_failure' );
		$new_id = (int) $wpdb->insert_id;
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->prefix}stp_user_pledges SET is_active = 0, updated_at = %s
			 WHERE student_id = %d AND martyr_id = %d AND is_active = 1 AND id <> %d",
			$now, $uid, $mid, $new_id ) );
		return self::ok( 'recorded', [ 'pledge_id' => $new_id ], 'پیمانت ثبت شد؛ رفیقت کنارته.' );
	}

	/** همه‌ی پیمان‌های فعال: برای هر شهید، آخرین پیمانِ فعال. */
	private static function active_pledges( int $sid ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, martyr_id, pledge_text, pledge_type, source_game, created_at FROM {$wpdb->prefix}stp_user_pledges
			 WHERE student_id = %d AND is_active = 1 ORDER BY id DESC", $sid ), ARRAY_A );
		$out = []; $seen = [];
		foreach ( (array) $rows as $r ) {
			$mid = (int) $r['martyr_id'];
			if ( isset( $seen[ $mid ] ) ) continue;
			$seen[ $mid ] = true;
			$out[] = [ 'id' => (int) $r['id'], 'martyr_id' => $mid, 'text' => $r['pledge_text'], 'pledge_type' => $r['pledge_type'],
				'source_game' => $r['source_game'], 'created_at' => STP_API_Contract::iso( $r['created_at'] ) ];
		}
		return $out;
	}

	/** مرورهای ۳۰ روز اخیرِ «خود» دانش‌آموز، با متن. */
	private static function recent_reflections( int $uid, int $days = 30 ): array {
		global $wpdb;
		$since = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' );
		$rows  = $wpdb->get_results( $wpdb->prepare(
			"SELECT reflection_date, pledge_kept, good_deed, mistake FROM {$wpdb->prefix}stp_user_reflections
			 WHERE student_id = %d AND reflection_date >= %s ORDER BY reflection_date DESC", $uid, $since ) );
		$out = [];
		foreach ( (array) $rows as $r ) {
			$out[] = [
				'date'          => $r->reflection_date,
				'pledge_kept'   => $r->pledge_kept,
				'has_good_deed' => $r->good_deed !== '',
				'has_mistake'   => $r->mistake !== '',
				'good_deed'     => $r->good_deed,
				'mistake'       => $r->mistake,
			];
		}
		return $out;
	}

	public static function summary_enabled(): bool {
		$on = defined( 'STP_GARDEN_HABIT_SUMMARY' ) ? (bool) STP_GARDEN_HABIT_SUMMARY : false;
		return (bool) apply_filters( 'stp_garden_habit_summary_enabled', $on );
	}

	public static function reflections_enabled(): bool {
		$on = defined( 'STP_GARDEN_REFLECTIONS_ENDPOINT' ) ? (bool) STP_GARDEN_REFLECTIONS_ENDPOINT : false;
		return (bool) apply_filters( 'stp_garden_reflections_endpoint_enabled', $on );
	}


	public static function can_view_summary( WP_REST_Request $req ): bool {
		if ( ! is_user_logged_in() ) return false;
		$user  = wp_get_current_user();
		$roles = (array) $user->roles;
		if ( ! array_intersect( [ 'stp_parent', 'stp_coach', 'stp_admin', 'administrator' ], $roles ) ) return false;
		$viewer  = (int) $user->ID;
		$student = absint( $req->get_param( 'id' ) ?: $viewer );
		if ( in_array( 'administrator', $roles, true ) ) return true;
		return class_exists( 'STP_Authorization' ) && STP_Authorization::can_view_student( $viewer, $student );
	}

	public static function summary_view_level( int $viewer_id, int $student_id ): string {
		global $wpdb;
		if ( $viewer_id < 1 || $student_id < 1 ) return '';
		if ( $viewer_id === $student_id ) return 'self';
		if ( ! STP_Authorization::can_view_student( $viewer_id, $student_id ) ) return '';
		if ( STP_Authorization::is_manager( $viewer_id ) ) return 'admin';
		if ( user_can( $viewer_id, 'stp_view_all_attempts' ) && (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_enrollments WHERE student_id = %d AND coach_id = %d AND status = 'active'", $student_id, $viewer_id ) ) ) {
			return 'coach';
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}stp_relationships WHERE parent_id = %d AND student_id = %d AND status = 'active'", $viewer_id, $student_id ) ) ) {
			return 'parent';
		}
		return '';
	}


	public static function get_habit_summary( WP_REST_Request $req ): WP_REST_Response {
		global $wpdb;
		$sid  = (int) $req['id'];
		$level = self::summary_view_level( get_current_user_id(), $sid );
		$p    = $wpdb->prefix;
		$days = 30;
		$today = new DateTimeImmutable( 'now', wp_timezone() );
		$since = $today->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' );

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT reflection_date, pledge_kept FROM {$p}stp_user_reflections
			 WHERE student_id = %d AND reflection_date >= %s ORDER BY reflection_date DESC", $sid, $since ) );
		if ( $wpdb->last_error ) return self::fail( 'database_failure' );

		$dates = []; $kept = [ 'yes' => 0, 'some' => 0, 'no' => 0, 'unanswered' => 0 ];
		foreach ( (array) $rows as $r ) {
			$dates[ $r->reflection_date ] = true;
			$v = (string) $r->pledge_kept;
			if ( $v === '' )         $kept['unanswered']++;
			elseif ( $v === 'yes' )  $kept['yes']++;
			elseif ( $v === 'some' ) $kept['some']++;
			elseif ( $v === 'no' )   $kept['no']++;
			else                     $kept['unanswered']++;
		}
		$d = $today;
		if ( ! isset( $dates[ $d->format( 'Y-m-d' ) ] ) ) $d = $d->modify( '-1 day' );
		$streak = 0;
		while ( isset( $dates[ $d->format( 'Y-m-d' ) ] ) ) { $streak++; $d = $d->modify( '-1 day' ); }

		$pledges = self::active_pledges( $sid );

		$growth = [ 'real_growth_confirmed' => 0, 'parent_growth_observed' => 0 ];
		$g = $wpdb->get_results( $wpdb->prepare(
			"SELECT event_type, COUNT(*) AS c FROM {$p}stp_report_events
			 WHERE student_id = %d AND event_type IN ('real_growth_confirmed','parent_growth_observed') AND created_at >= %s
			 GROUP BY event_type", $sid, $since . ' 00:00:00' ) );
		if ( $wpdb->last_error ) {
			error_log( '[stp-garden] observer_confirmed query failed: ' . $wpdb->last_error );
			$g = [];
		}
		foreach ( (array) $g as $row ) $growth[ $row->event_type ] = (int) $row->c;

		$answered = $kept['yes'] + $kept['some'] + $kept['no'];
		return self::ok( 'fetched', [
			'student_id'        => $sid,
			'view_level'        => $level,
			'window_days'       => $days,
			'reflection_days'   => count( $dates ),
			'streak_days'       => $streak,
			'last_reflection'   => $rows ? $rows[0]->reflection_date : null,
			'pledges'           => array_map( static function ( $x ) {
				return [ 'martyr_id' => $x['martyr_id'], 'type' => $x['pledge_type'], 'text' => $x['text'],
						 'source_game' => $x['source_game'], 'since' => $x['created_at'] ];
			}, $pledges ),
			'pledge'            => $pledges ? [ 'type' => $pledges[0]['pledge_type'], 'since' => $pledges[0]['created_at'] ] : null,
			'pledge_kept'       => $kept + [ 'answered' => $answered ],
			'observer_confirmed' => $growth,
		] );
	}

	public static function get_reflections( WP_REST_Request $req ): WP_REST_Response {
		global $wpdb;
		$sid   = (int) $req['id'];
		$level = self::summary_view_level( get_current_user_id(), $sid );
		if ( $level === '' ) return self::fail( 'forbidden' );
		$p    = $wpdb->prefix;
		$from = self::valid_date( $req->get_param( 'from' ) );
		$to   = self::valid_date( $req->get_param( 'to' ) );
		if ( $from === '' ) $from = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-29 days' )->format( 'Y-m-d' );
		if ( $to === '' )   $to   = wp_date( 'Y-m-d' );
		if ( $from > $to ) { $t = $from; $from = $to; $to = $t; }
		$days = ( new DateTimeImmutable( $from ) )->diff( new DateTimeImmutable( $to ) )->days + 1;
		if ( $days > 90 ) return self::fail( 'invalid_input', 'بازهٔ زمانی بیش از ۹۰ روز.' );

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT reflection_date, pledge_kept, good_deed, mistake FROM {$p}stp_user_reflections
			 WHERE student_id = %d AND reflection_date BETWEEN %s AND %s ORDER BY reflection_date DESC LIMIT 100", $sid, $from, $to ) );
		if ( $wpdb->last_error ) return self::fail( 'database_failure' );

		$items = [];
		foreach ( (array) $rows as $r ) {
			$items[] = [
				'date'         => $r->reflection_date,
				'pledge_kept'  => $r->pledge_kept,
				'has_good_deed' => $r->good_deed !== '',
				'has_mistake'  => $r->mistake !== '',
			];
		}
		return self::ok( 'fetched', [ 'student_id' => $sid, 'view_level' => $level, 'from' => $from, 'to' => $to, 'items' => $items ] );
	}

	private static function privacy_messages( int $uid ): array {
		$out = [];
		if ( self::reflections_enabled() ) {
			$ids = self::martyr_ids( $uid );
			$mid = $ids[0] ?? 0;
			$p = $mid ? trim( (string) get_post_meta( $mid, 'stp_privacy_line_parent', true ) ) : '';
			$c = $mid ? trim( (string) get_post_meta( $mid, 'stp_privacy_line_coach', true ) ) : '';
			$out['parent'] = $p !== '' ? $p : self::DEFAULT_PRIVACY_PARENT;
			$out['coach']  = $c !== '' ? $c : self::DEFAULT_PRIVACY_COACH;
		} elseif ( self::summary_enabled() ) {
			$out['summary'] = self::SUMMARY_ONLY_LINE;
		}
		return $out;
	}

	private static function valid_date( $d ): string {
		$d = is_string( $d ) ? trim( $d ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) return '';
		return $d;
	}


	public static function save_reflection( WP_REST_Request $req ): WP_REST_Response {
		global $wpdb;
		$uid  = get_current_user_id();
		$good = trim( mb_substr( sanitize_textarea_field( (string) $req->get_param( 'good_deed' ) ), 0, 500 ) );
		$bad  = trim( mb_substr( sanitize_textarea_field( (string) $req->get_param( 'mistake' ) ), 0, 500 ) );
		$pledge_kept = sanitize_key( (string) $req->get_param( 'pledge_kept' ) );
		if ( $pledge_kept !== '' && ! in_array( $pledge_kept, [ 'yes', 'some', 'no' ], true ) ) return self::fail( 'invalid_input', 'پاسخ پیمان معتبر نیست.' );
		$now  = current_time( 'mysql' );

		$pledge = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, martyr_id FROM {$wpdb->prefix}stp_user_pledges WHERE student_id = %d AND is_active = 1 ORDER BY id DESC LIMIT 1", $uid ) );
		$ids = self::martyr_ids( $uid );
		$mid = $pledge ? (int) $pledge->martyr_id : ( $ids[0] ?? 0 );

		// یک رکورد در روز؛ ثبت دوباره‌ی همان روز، مقدار قبلی را به‌روز می‌کند.
		$res = $wpdb->query( $wpdb->prepare(
			"INSERT INTO {$wpdb->prefix}stp_user_reflections
			 (student_id, martyr_id, pledge_id, reflection_date, good_deed, mistake, pledge_kept, created_at, updated_at)
			 VALUES (%d, %d, %d, %s, %s, %s, %s, %s, %s)
			 ON DUPLICATE KEY UPDATE martyr_id = VALUES(martyr_id), pledge_id = VALUES(pledge_id),
			   good_deed = VALUES(good_deed), mistake = VALUES(mistake), pledge_kept = VALUES(pledge_kept), updated_at = VALUES(updated_at)",
			$uid, $mid, $pledge ? (int) $pledge->id : 0, wp_date( 'Y-m-d' ), $good, $bad, $pledge_kept, $now, $now ) );
		if ( $res === false ) return self::fail( 'database_failure' );

		$name = $mid ? get_the_title( $mid ) : '';
		if ( $pledge ) {
		    if ( $pledge_kept === 'yes' ) {
		        $line = "رفیقت $name می‌گوید: آفرین که به قولت عمل کردی! من هم به داشتن رفیقی مثل تو افتخار می‌کنم.";
		    } elseif ( $pledge_kept === 'some' ) {
		        $line = "رفیقت $name می‌گوید: همین که تلاش کردی ارزش داره؛ فردا یه قدم دیگه با هم برمی‌داریم.";
		    } elseif ( $pledge_kept === 'no' ) {
		        $line = "رفیقت $name می‌گوید: اشکالی نداره؛ فردا دوباره شروع می‌کنیم. من کنارتم.";
		    }
		} elseif ( $good !== '' ) {
		    $line = (string) get_post_meta( $mid, 'stp_friend_line', true );
		} else {
		    $line = "رفیقت $name می‌گوید: هر وقت آماده بودی، یه پیمان کوچیک می‌بندیم؛ من کنارتم.";
		}
		if ( $line === '' ) $line = "رفیقت $name می‌گوید: مرور امروزت رو دیدم؛ فردا هم کنارتم.";

		
		return self::ok( 'recorded', [

			'message' => 'آفرین! مرور کردن، اولین قدم برای بزرگ شدن است',
			'friend'  => [ 'martyr_id' => $mid, 'name' => $name, 'line' => $line, 'has_pledge' => (bool) $pledge ],
		], 'مرور امروزت ثبت شد.' );
	}
}
