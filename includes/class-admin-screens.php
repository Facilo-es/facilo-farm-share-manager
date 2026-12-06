<?php
/**
 * What each admin screen shows.
 *
 * @package BoxDay
 */

namespace BoxDay;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Screens read only which season, week or member to show.

/**
 * Renders the screens.
 */
class Admin_Screens {

	/**
	 * Freemius's hosted checkout for BoxDay Pro. A plain link: Free calls nothing outside the site.
	 */
	const PRO_URL = 'https://checkout.freemius.com/plugin/44230/plan/77947/?currency=auto';

	/**
	 * A link to one of our screens.
	 *
	 * @param string $page Slug.
	 * @param array  $args Arguments.
	 * @return string
	 */
	private static function url( $page, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Today: what needs doing next. The one warm screen in the admin.
	 */
	public static function today() {
		$season = Admin::current_season();
		$farm   = Format::farm();
		echo '<div class="wrap bd-wrap bd-today"><h1>' . esc_html( sprintf( /* translators: %s: farm. */ __( 'Today at %s', 'facilo-farm-share-manager' ), $farm ) ) . '</h1>';
		if ( ! $season ) {
			echo '<p>' . esc_html__( 'No season yet. Plan your first one and start taking sign-ups.', 'facilo-farm-share-manager' ) . '</p><p class="bd-acts">';
			echo '<a class="button button-primary button-hero" href="' . esc_url( Admin_Setup::url( (int) Admin_Setup::state()['step'] ? (int) Admin_Setup::state()['step'] : 1 ) ) . '">' . esc_html__( 'Plan a season', 'facilo-farm-share-manager' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( Admin::action_url( 'sample_load' ) ) . '">' . esc_html__( 'Look around with a sample farm first', 'facilo-farm-share-manager' ) . '</a></p></div>';
			return;
		}
		$id      = (int) $season['id'];
		$signup  = Db::t( 'signup' );
		$filled  = (int) Db::value( "SELECT COUNT(*) FROM {$signup} s JOIN " . Db::t( 'share' ) . " sh ON sh.id = s.share_id WHERE s.season_id = %d AND s.status = 'active' AND sh.kind = 'main'", array( $id ) );
		$cap     = 0;
		$limited = true;
		foreach ( Seasons::sites( $id ) as $site ) {
			if ( null === $site['capacity'] ) {
				$limited = false;
			}
			$cap += (int) $site['capacity'];
		}
		$soon   = Seasons::next_pickup( $id );
		$week   = $soon ? $soon['week'] : null;
		$next   = $soon ? $soon['date'] : '';
		$plan   = Seasons::next_to_plan( $id );
		$checks = (int) Db::value( "SELECT COUNT(*) FROM {$signup} WHERE season_id = %d AND status = 'active' AND pay_state = 'unpaid'", array( $id ) );
		$over   = (int) Db::value( "SELECT COUNT(*) FROM {$signup} WHERE season_id = %d AND status = 'active' AND pay_state = 'overdue'", array( $id ) );
		$extra  = (int) Db::value( "SELECT COUNT(*) FROM {$signup} WHERE season_id = %d AND status = 'active' AND over_capacity = 1", array( $id ) );
		$cards  = array(
			array( $limited ? $filled . ' / ' . $cap : (string) $filled, $limited ? sprintf( /* translators: 1: filled, 2: capacity. */ __( '%1$d of %2$d places filled', 'facilo-farm-share-manager' ), $filled, $cap ) : __( 'members', 'facilo-farm-share-manager' ) ),
			array( $next ? Format::date( $next, 'M j' ) : '–', $next ? sprintf( /* translators: %s: date. */ __( 'Next pickup: %s', 'facilo-farm-share-manager' ), Format::date( $next ) ) : __( 'No pickups left', 'facilo-farm-share-manager' ) ),
			array( (string) $checks, sprintf( /* translators: %d: checks. */ __( 'Money waiting: %d checks', 'facilo-farm-share-manager' ), $checks ) ),
			array( (string) $over, sprintf( /* translators: %d: overdue. */ __( 'Overdue: %d', 'facilo-farm-share-manager' ), $over ) ),
		);
		echo '<p>' . esc_html( $season['name'] ) . '</p><div class="bd-cards">';
		foreach ( $cards as $card ) {
			echo '<div class="bd-card"><b>' . esc_html( $card[0] ) . '</b><span>' . esc_html( $card[1] ) . '</span></div>';
		}
		echo '</div><ul class="bd-prompts">';
		if ( $plan ) {
			$days = array_map( 'intval', array_column( Seasons::sites( $id ), 'weekday' ) );
			$date = Calendar::pickup_date( $plan['start_date'], $days ? min( $days ) : 1 );
			echo '<li><a href="' . esc_url( self::url( 'boxday-planner', array( 'week' => $plan['id'] ) ) ) . '">' . esc_html( sprintf( /* translators: %s: date. */ __( 'Publish the box for %s', 'facilo-farm-share-manager' ), Format::date( $date ) ) ) . '</a></li>';
		}
		if ( $week ) {
			echo '<li><a href="' . esc_url( self::url( 'boxday-sheets', array( 'week' => $week['id'] ) ) ) . '">' . esc_html( sprintf( /* translators: %s: date. */ __( 'Print harvest totals for %s', 'facilo-farm-share-manager' ), Format::date( $next ) ) ) . '</a></li>';
			echo '<li><a href="' . esc_url( self::url( 'boxday-sheets', array( 'week' => $week['id'] ) ) ) . '">' . esc_html__( 'Print pickup sheets', 'facilo-farm-share-manager' ) . '</a></li>';
		}
		if ( $extra ) {
			echo '<li><a href="' . esc_url( self::url( 'boxday-members' ) ) . '">' . esc_html( sprintf( /* translators: 1: site, 2: boxes. */ __( '%1$s is %2$d over capacity', 'facilo-farm-share-manager' ), $season['name'], $extra ) ) . '</a></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Seasons: the list, or one season's form.
	 */
	public static function seasons() {
		if ( isset( $_GET['edit'] ) ) {
			self::season_form();
			return;
		}
		echo '<div class="wrap bd-wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Seasons', 'facilo-farm-share-manager' ) . '</h1> <a class="page-title-action" href="' . esc_url( self::url( 'boxday-seasons', array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'Plan a season', 'facilo-farm-share-manager' ) . '</a>';
		echo '<table class="widefat striped" style="margin-top:12px"><thead><tr><th>' . esc_html__( 'Season', 'facilo-farm-share-manager' ) . '</th><th>' . esc_html__( 'First pickup week', 'facilo-farm-share-manager' ) . '</th><th>' . esc_html__( 'Weeks', 'facilo-farm-share-manager' ) . '</th><th>' . esc_html__( 'State', 'facilo-farm-share-manager' ) . '</th><th></th></tr></thead><tbody>';
		$names = array(
			'draft'    => __( 'Draft', 'facilo-farm-share-manager' ),
			'upcoming' => __( 'Open soon', 'facilo-farm-share-manager' ),
			'open'     => __( 'Open', 'facilo-farm-share-manager' ),
			'running'  => __( 'Running', 'facilo-farm-share-manager' ),
			'finished' => __( 'Finished', 'facilo-farm-share-manager' ),
		);
		foreach ( Seasons::all() as $season ) {
			$state = Seasons::state( $season );
			echo '<tr><td><a href="' . esc_url( self::url( 'boxday-seasons', array( 'edit' => $season['id'] ) ) ) . '"><b>' . esc_html( $season['name'] ) . '</b></a></td><td>' . esc_html( Format::date( $season['first_week'], 'F j, Y' ) ) . '</td><td>' . (int) $season['weeks'] . '</td><td>' . esc_html( $names[ $state ] ) . '</td>';
			echo '<td><a href="' . esc_url( Admin::action_url( 'season_copy', array( 'season' => $season['id'] ) ) ) . '">' . esc_html__( 'Copy season', 'facilo-farm-share-manager' ) . '</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * One labelled field.
	 *
	 * @param string $label Label.
	 * @param string $name  Field name.
	 * @param string $value Value.
	 * @param string $type  Input type.
	 */
	private static function field( $label, $name, $value, $type = 'text' ) {
		$step = 'number' === $type ? ' step="any" min="0"' : '';
		echo '<label>' . esc_html( $label ) . '<input type="' . esc_attr( $type ) . '"' . $step . ' name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $step is a fixed string.
	}

	/**
	 * A tick field.
	 *
	 * @param string $label Label.
	 * @param string $name  Field name.
	 * @param mixed  $value Value.
	 */
	private static function tick( $label, $name, $value ) {
		echo '<label><span><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( (bool) $value, true, false ) . '> ' . esc_html( $label ) . '</span></label>';
	}

	/**
	 * A select field.
	 *
	 * @param string $label   Label.
	 * @param string $name    Field name.
	 * @param string $value   Value.
	 * @param array  $options Value to label.
	 */
	private static function select( $label, $name, $value, $options ) {
		echo '<label>' . esc_html( $label ) . '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $key => $text ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></label>';
	}

	/**
	 * The season form.
	 */
	private static function season_form() {
		$id  = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$s   = $id ? Seasons::get( $id ) : null;
		$d   = $s ? $s : array(
			'id'               => 0,
			'name'             => '',
			'status'           => 'draft',
			'first_week'       => '',
			'weeks'            => 22,
			'signup_open'      => '',
			'signup_close'     => '',
			'cutoff_days'      => 2,
			'cutoff_time'      => '20:00:00',
			'skip_rule'        => 'skip',
			'donation_partner' => '',
			'max_skips'        => 2,
			'makeup_weeks'     => 0,
			'swaps_on'         => 1,
			'swap_limit'       => 2,
			'site_change'      => 'both',
			'late_join'        => 1,
			'prorate'          => 1,
			'plan_mode'        => 'full',
			'deposit_type'     => 'amount',
			'deposit_value'    => 0,
			'plan_dates'       => '[]',
			'agreement_text'   => '',
		);
		$iso = function ( $value ) {
			return $value ? str_replace( ' ', 'T', substr( $value, 0, 16 ) ) : '';
		};
		echo '<div class="wrap bd-wrap"><h1>' . esc_html( $s ? $s['name'] : __( 'Plan your season', 'facilo-farm-share-manager' ) ) . '</h1>';
		Admin::form_open( 'season' );
		echo '<input type="hidden" name="id" value="' . (int) $d['id'] . '"><div class="bd-fields">';
		self::field( __( 'Season name', 'facilo-farm-share-manager' ), 'name', $d['name'] );
		self::field( __( 'First pickup week', 'facilo-farm-share-manager' ), 'first_week', $d['first_week'], 'date' );
		self::field( __( 'How many weeks?', 'facilo-farm-share-manager' ), 'weeks', $d['weeks'], 'number' );
		self::field( __( 'Sign-ups open', 'facilo-farm-share-manager' ), 'signup_open', $iso( $d['signup_open'] ), 'datetime-local' );
		self::field( __( 'Sign-ups close', 'facilo-farm-share-manager' ), 'signup_close', $iso( $d['signup_close'] ), 'datetime-local' );
		self::field( __( 'Cut-off: days before pickup', 'facilo-farm-share-manager' ), 'cutoff_days', $d['cutoff_days'], 'number' );
		self::field( __( 'Cut-off: time', 'facilo-farm-share-manager' ), 'cutoff_time', substr( $d['cutoff_time'], 0, 5 ), 'time' );
		self::select(
			__( 'When a member skips', 'facilo-farm-share-manager' ),
			'skip_rule',
			$d['skip_rule'],
			array(
				'skip'   => __( 'They miss the box', 'facilo-farm-share-manager' ),
				'donate' => __( 'The box is donated', 'facilo-farm-share-manager' ),
				'makeup' => __( 'They get a make-up box', 'facilo-farm-share-manager' ),
			)
		);
		self::field( __( 'Donation partner', 'facilo-farm-share-manager' ), 'donation_partner', $d['donation_partner'] );
		self::field( __( 'Most skips a season', 'facilo-farm-share-manager' ), 'max_skips', $d['max_skips'], 'number' );
		self::field( __( 'Make-up weeks', 'facilo-farm-share-manager' ), 'makeup_weeks', $d['makeup_weeks'], 'number' );
		self::field( __( 'Swaps per box', 'facilo-farm-share-manager' ), 'swap_limit', $d['swap_limit'], 'number' );
		self::select(
			__( 'Pickup changes', 'facilo-farm-share-manager' ),
			'site_change',
			$d['site_change'],
			array(
				'never' => __( 'Never', 'facilo-farm-share-manager' ),
				'once'  => __( 'One week', 'facilo-farm-share-manager' ),
				'both'  => __( 'One week and permanent', 'facilo-farm-share-manager' ),
			)
		);
		self::tick( __( 'Sign-ups are live', 'facilo-farm-share-manager' ), 'live', 'live' === $d['status'] );
		self::tick( __( 'Members can swap', 'facilo-farm-share-manager' ), 'swaps_on', $d['swaps_on'] );
		self::tick( __( 'Late joiners welcome', 'facilo-farm-share-manager' ), 'late_join', $d['late_join'] );
		self::tick( __( 'Late joiners pay only for boxes left', 'facilo-farm-share-manager' ), 'prorate', $d['prorate'] );
		echo '</div>';

		echo '<h2 class="bd-sec">' . esc_html__( 'How will members pay?', 'facilo-farm-share-manager' ) . '</h2><div class="bd-fields">';
		self::select(
			__( 'Let members pay in parts?', 'facilo-farm-share-manager' ),
			'plan_mode',
			$d['plan_mode'],
			array(
				'full'  => __( 'Pay in full', 'facilo-farm-share-manager' ),
				'parts' => __( 'Pay in parts', 'facilo-farm-share-manager' ),
			)
		);
		self::select(
			__( 'Deposit is', 'facilo-farm-share-manager' ),
			'deposit_type',
			$d['deposit_type'],
			array(
				'amount'  => __( 'An amount', 'facilo-farm-share-manager' ),
				'percent' => __( 'A percent', 'facilo-farm-share-manager' ),
			)
		);
		self::field( __( 'Deposit', 'facilo-farm-share-manager' ), 'deposit_value', (float) $d['deposit_value'], 'number' );
		$dates = json_decode( (string) $d['plan_dates'], true );
		for ( $i = 0; $i < Pricing::MAX_LATER_PAYMENTS; $i++ ) {
			self::field( sprintf( /* translators: %d: payment number. */ __( 'Payment %d date', 'facilo-farm-share-manager' ), $i + 1 ), 'plan_dates[]', isset( $dates[ $i ] ) ? $dates[ $i ] : '', 'date' );
		}
		echo '</div>';

		if ( $id ) {
			echo '<h2 class="bd-sec">' . esc_html__( 'Close a week', 'facilo-farm-share-manager' ) . '</h2><div class="bd-closed">';
			foreach ( Seasons::weeks( $id ) as $week ) {
				if ( 'makeup' !== $week['state'] ) {
					echo '<label><input type="checkbox" name="closed[]" value="' . (int) $week['number'] . '"' . checked( 'closed', $week['state'], false ) . '> ' . (int) $week['number'] . ' (' . esc_html( Format::date( $week['start_date'], 'M j' ) ) . ')</label>';
				}
			}
			echo '</div>';
		}

		echo '<h2 class="bd-sec">' . esc_html__( 'What are you offering?', 'facilo-farm-share-manager' ) . '</h2>';
		$shares   = $id ? Db::rows( 'SELECT * FROM ' . Db::t( 'share' ) . ' WHERE season_id = %d ORDER BY sort, id', array( $id ) ) : array();
		$shares[] = array(
			'id'          => 0,
			'name'        => '',
			'description' => '',
			'kind'        => 'main',
			'capacity'    => '',
			'price_mode'  => 'season',
		);
		foreach ( $shares as $i => $share ) {
			$p = 'shares[' . $i . ']';
			echo '<div class="bd-fields" style="margin-bottom:10px"><input type="hidden" name="' . esc_attr( $p ) . '[id]" value="' . (int) $share['id'] . '">';
			self::field( __( 'Share name', 'facilo-farm-share-manager' ), $p . '[name]', $share['name'] );
			self::select(
				__( 'Kind', 'facilo-farm-share-manager' ),
				$p . '[kind]',
				$share['kind'],
				array(
					'main'  => __( 'Main', 'facilo-farm-share-manager' ),
					'addon' => __( 'Add-on', 'facilo-farm-share-manager' ),
				)
			);
			self::select(
				__( 'Price is', 'facilo-farm-share-manager' ),
				$p . '[price_mode]',
				$share['price_mode'],
				array(
					'season' => __( 'Per season', 'facilo-farm-share-manager' ),
					'box'    => __( 'Per box', 'facilo-farm-share-manager' ),
				)
			);
			self::field( __( 'Capacity (optional)', 'facilo-farm-share-manager' ), $p . '[capacity]', $share['capacity'], 'number' );
			self::field( __( 'Description', 'facilo-farm-share-manager' ), $p . '[description]', $share['description'] );
			$sizes   = $share['id'] ? Seasons::sizes( (int) $share['id'] ) : array();
			$sizes[] = array(
				'id'             => 0,
				'name'           => '',
				'note'           => '',
				'price_weekly'   => '',
				'price_biweekly' => '',
			);
			foreach ( $sizes as $n => $size ) {
				$q = $p . '[sizes][' . $n . ']';
				echo '<input type="hidden" name="' . esc_attr( $q ) . '[id]" value="' . (int) $size['id'] . '">';
				self::field( __( 'Size', 'facilo-farm-share-manager' ), $q . '[name]', $size['name'] );
				self::field( __( 'Note', 'facilo-farm-share-manager' ), $q . '[note]', $size['note'] );
				self::field( __( 'Weekly price', 'facilo-farm-share-manager' ), $q . '[weekly]', $size['price_weekly'], 'number' );
				self::field( __( 'Every-other-week price', 'facilo-farm-share-manager' ), $q . '[biweekly]', $size['price_biweekly'], 'number' );
			}
			echo '</div>';
		}

		echo '<h2 class="bd-sec">' . esc_html__( 'Where do members collect?', 'facilo-farm-share-manager' ) . '</h2>';
		$sites   = $id ? Seasons::sites( $id ) : array();
		$sites[] = array(
			'id'           => 0,
			'name'         => '',
			'type'         => 'pickup',
			'address'      => '',
			'weekday'      => 2,
			'time_from'    => '16:00:00',
			'time_to'      => '19:00:00',
			'capacity'     => '',
			'note'         => '',
			'zip_prefixes' => '',
			'fee_per_box'  => 0,
		);
		$days    = array();
		for ( $n = 1; $n <= 7; $n++ ) {
			$days[ $n ] = Format::weekday( $n );
		}
		foreach ( $sites as $i => $site ) {
			$p = 'sites[' . $i . ']';
			echo '<div class="bd-fields" style="margin-bottom:10px"><input type="hidden" name="' . esc_attr( $p ) . '[id]" value="' . (int) $site['id'] . '">';
			self::field( __( 'Place name', 'facilo-farm-share-manager' ), $p . '[name]', $site['name'] );
			self::select(
				__( 'Type', 'facilo-farm-share-manager' ),
				$p . '[type]',
				$site['type'],
				array(
					'pickup'   => __( 'Pickup', 'facilo-farm-share-manager' ),
					'delivery' => __( 'Home delivery', 'facilo-farm-share-manager' ),
				)
			);
			self::field( __( 'Address', 'facilo-farm-share-manager' ), $p . '[address]', $site['address'] );
			self::select( __( 'Day', 'facilo-farm-share-manager' ), $p . '[weekday]', $site['weekday'], $days );
			self::field( __( 'From', 'facilo-farm-share-manager' ), $p . '[time_from]', substr( $site['time_from'], 0, 5 ), 'time' );
			self::field( __( 'To', 'facilo-farm-share-manager' ), $p . '[time_to]', substr( $site['time_to'], 0, 5 ), 'time' );
			self::field( __( 'How many boxes fit here?', 'facilo-farm-share-manager' ), $p . '[capacity]', $site['capacity'], 'number' );
			self::field( __( 'Note for members', 'facilo-farm-share-manager' ), $p . '[note]', $site['note'] );
			self::field( __( 'ZIP prefixes, for delivery', 'facilo-farm-share-manager' ), $p . '[zip_prefixes]', $site['zip_prefixes'] );
			self::field( __( 'Fee per box', 'facilo-farm-share-manager' ), $p . '[fee_per_box]', (float) $site['fee_per_box'], 'number' );
			echo '</div>';
		}

		echo '<h2 class="bd-sec">' . esc_html__( 'Member agreement (optional)', 'facilo-farm-share-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'This is a starting point written by the Farm Share Manager team, not legal advice. Change it to fit your farm, and have someone qualified check it.', 'facilo-farm-share-manager' ) . '</p>';
		echo '<p><button type="button" class="button" data-starter="' . esc_attr( self::starter_text( $d ) ) . '" data-confirm="' . esc_attr__( 'Replace your text with our starter text?', 'facilo-farm-share-manager' ) . '">' . esc_html__( 'Use our starter text', 'facilo-farm-share-manager' ) . '</button></p>';
		echo '<textarea name="agreement_text" rows="10" class="large-text">' . esc_textarea( (string) $d['agreement_text'] ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'If you add an agreement, members must tick it to sign up. We save which version they agreed to, and when.', 'facilo-farm-share-manager' ) . '</p>';
		submit_button( __( 'Save season', 'facilo-farm-share-manager' ) );
		echo '</form></div>';
	}

	/**
	 * F20: the starter member agreement, filled in from the season.
	 *
	 * @param array $d Season fields.
	 * @return string
	 */
	private static function starter_text( $d ) {
		$look  = Format::look();
		$word  = Format::word();
		$weeks = ! empty( $d['id'] ) ? Seasons::weeks( (int) $d['id'] ) : array();
		$first = $weeks ? Format::date( $weeks[0]['start_date'], 'F j, Y' ) : '';
		$last  = $weeks ? Format::date( gmdate( 'Y-m-d', strtotime( end( $weeks )['start_date'] . ' +6 days' ) ), 'F j, Y' ) : '';
		$parts = array(
			/* translators: %s: word for a share. */
			'<strong>' . sprintf( __( 'Our %s agreement', 'facilo-farm-share-manager' ), $word ) . '</strong>',
			/* translators: %s: farm. */
			'<strong>' . __( 'We share the season.', 'facilo-farm-share-manager' ) . '</strong> ' . sprintf( __( 'When you join %s, you share both the good and the hard parts of farming with us. Weather, pests and crop failures can change what\'s in your box and how much you get.', 'facilo-farm-share-manager' ), $look['farm'] ),
			/* translators: 1: season, 2: first date, 3: last date. */
			'<strong>' . __( 'What you pay for.', 'facilo-farm-share-manager' ) . '</strong> ' . sprintf( __( 'Your payment covers %1$s, from %2$s to %3$s. Boxes vary from week to week.', 'facilo-farm-share-manager' ), (string) $d['name'], $first, $last ),
			'<strong>' . __( 'Pickup.', 'facilo-farm-share-manager' ) . '</strong> ' . __( 'You\'re responsible for collecting your box at your site in the pickup window. Boxes left behind can\'t be replaced.', 'facilo-farm-share-manager' ) . ' ' . Emails::rule_sentence( $d + array( 'donation_partner' => '' ) ),
			'<strong>' . __( 'Refunds.', 'facilo-farm-share-manager' ) . '</strong> ' . __( 'Refunds are at the farm\'s discretion. Please talk to us if something goes wrong.', 'facilo-farm-share-manager' ),
			/* translators: 1: farm email, 2: farm phone. */
			'<strong>' . __( 'Questions.', 'facilo-farm-share-manager' ) . '</strong> ' . sprintf( __( 'Contact us at %1$s or %2$s.', 'facilo-farm-share-manager' ), $look['email'], $look['phone'] ),
		);
		return implode( "\n\n", $parts );
	}

	/**
	 * The strip of week circles.
	 *
	 * @param array  $season  Season row.
	 * @param int    $current Current week.
	 * @param string $page    Screen.
	 */
	private static function strip( $season, $current, $page ) {
		$today = Seasons::current_week( (int) $season['id'] );
		$now   = $today ? (int) $today['number'] : 0;
		echo '<div class="bd-strip">';
		foreach ( Seasons::weeks( (int) $season['id'] ) as $week ) {
			if ( 'closed' === $week['state'] ) {
				echo '<span>×</span>';
				continue;
			}
			$class = (int) $week['id'] === $current ? 'cur' : ( (int) $week['number'] < $now ? 'done' : '' );
			echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( self::url( $page, array( 'week' => $week['id'] ) ) ) . '">' . (int) $week['number'] . '</a>';
		}
		echo '</div>';
	}

	/**
	 * The week a screen works on.
	 *
	 * @param array $season  Season row.
	 * @param bool  $to_plan Default to the next box to plan.
	 * @return array|null
	 */
	private static function pick_week( $season, $to_plan = false ) {
		$id   = isset( $_GET['week'] ) ? absint( $_GET['week'] ) : 0;
		$week = $id ? Db::get( 'week', $id ) : null;
		if ( $week ) {
			return $week;
		}
		$plan = $to_plan ? Seasons::next_to_plan( (int) $season['id'] ) : null;
		return $plan ? $plan : Seasons::current_week( (int) $season['id'] );
	}

	/**
	 * One planner row.
	 *
	 * @param int   $index Row number.
	 * @param array $item  Item row.
	 * @param int   $share Share.
	 * @param int   $size  Size.
	 * @param bool  $swap  On the swap list.
	 */
	private static function plan_row( $index, $item, $share, $size, $swap ) {
		$p = 'items[' . $index . ']';
		echo '<div class="bd-it"><input type="hidden" name="' . esc_attr( $p ) . '[id]" value="' . (int) $item['id'] . '"><input type="hidden" name="' . esc_attr( $p ) . '[share_id]" value="' . (int) $share . '"><input type="hidden" name="' . esc_attr( $p ) . '[size_id]" value="' . (int) $size . '"><input type="hidden" name="' . esc_attr( $p ) . '[role]" value="' . ( $swap ? 'swap' : 'box' ) . '">';
		echo '<input type="text" list="bd-crops" name="' . esc_attr( $p ) . '[name]" value="' . esc_attr( $item['name'] ) . '" aria-label="' . esc_attr__( 'Add an item', 'facilo-farm-share-manager' ) . '">';
		echo '<input type="number" step="0.25" min="0" name="' . esc_attr( $p ) . '[qty]" value="' . esc_attr( '' === $item['qty'] ? '' : (string) (float) $item['qty'] ) . '" aria-label="' . esc_attr__( 'Quantity', 'facilo-farm-share-manager' ) . '">';
		echo '<input type="text" name="' . esc_attr( $p ) . '[unit]" value="' . esc_attr( $item['unit'] ) . '" aria-label="' . esc_attr__( 'Unit', 'facilo-farm-share-manager' ) . '">';
		if ( $swap ) {
			echo '<input type="number" min="0" name="' . esc_attr( $p ) . '[available]" value="' . esc_attr( (string) $item['available'] ) . '" aria-label="' . esc_attr__( 'How many are available? Leave blank for no limit.', 'facilo-farm-share-manager' ) . '"><span></span>';
		} else {
			echo '<input class="gf" type="text" name="' . esc_attr( $p ) . '[grown_at]" value="' . esc_attr( $item['grown_at'] ) . '" aria-label="' . esc_attr__( 'Grown at (optional)', 'facilo-farm-share-manager' ) . '">';
			echo '<input type="checkbox" name="' . esc_attr( $p ) . '[swappable]" value="1"' . checked( (bool) $item['swappable'], true, false ) . ' aria-label="' . esc_attr__( 'Can be swapped', 'facilo-farm-share-manager' ) . '">';
		}
		echo '</div>';
	}

	/**
	 * The box planner.
	 */
	public static function planner() {
		$season = Admin::current_season();
		$week   = $season ? self::pick_week( $season, true ) : null;
		echo '<div class="wrap bd-wrap">';
		if ( ! $week ) {
			echo '<h1>' . esc_html__( 'Plan this week\'s box', 'facilo-farm-share-manager' ) . '</h1><p>' . esc_html__( 'Nothing planned yet. Start from last week, or add your first item.', 'facilo-farm-share-manager' ) . '</p></div>';
			return;
		}
		$season = Seasons::get( (int) $week['season_id'] );
		$sites  = Seasons::sites( (int) $season['id'] );
		$days   = array_map( 'intval', array_column( $sites, 'weekday' ) );
		$from   = Calendar::pickup_date( $week['start_date'], $days ? min( $days ) : 1 );
		$to     = Calendar::pickup_date( $week['start_date'], $days ? max( $days ) : 1 );
		$blank  = array(
			'id'        => 0,
			'name'      => '',
			'qty'       => '',
			'unit'      => '',
			'swappable' => 1,
			'available' => '',
			'grown_at'  => '',
		);
		echo '<div class="bd-top"><div><h1>' . esc_html__( 'Plan this week\'s box', 'facilo-farm-share-manager' ) . '</h1><div>' . esc_html( sprintf( /* translators: 1: week number, 2: first date, 3: last date. */ __( 'Week %1$d, pickups %2$s to %3$s', 'facilo-farm-share-manager' ), (int) $week['number'], Format::date( $from ), Format::date( $to, 'j' ) ) ) . '</div></div></div>';
		self::strip( $season, (int) $week['id'], 'boxday-planner' );

		if ( ! empty( $_GET['published'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Published. This week\'s email is on its way.', 'facilo-farm-share-manager' ) . '</p></div>';
		}
		if ( ! empty( $_GET['blocked'] ) ) {
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_GET['blocked'] ) ) ) as $bit ) {
				$pair = explode( ':', $bit );
				echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( /* translators: %d: members. */ __( '%d members swapped this. Remove anyway?', 'facilo-farm-share-manager' ), isset( $pair[1] ) ? (int) $pair[1] : 0 ) ) . ' (' . esc_html( $pair[0] ) . ')</p></div>';
			}
		}
		if ( ! empty( $_GET['preview'] ) ) {
			$count = Boxes::recipients( $week );
			echo '<div class="notice notice-info" style="padding:10px 12px"><p><b>' . esc_html( sprintf( /* translators: %d: members. */ __( 'Publish this box? %d members will get this week\'s email.', 'facilo-farm-share-manager' ), $count ) ) . '</b></p>';
			foreach ( $sites as $site ) {
				$pickup = Calendar::pickup_date( $week['start_date'], $site['weekday'] );
				if ( Clock::now() >= Calendar::cutoff( $season, $site, $pickup, wp_timezone() ) ) {
					echo '<p>' . esc_html( sprintf( /* translators: %s: site. */ __( '%s\'s cut-off has passed, so its members won\'t see swap or skip links.', 'facilo-farm-share-manager' ), $site['name'] ) ) . '</p>';
				}
			}
			echo '<p><a class="button button-primary" href="' . esc_url( Admin::action_url( 'publish', array( 'week' => $week['id'] ) ) ) . '">' . esc_html__( 'Publish', 'facilo-farm-share-manager' ) . '</a></p></div>';
		}

		echo '<datalist id="bd-crops">';
		foreach ( Boxes::crops() as $crop ) {
			echo '<option value="' . esc_attr( $crop['name'] ) . '">';
		}
		echo '</datalist>';

		Admin::form_open( 'planner' );
		echo '<input type="hidden" name="week" value="' . (int) $week['id'] . '">';
		if ( ! empty( $_GET['blocked'] ) ) {
			echo '<p><label><input type="checkbox" name="force" value="1"> ' . esc_html__( 'Remove anyway', 'facilo-farm-share-manager' ) . '</label></p>';
		}
		echo '<div class="bd-acts"><button class="button" name="button" value="copy_last">' . esc_html__( 'Copy last week', 'facilo-farm-share-manager' ) . '</button><button class="button" name="button" value="save">' . esc_html__( 'Save draft', 'facilo-farm-share-manager' ) . '</button><button class="button button-primary" name="button" value="preview">' . esc_html__( 'Preview and publish', 'facilo-farm-share-manager' ) . '</button></div>';
		$items = Boxes::items( (int) $week['id'] );
		$swaps = Boxes::items( (int) $week['id'], 'swap' );
		$index = 0;
		if ( ! $items ) {
			echo '<p>' . esc_html__( 'Nothing planned yet. Start from last week, or add your first item.', 'facilo-farm-share-manager' ) . '</p>';
		}
		echo '<div class="bd-grid">';
		foreach ( Seasons::shares( (int) $season['id'] ) as $share ) {
			$sizes = Seasons::sizes( (int) $share['id'] );
			foreach ( $sizes as $size ) {
				$title = $size['name'] === $share['name'] ? $share['name'] : $share['name'] . ', ' . $size['name'];
				echo '<section class="bd-pb"><h2>' . esc_html( $title ) . '</h2><div class="bd-it hd"><span>' . esc_html__( 'Add an item', 'facilo-farm-share-manager' ) . '</span><span>' . esc_html__( 'Quantity', 'facilo-farm-share-manager' ) . '</span><span>' . esc_html__( 'Unit', 'facilo-farm-share-manager' ) . '</span><span class="gf">' . esc_html__( 'Grown at (optional)', 'facilo-farm-share-manager' ) . '</span><span>' . esc_html__( 'Can be swapped', 'facilo-farm-share-manager' ) . '</span></div><div data-rows>';
				foreach ( $items as $item ) {
					if ( (int) $item['size_id'] === (int) $size['id'] ) {
						self::plan_row( ++$index, $item, (int) $share['id'], (int) $size['id'], false );
					}
				}
				self::plan_row( ++$index, $blank, (int) $share['id'], (int) $size['id'], false );
				echo '</div><button class="button bd-add" data-add-row>' . esc_html__( 'Add an item', 'facilo-farm-share-manager' ) . '</button>';
				if ( count( $sizes ) > 1 ) {
					echo ' <button class="button bd-add" name="button" value="copy_size_' . (int) $size['id'] . '">' . esc_html__( 'Copy to other sizes', 'facilo-farm-share-manager' ) . '</button>';
				}
				echo '</section>';
			}
		}
		foreach ( Seasons::shares( (int) $season['id'], 'main' ) as $share ) {
			echo '<section class="bd-pb"><h2>' . esc_html__( 'Swap list', 'facilo-farm-share-manager' ) . ': ' . esc_html( $share['name'] ) . '</h2><p>' . esc_html__( 'Extra items members can choose instead.', 'facilo-farm-share-manager' ) . ' ' . esc_html__( 'How many are available? Leave blank for no limit.', 'facilo-farm-share-manager' ) . '</p><div data-rows>';
			foreach ( $swaps as $item ) {
				if ( (int) $item['share_id'] === (int) $share['id'] ) {
					self::plan_row( ++$index, $item, (int) $share['id'], 0, true );
				}
			}
			self::plan_row( ++$index, $blank, (int) $share['id'], 0, true );
			echo '</div><button class="button bd-add" data-add-row>' . esc_html__( 'Add an item', 'facilo-farm-share-manager' ) . '</button></section>';
		}
		echo '<section class="bd-pb"><h2>' . esc_html__( 'Message to members (optional)', 'facilo-farm-share-manager' ) . '</h2><textarea name="message" aria-label="' . esc_attr__( 'Message to members (optional)', 'facilo-farm-share-manager' ) . '">' . esc_textarea( (string) $week['message'] ) . '</textarea></section></div></form></div>';
	}

	/**
	 * The members list, or one member.
	 */
	public static function members() {
		if ( ! empty( $_GET['member'] ) ) {
			self::member_detail( absint( $_GET['member'] ) );
			return;
		}
		$season = Admin::current_season();
		if ( $season && Admin_Roster::view( $season ) ) {
			return;
		}
		echo '<div class="wrap bd-wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Members', 'facilo-farm-share-manager' ) . '</h1>';
		if ( ! $season ) {
			echo '</div>';
			return;
		}
		echo ' <a class="page-title-action" href="' . esc_url( Admin_Print::url( 'members_csv', array( 'season' => $season['id'] ) ) ) . '">' . esc_html__( 'Export CSV', 'facilo-farm-share-manager' ) . '</a>';
		Admin_Roster::tabs( '' );
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$pay    = isset( $_GET['pay'] ) ? sanitize_key( $_GET['pay'] ) : '';
		echo '<form method="get" class="bd-acts"><input type="hidden" name="page" value="boxday-members"><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Find a name', 'facilo-farm-share-manager' ) . '" aria-label="' . esc_attr__( 'Find a name', 'facilo-farm-share-manager' ) . '"><select name="pay" aria-label="' . esc_attr__( 'All payments', 'facilo-farm-share-manager' ) . '"><option value="">' . esc_html__( 'All payments', 'facilo-farm-share-manager' ) . '</option>';
		$states = array(
			'paid'      => __( 'Paid', 'facilo-farm-share-manager' ),
			'plan'      => __( 'Paying in parts', 'facilo-farm-share-manager' ),
			'unpaid'    => __( 'Check waiting', 'facilo-farm-share-manager' ),
			'overdue'   => __( 'Overdue', 'facilo-farm-share-manager' ),
			'elsewhere' => __( 'Paid elsewhere', 'facilo-farm-share-manager' ),
		);
		foreach ( $states as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $pay, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><button class="button">' . esc_html__( 'Filter', 'facilo-farm-share-manager' ) . '</button></form>';
		echo '<table class="widefat striped bd-members"><thead><tr>';
		foreach ( array( __( 'Name', 'facilo-farm-share-manager' ), __( 'Share', 'facilo-farm-share-manager' ), __( 'Size', 'facilo-farm-share-manager' ), __( 'Site', 'facilo-farm-share-manager' ), __( 'Schedule', 'facilo-farm-share-manager' ), __( 'Group', 'facilo-farm-share-manager' ), __( 'Payments', 'facilo-farm-share-manager' ) ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( self::member_rows( (int) $season['id'], $search, $pay ) as $row ) {
			echo '<tr><td><a href="' . esc_url( self::url( 'boxday-members', array( 'member' => $row['member_id'] ) ) ) . '"><b>' . esc_html( trim( $row['last_name'] . ', ' . $row['first_name'], ', ' ) ) . '</b></a>' . ( $row['over_capacity'] ? ' <span class="bd-bad">' . esc_html__( 'over capacity', 'facilo-farm-share-manager' ) . '</span>' : '' ) . '</td><td>' . esc_html( $row['share'] ) . '</td><td>' . esc_html( $row['size'] ) . '</td><td>' . esc_html( $row['site'] ) . '</td><td>' . esc_html( 'b' === $row['schedule'] ? __( 'Every other week', 'facilo-farm-share-manager' ) : __( 'Every week', 'facilo-farm-share-manager' ) ) . '</td><td>' . esc_html( $row['grp'] ) . '</td><td>' . esc_html( isset( $states[ $row['pay_state'] ] ) ? $states[ $row['pay_state'] ] : $row['pay_state'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Sign-ups with names for the list and the CSV.
	 *
	 * @param int    $season_id Season.
	 * @param string $search    Name search.
	 * @param string $pay       Payment state.
	 * @return array
	 */
	public static function member_rows( $season_id, $search = '', $pay = '' ) {
		$like = '%' . Db::like( $search ) . '%';
		return Db::rows(
			'SELECT s.*, m.first_name, m.last_name, m.email, m.phone, sh.name AS share, z.name AS size, si.name AS site
			FROM ' . Db::t( 'signup' ) . ' s JOIN ' . Db::t( 'member' ) . ' m ON m.id = s.member_id JOIN ' . Db::t( 'share' ) . ' sh ON sh.id = s.share_id
			JOIN ' . Db::t( 'size' ) . ' z ON z.id = s.size_id JOIN ' . Db::t( 'site' ) . " si ON si.id = s.site_id
			WHERE s.season_id = %d AND s.status <> 'cancelled' AND ( %s = '' OR s.pay_state = %s ) AND ( %s = '' OR CONCAT(m.first_name,' ',m.last_name) LIKE %s )
			ORDER BY m.last_name, m.first_name",
			array( $season_id, $pay, $pay, $search, $like )
		);
	}

	/**
	 * One member: details, history and buttons.
	 *
	 * @param int $id Member.
	 */
	private static function member_detail( $id ) {
		$member = Db::get( 'member', $id );
		if ( ! $member ) {
			return;
		}
		echo '<div class="wrap bd-wrap"><p><a href="' . esc_url( self::url( 'boxday-members' ) ) . '">← ' . esc_html__( 'All members', 'facilo-farm-share-manager' ) . '</a></p><h1>' . esc_html( trim( $member['first_name'] . ' ' . $member['last_name'] ) ) . '</h1>';
		Admin_Roster::notices();
		if ( ! empty( $_GET['sent'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'If that email belongs to a member, a new link is on its way.', 'facilo-farm-share-manager' ) . '</p></div>';
		}
		$contact = array_filter( array( $member['email'], $member['phone'], trim( $member['street'] . ' ' . $member['zip'] ) ) );
		echo '<p class="bd-contact">' . esc_html( implode( ' · ', $contact ) ) . '</p>';
		if ( '' !== trim( (string) $member['notes'] ) ) {
			echo '<p class="bd-notes"><b>' . esc_html__( 'Notes', 'facilo-farm-share-manager' ) . ':</b> ' . esc_html( $member['notes'] ) . '</p>';
		}
		echo '<p class="bd-acts"><a class="button" href="' . esc_url( Admin::action_url( 'member_link', array( 'member' => $id ) ) ) . '">' . esc_html__( 'Send link', 'facilo-farm-share-manager' ) . '</a></p>';
		foreach ( Db::rows( 'SELECT * FROM ' . Db::t( 'signup' ) . ' WHERE member_id = %d', array( $id ) ) as $signup ) {
			$share = Db::get( 'share', (int) $signup['share_id'] );
			$size  = Db::get( 'size', (int) $signup['size_id'] );
			$site  = Db::get( 'site', (int) $signup['site_id'] );
			echo '<h2 class="bd-sec">' . esc_html( $share['name'] . ', ' . $size['name'] . ', ' . $site['name'] ) . '</h2>';
			$pays  = array(
				'paid'      => __( 'Paid', 'facilo-farm-share-manager' ),
				'plan'      => __( 'Paying in parts', 'facilo-farm-share-manager' ),
				'unpaid'    => __( 'Check waiting', 'facilo-farm-share-manager' ),
				'overdue'   => __( 'Overdue', 'facilo-farm-share-manager' ),
				'elsewhere' => __( 'Paid elsewhere', 'facilo-farm-share-manager' ),
			);
			$facts = array(
				__( 'How often?', 'facilo-farm-share-manager' ) => ( 'b' === $signup['schedule'] ? __( 'Every other week', 'facilo-farm-share-manager' ) . ', ' . $signup['grp'] : __( 'Every week', 'facilo-farm-share-manager' ) ),
				__( 'Payments', 'facilo-farm-share-manager' ) => 'cancelled' === $signup['status'] ? __( 'Cancelled', 'facilo-farm-share-manager' ) : ( isset( $pays[ $signup['pay_state'] ] ) ? $pays[ $signup['pay_state'] ] : $signup['pay_state'] ),
				__( 'Season price', 'facilo-farm-share-manager' ) => (float) $signup['price_total'] > 0 ? Format::money( (float) $signup['price_total'] ) : '–',
				__( 'Boxes', 'facilo-farm-share-manager' ) => (string) (int) $signup['boxes_paid'],
			);
			echo '<dl class="bd-facts">';
			foreach ( $facts as $label => $value ) {
				echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
			}
			echo '</dl>';
			if ( 'active' === $signup['status'] ) {
				echo '<div class="bd-acts">';
				Admin_Roster::signup_tools( $signup, $id );
				echo '</div>';
				echo '<p><a class="button" href="' . esc_url(
					Admin::action_url(
						'member_cancel',
						array(
							'signup' => $signup['id'],
							'member' => $id,
						)
					)
				) . '">' . esc_html__( 'Cancel sign-up', 'facilo-farm-share-manager' ) . '</a></p>';
			}
			if ( $signup['order_id'] ) {
				$order = wc_get_order( (int) $signup['order_id'] );
				if ( $order ) {
					echo '<p><a href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html( sprintf( /* translators: %s: order number. */ __( 'Order %s', 'facilo-farm-share-manager' ), $order->get_order_number() ) ) . '</a></p>';
				}
			}
			echo '<ul>';
			foreach ( Db::rows( 'SELECT * FROM ' . Db::t( 'log' ) . ' WHERE signup_id = %d ORDER BY id DESC LIMIT 50', array( $signup['id'] ) ) as $log ) {
				echo '<li>' . esc_html( $log['created_at'] . ': ' . $log['action'] . ' ' . $log['detail'] ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	/**
	 * Sheets: harvest totals and pickup sheets for a week.
	 */
	public static function sheets() {
		$season = Admin::current_season();
		$week   = $season ? self::pick_week( $season ) : null;
		echo '<div class="wrap bd-wrap"><h1>' . esc_html__( 'Sheets', 'facilo-farm-share-manager' ) . '</h1>';
		if ( ! $week ) {
			echo '</div>';
			return;
		}
		$season = Seasons::get( (int) $week['season_id'] );
		self::strip( $season, (int) $week['id'], 'boxday-sheets' );
		$totals = Totals::week( $week );
		$sites  = Seasons::sites( (int) $season['id'] );
		$cuts   = array();
		foreach ( $sites as $site ) {
			$cuts[] = Calendar::cutoff( $season, $site, Calendar::pickup_date( $week['start_date'], $site['weekday'] ), wp_timezone() );
		}
		if ( $cuts && Clock::now() < max( $cuts ) ) {
			$last = max( $cuts );
			echo '<p>' . esc_html( sprintf( /* translators: %s: date and time. */ __( 'Final after %s.', 'facilo-farm-share-manager' ), Format::date( $last->format( 'Y-m-d' ), 'l, F j' ) . ', ' . Format::time( $last->format( 'H:i:s' ) ) ) ) . '</p>';
		}
		echo '<div class="bd-grid"><section class="bd-pb"><h2>' . esc_html__( 'Harvest totals', 'facilo-farm-share-manager' ) . '</h2><table class="widefat"><tbody>';
		foreach ( $totals['crops'] as $crop ) {
			echo '<tr><td>' . esc_html( $crop['name'] . ( $crop['unit'] ? ', ' . $crop['unit'] : '' ) ) . '</td><td><b>' . esc_html( (string) (float) $crop['after'] ) . '</b></td></tr>';
		}
		echo '</tbody></table><p class="bd-acts"><a class="button" target="_blank" href="' . esc_url( Admin_Print::url( 'totals', array( 'week' => $week['id'] ) ) ) . '">' . esc_html__( 'Print', 'facilo-farm-share-manager' ) . '</a><a class="button" href="' . esc_url( Admin_Print::url( 'totals_csv', array( 'week' => $week['id'] ) ) ) . '">CSV</a></p></section>';
		echo '<section class="bd-pb"><h2>' . esc_html__( 'Boxes to pack', 'facilo-farm-share-manager' ) . '</h2><table class="widefat"><tbody>';
		foreach ( $totals['packing'] as $row ) {
			echo '<tr><td>' . esc_html( $row['site'] . ', ' . $row['share'] . ', ' . $row['size'] ) . '</td><td><b>' . (int) $row['boxes'] . '</b>' . ( $row['donated'] ? ' (' . esc_html( sprintf( /* translators: %d: boxes. */ __( '%d donated', 'facilo-farm-share-manager' ), $row['donated'] ) ) . ')' : '' ) . '</td></tr>';
		}
		echo '</tbody></table></section>';
		echo '<section class="bd-pb" style="grid-column:1/-1"><h2>' . esc_html__( 'Pickup sheets', 'facilo-farm-share-manager' ) . '</h2><table class="widefat"><tbody>';
		foreach ( $sites as $site ) {
			$pickup = Calendar::pickup_date( $week['start_date'], $site['weekday'] );
			$link   = Links::helper_url( (int) $site['id'], (int) $week['id'] );
			echo '<tr><td>' . esc_html( $site['name'] . ', ' . Format::date( $pickup ) ) . '</td><td><a class="button" target="_blank" href="' . esc_url(
				Admin_Print::url(
					'sheet',
					array(
						'week' => $week['id'],
						'site' => $site['id'],
					)
				)
			) . '">' . esc_html__( 'Print', 'facilo-farm-share-manager' ) . '</a> <a class="button" href="' . esc_url( $link ) . '" data-copy="' . esc_attr( $link ) . '" target="_blank">' . esc_html__( 'Share with a helper', 'facilo-farm-share-manager' ) . '</a></td></tr>';
		}
		echo '</tbody></table><p>' . esc_html__( 'Anyone with this link can tick off names for this pickup. It shows names and boxes only.', 'facilo-farm-share-manager' ) . '</p></section></div>';
		/**
		 * Fires at the end of the Sheets screen, for more print-outs.
		 *
		 * @param array $week   Week row.
		 * @param array $season Season row.
		 */
		do_action( 'boxday_sheets_screen', $week, $season );
		echo '</div>';
	}

	/**
	 * Settings: the farm, its look, the sample farm and the self-test.
	 */
	public static function settings() {
		$look = Format::look();
		echo '<div class="wrap bd-wrap"><h1>' . esc_html__( 'Settings', 'facilo-farm-share-manager' ) . '</h1>';
		if ( ! empty( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved.', 'facilo-farm-share-manager' ) . '</p></div>';
		}
		Admin::form_open( 'settings' );
		echo '<div class="bd-fields">';
		self::field( __( 'Farm name', 'facilo-farm-share-manager' ), 'farm', $look['farm'] );
		self::field( __( 'Farm email', 'facilo-farm-share-manager' ), 'email', $look['email'], 'email' );
		self::field( __( 'Farm phone', 'facilo-farm-share-manager' ), 'phone', $look['phone'] );
		self::select(
			__( 'What do you call what members get?', 'facilo-farm-share-manager' ),
			'word',
			$look['word'],
			array(
				'share'  => __( 'Share', 'facilo-farm-share-manager' ),
				'box'    => __( 'Box', 'facilo-farm-share-manager' ),
				'basket' => __( 'Basket', 'facilo-farm-share-manager' ),
			)
		);
		self::field( __( 'Accent color', 'facilo-farm-share-manager' ), 'accent', $look['accent'], 'color' );
		self::field( __( 'Corners', 'facilo-farm-share-manager' ), 'radius', $look['radius'], 'number' );
		self::tick( __( 'Capital letters on buttons', 'facilo-farm-share-manager' ), 'caps', $look['caps'] );
		echo '</div>';
		submit_button( __( 'Save', 'facilo-farm-share-manager' ) );
		echo '</form>';

		echo '<h2 class="bd-sec">' . esc_html__( 'Waitlist, posts and your data', 'facilo-farm-share-manager' ) . '</h2>';
		Admin::form_open( 'more_settings' );
		echo '<div class="bd-fields">';
		self::tick( __( 'Offer freed places to the waitlist by themselves', 'facilo-farm-share-manager' ), 'waitlist_auto', Waitlist::auto() );
		self::field( __( 'Hours an offer holds a place', 'facilo-farm-share-manager' ), 'offer_hours', Waitlist::hours(), 'number' );
		self::tick( __( 'Also publish a blog post for each box', 'facilo-farm-share-manager' ), 'week_posts', 'yes' === get_option( 'boxday_week_posts', 'no' ) );
		self::tick( __( 'Delete all Farm Share Manager data on uninstall', 'facilo-farm-share-manager' ), 'delete_data', 'yes' === get_option( 'boxday_delete_data', 'no' ) );
		echo '</div><p class="description">' . esc_html__( 'Orders always stay in WooCommerce, even if you delete Farm Share Manager\'s data.', 'facilo-farm-share-manager' ) . '</p>';
		submit_button( __( 'Save', 'facilo-farm-share-manager' ) );
		echo '</form>';

		echo '<h2 class="bd-sec">' . esc_html__( 'Self-test', 'facilo-farm-share-manager' ) . '</h2>';
		if ( ! empty( $_GET['tested'] ) ) {
			/* translators: %s: email address. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( 'Test email sent to %s.', 'facilo-farm-share-manager' ), $look['email'] ) ) . '</p></div>';
		}
		Admin_Setup::self_test();
		echo '<p class="bd-acts"><a class="button" href="' . esc_url( Admin_Setup::url( 1 ) ) . '">' . esc_html__( 'Run setup again', 'facilo-farm-share-manager' ) . '</a>';
		if ( Sample::loaded() ) {
			echo '<a class="button" href="' . esc_url( Admin::action_url( 'sample_remove' ) ) . '">' . esc_html__( 'Remove the sample farm', 'facilo-farm-share-manager' ) . '</a>';
		} else {
			echo '<a class="button" href="' . esc_url( Admin::action_url( 'sample_load' ) ) . '">' . esc_html__( 'Look around with a sample farm first', 'facilo-farm-share-manager' ) . '</a>';
		}
		echo '</p></div>';
	}

	/**
	 * The Pro tab, the only place in Free that mentions Pro.
	 */
	public static function pro() {
		$points = array(
			array( __( 'Let members build their box.', 'facilo-farm-share-manager' ), __( 'Happier members stay for next year.', 'facilo-farm-share-manager' ) ),
			array( __( 'Sell extras with the box.', 'facilo-farm-share-manager' ), __( 'Eggs, bread and honey, added to their next pickup.', 'facilo-farm-share-manager' ) ),
			array( __( 'Fill next season early.', 'facilo-farm-share-manager' ), __( 'Renewal links and early-bird prices.', 'facilo-farm-share-manager' ) ),
			array( __( 'Print labels and route sheets.', 'facilo-farm-share-manager' ), __( 'Less time packing and driving.', 'facilo-farm-share-manager' ) ),
			array( __( 'See your money.', 'facilo-farm-share-manager' ), __( 'What\'s collected, what\'s owed, who came back.', 'facilo-farm-share-manager' ) ),
		);
		echo '<div class="wrap bd-wrap"><div class="bd-pro"><h2>' . esc_html__( 'Earn more from every member, and save your Mondays', 'facilo-farm-share-manager' ) . '</h2><p>' . esc_html__( 'Farm Share Manager runs your whole season for free. Pro helps you sell more and pack faster.', 'facilo-farm-share-manager' ) . '</p><ul>';
		foreach ( $points as $point ) {
			echo '<li><b>' . esc_html( $point[0] ) . '</b> ' . esc_html( $point[1] ) . '</li>';
		}
		echo '</ul><p><b>' . esc_html__( 'USD 79 or EUR 75 a year, for one farm site. Unlimited members. No share of your sales. 14-day money-back promise.', 'facilo-farm-share-manager' ) . '</b></p><p>' . esc_html__( 'If you stop paying, everything keeps working. You just stop getting updates and support.', 'facilo-farm-share-manager' ) . '</p>';
		echo '<p><a class="button button-primary button-hero" href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Farm Share Manager Pro', 'facilo-farm-share-manager' ) . '</a></p></div></div>';
	}
}
