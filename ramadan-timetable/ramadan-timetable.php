<?php
/**
 * Plugin Name:       Ramadan Timetable for US Cities
 * Description:       Ramadan timetable for any US city, with search, masjid details and one-page printing. Shortcode: [ramadan_timetable]
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * License:           GPL-2.0-or-later
 * Text Domain:       ramadan-timetable
 */

declare(strict_types=1);

namespace RamadanTimetable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '1.0.0';
const OPTION  = 'ramadan_timetable';
const METHODS = array(
	'karachi'      => '18° / 18° (Karachi)',
	'moonsighting' => 'Moonsighting Committee (18°, seasonal)',
	'isna'         => '15° / 15° (ISNA)',
);
const MADHABS = array(
	'hanafi' => 'Hanafi',
	'shafi'  => 'Shafi, Maliki, Hanbali',
);

function defaults(): array {
	return array(
		'start'       => '2027-02-08',
		'method'      => 'karachi',
		'madhab'      => 'hanafi',
		'reviewed'    => false,
		'credit_name' => '',
		'credit_url'  => '',
	);
}

function settings(): array {
	$saved = get_option( OPTION, array() );
	return array_merge( defaults(), is_array( $saved ) ? $saved : array() );
}

function sanitize_settings( mixed $input ): array {
	$input = is_array( $input ) ? $input : array();
	$out   = defaults();

	$start = sanitize_text_field( (string) ( $input['start'] ?? '' ) );
	$date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $start );
	if ( $date && $date->format( 'Y-m-d' ) === $start ) {
		$out['start'] = $start;
	} else {
		$out['start'] = settings()['start'];
		add_settings_error( OPTION, 'start', __( 'The start date was not valid, so the old date was kept.', 'ramadan-timetable' ) );
	}

	if ( isset( METHODS[ $input['method'] ?? '' ] ) ) {
		$out['method'] = $input['method'];
	}
	if ( isset( MADHABS[ $input['madhab'] ?? '' ] ) ) {
		$out['madhab'] = $input['madhab'];
	}
	$out['reviewed']    = ! empty( $input['reviewed'] );
	$out['credit_name'] = sanitize_text_field( (string) ( $input['credit_name'] ?? '' ) );
	$out['credit_url']  = esc_url_raw( (string) ( $input['credit_url'] ?? '' ), array( 'https', 'http' ) );

	return $out;
}

add_action(
	'admin_init',
	static function (): void {
		register_setting(
			OPTION,
			OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => __NAMESPACE__ . '\\sanitize_settings',
				'default'           => defaults(),
			)
		);
	}
);

add_action(
	'admin_menu',
	static function (): void {
		add_options_page(
			__( 'Ramadan Timetable', 'ramadan-timetable' ),
			__( 'Ramadan Timetable', 'ramadan-timetable' ),
			'manage_options',
			'ramadan-timetable',
			__NAMESPACE__ . '\\render_settings'
		);
	}
);

function render_options( array $options, string $current ): void {
	foreach ( $options as $value => $label ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
	}
}

function render_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = settings();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Ramadan Timetable', 'ramadan-timetable' ); ?></h1>
		<p><?php esc_html_e( 'Add this shortcode to a page:', 'ramadan-timetable' ); ?> <code>[ramadan_timetable]</code>
		<?php esc_html_e( 'To open with one city:', 'ramadan-timetable' ); ?> <code>[ramadan_timetable city="houston-tx"]</code></p>
		<form method="post" action="options.php">
			<?php settings_fields( OPTION ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="rt-start"><?php esc_html_e( 'Expected first day of Ramadan', 'ramadan-timetable' ); ?></label></th>
					<td><input type="date" id="rt-start" name="<?php echo esc_attr( OPTION ); ?>[start]" value="<?php echo esc_attr( $s['start'] ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="rt-method"><?php esc_html_e( 'Default Fajr and Isha method', 'ramadan-timetable' ); ?></label></th>
					<td><select id="rt-method" name="<?php echo esc_attr( OPTION ); ?>[method]"><?php render_options( METHODS, $s['method'] ); ?></select></td>
				</tr>
				<tr>
					<th scope="row"><label for="rt-madhab"><?php esc_html_e( 'Default Asr', 'ramadan-timetable' ); ?></label></th>
					<td><select id="rt-madhab" name="<?php echo esc_attr( OPTION ); ?>[madhab]"><?php render_options( MADHABS, $s['madhab'] ); ?></select></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Scholar review', 'ramadan-timetable' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( OPTION ); ?>[reviewed]" value="1" <?php checked( $s['reviewed'] ); ?>>
						<?php esc_html_e( 'A mufti has reviewed the methods and times. (Until this is ticked, visitors see a "test version" warning.)', 'ramadan-timetable' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="rt-credit-name"><?php esc_html_e( 'Credit name', 'ramadan-timetable' ); ?></label></th>
					<td><input type="text" class="regular-text" id="rt-credit-name" name="<?php echo esc_attr( OPTION ); ?>[credit_name]" value="<?php echo esc_attr( $s['credit_name'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="rt-credit-url"><?php esc_html_e( 'Credit link', 'ramadan-timetable' ); ?></label></th>
					<td><input type="url" class="regular-text" id="rt-credit-url" name="<?php echo esc_attr( OPTION ); ?>[credit_url]" value="<?php echo esc_attr( $s['credit_url'] ); ?>"></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( array $links ): array {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'options-general.php?page=ramadan-timetable' ) ), esc_html__( 'Settings', 'ramadan-timetable' ) ) );
		return $links;
	}
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$base = plugin_dir_url( __FILE__ ) . 'assets/';
		wp_register_style( 'ramadan-timetable', $base . 'timetable.css', array(), VERSION );
		wp_register_script( 'adhan', $base . 'adhan.umd.min.js', array(), '4.4.6', true );
		wp_register_script( 'ramadan-timetable', $base . 'timetable.js', array( 'adhan' ), VERSION, true );
	}
);

function shortcode( array|string $atts ): string {
	$s    = settings();
	$atts = shortcode_atts(
		array(
			'city'   => '',
			'method' => $s['method'],
			'madhab' => $s['madhab'],
		),
		is_array( $atts ) ? $atts : array(),
		'ramadan_timetable'
	);

	$method = isset( METHODS[ $atts['method'] ] ) ? $atts['method'] : $s['method'];
	$madhab = isset( MADHABS[ $atts['madhab'] ] ) ? $atts['madhab'] : $s['madhab'];
	$id     = wp_unique_id( 'rt-' );

	wp_enqueue_style( 'ramadan-timetable' );
	wp_enqueue_script( 'ramadan-timetable' );

	$cities = add_query_arg( 'ver', VERSION, plugin_dir_url( __FILE__ ) . 'assets/us-cities.json' );

	ob_start();
	?>
	<div class="rt-app" data-cities="<?php echo esc_url( $cities ); ?>" data-city="<?php echo esc_attr( sanitize_title( $atts['city'] ) ); ?>" data-start="<?php echo esc_attr( $s['start'] ); ?>">
		<div class="rt-controls">
			<div class="rt-field rt-field--city">
				<label for="<?php echo esc_attr( $id ); ?>-city"><?php esc_html_e( 'Your city', 'ramadan-timetable' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $id ); ?>-city" class="rt-city" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="<?php echo esc_attr( $id ); ?>-list" autocomplete="off" spellcheck="false" placeholder="<?php esc_attr_e( 'For example: Houston', 'ramadan-timetable' ); ?>">
				<ul id="<?php echo esc_attr( $id ); ?>-list" class="rt-list" role="listbox" aria-label="<?php esc_attr_e( 'Cities', 'ramadan-timetable' ); ?>" hidden></ul>
			</div>
			<div class="rt-field">
				<label for="<?php echo esc_attr( $id ); ?>-start"><?php esc_html_e( 'First fast', 'ramadan-timetable' ); ?></label>
				<select id="<?php echo esc_attr( $id ); ?>-start" class="rt-start"></select>
			</div>
			<div class="rt-field">
				<label for="<?php echo esc_attr( $id ); ?>-method"><?php esc_html_e( 'Fajr and Isha method', 'ramadan-timetable' ); ?></label>
				<select id="<?php echo esc_attr( $id ); ?>-method" class="rt-method"><?php render_options( METHODS, $method ); ?></select>
			</div>
			<div class="rt-field">
				<label for="<?php echo esc_attr( $id ); ?>-madhab"><?php esc_html_e( 'Asr', 'ramadan-timetable' ); ?></label>
				<select id="<?php echo esc_attr( $id ); ?>-madhab" class="rt-madhab"><?php render_options( MADHABS, $madhab ); ?></select>
			</div>
		</div>

		<details class="rt-masjid">
			<summary><?php esc_html_e( 'For masjids: add your name, logo and program', 'ramadan-timetable' ); ?></summary>
			<div class="rt-controls">
				<div class="rt-field">
					<label for="<?php echo esc_attr( $id ); ?>-name"><?php esc_html_e( 'Masjid name', 'ramadan-timetable' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id ); ?>-name" class="rt-name" maxlength="80">
				</div>
				<div class="rt-field">
					<label for="<?php echo esc_attr( $id ); ?>-logo"><?php esc_html_e( 'Logo', 'ramadan-timetable' ); ?></label>
					<input type="file" id="<?php echo esc_attr( $id ); ?>-logo" class="rt-logo" accept="image/png,image/jpeg,image/webp">
				</div>
				<div class="rt-field rt-field--wide">
					<label for="<?php echo esc_attr( $id ); ?>-notes"><?php esc_html_e( 'Iqamah times, Taraweeh, iftar and contact (up to 4 lines)', 'ramadan-timetable' ); ?></label>
					<textarea id="<?php echo esc_attr( $id ); ?>-notes" class="rt-notes" rows="3" maxlength="320"></textarea>
				</div>
			</div>
			<p class="rt-small"><?php esc_html_e( 'These details stay in your browser. They are not sent or saved.', 'ramadan-timetable' ); ?></p>
		</details>

		<p class="rt-status" role="status" aria-live="polite"></p>

		<div class="rt-sheet" hidden>
			<?php if ( ! $s['reviewed'] ) : ?>
				<p class="rt-warning"><strong><?php esc_html_e( 'Test version.', 'ramadan-timetable' ); ?></strong> <?php esc_html_e( 'A scholar has not reviewed these times yet. Do not use them for fasting or prayer.', 'ramadan-timetable' ); ?></p>
			<?php endif; ?>
			<div class="rt-head">
				<img class="rt-sheet-logo" alt="" hidden>
				<div>
					<p class="rt-sheet-name" hidden></p>
					<h2 class="rt-title"></h2>
					<p class="rt-sub"></p>
				</div>
			</div>
			<div class="rt-scroll" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Ramadan timetable', 'ramadan-timetable' ); ?>">
				<table class="rt-table">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Day', 'ramadan-timetable' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Date', 'ramadan-timetable' ); ?></th>
						<th scope="col" class="rt-key"><?php esc_html_e( 'Suhoor ends / Fajr', 'ramadan-timetable' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Sunrise', 'ramadan-timetable' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Dhuhr', 'ramadan-timetable' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Asr', 'ramadan-timetable' ); ?></th>
						<th scope="col" class="rt-key"><?php esc_html_e( 'Iftar / Maghrib', 'ramadan-timetable' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Isha', 'ramadan-timetable' ); ?></th>
					</tr></thead>
					<tbody></tbody>
				</table>
			</div>
			<p class="rt-sheet-notes" hidden></p>
			<p class="rt-small"><?php esc_html_e( 'Calculated times for the city center. Stop eating a few minutes before Fajr, and pray Fajr a few minutes after it. The first day and day 30 depend on moon sighting. Follow your local masjid\'s timetable if it is different.', 'ramadan-timetable' ); ?></p>
			<p class="rt-small rt-credit">
				<?php if ( '' !== $s['credit_name'] ) : ?>
					<?php esc_html_e( 'Free tool by', 'ramadan-timetable' ); ?>
					<?php if ( '' !== $s['credit_url'] ) : ?>
						<a href="<?php echo esc_url( $s['credit_url'] ); ?>"><?php echo esc_html( $s['credit_name'] ); ?></a>.
					<?php else : ?>
						<?php echo esc_html( $s['credit_name'] ); ?>.
					<?php endif; ?>
				<?php endif; ?>
				<?php esc_html_e( 'City data:', 'ramadan-timetable' ); ?> <a href="https://www.geonames.org/" rel="nofollow noopener">GeoNames</a> (CC BY 4.0).
			</p>
		</div>

		<div class="rt-actions" hidden>
			<button type="button" class="rt-print"><?php esc_html_e( 'Print or save as PDF', 'ramadan-timetable' ); ?></button>
			<button type="button" class="rt-copy"><?php esc_html_e( 'Copy link to this city', 'ramadan-timetable' ); ?></button>
		</div>
		<noscript><p><?php esc_html_e( 'Please turn on JavaScript to see the timetable.', 'ramadan-timetable' ); ?></p></noscript>
	</div>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'ramadan_timetable', __NAMESPACE__ . '\\shortcode' );
