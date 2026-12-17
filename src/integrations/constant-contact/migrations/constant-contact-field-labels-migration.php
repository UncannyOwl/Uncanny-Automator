<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\Migrations\Migration;

/**
 * Copies the custom-field labels a site already holds in the custom-fields
 * picker's cache (`automator_constant_contact_custom_fields_repeater`, kept by
 * releases before the label store) into the core label store, for the
 * connection the site reads through.
 *
 * The option becomes a picker cache only once the copy is done
 * ({@see copied()}), so no trip deletes it first. The copy runs when the
 * integration loads, instead of at shutdown as other migrations do, so the
 * labels are in the store before this request's tokens read them; a request
 * that finds another running the migrations leaves the copy to it.
 *
 * @package Uncanny_Automator\Integrations\Constant_Contact
 *
 * @since 8.3.0
 */
class Constant_Contact_Field_Labels_Migration extends Migration {

	/**
	 * The migration's name, as recorded once it completes.
	 *
	 * @var string
	 */
	const NAME = 'constant_contact_field_labels';

	/**
	 * The helpers.
	 *
	 * @var Constant_Contact_App_Helpers|null
	 */
	private $helpers;

	/**
	 * @param string    $name         The migration name.
	 * @param \stdClass $dependencies The integration's dependencies.
	 */
	public function __construct( $name, $dependencies ) {
		$this->name    = $name;
		$this->helpers = $dependencies->helpers ?? null;

		$this->maybe_run_migration();
	}

	/**
	 * Whether the labels kept before the label store were copied. Until then the custom-fields option is not a
	 * picker cache, so no trip can delete the only copy of them (a trip on a request that skips the copy: a
	 * targeted load, or one that found the migrations lock taken).
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public static function copied() {
		$completed = automator_get_option( self::OPTION_NAME, array() );

		return is_array( $completed ) && isset( $completed[ self::NAME ] );
	}

	/**
	 * Whether the copy can run: it needs the helpers.
	 *
	 * @return bool
	 */
	public function conditions_met() {
		return $this->helpers instanceof Constant_Contact_App_Helpers;
	}

	/**
	 * Copy the cached fields' labels, and keep the cached fields as the connection's last read (what a contact
	 * write is formatted from when a live read fails after the first trip), then never again. A copy the database
	 * refused, or whose source the database did not answer for, stays pending: the option is not a picker cache
	 * until it is done, so a later load copies it.
	 *
	 * @return void
	 */
	public function migrate() {
		try {
			$cached = automator_options()->get_option_or_fail( Constant_Contact_App_Helpers::OPTION_CUSTOM_FIELDS_REPEATER, array() );
		} catch ( \RuntimeException $e ) {
			return;
		}

		if ( is_array( $cached ) && array() !== $cached ) {
			if ( ! $this->helpers->remember_custom_field_labels( $cached ) ) {
				return;
			}
			$this->helpers->remember_last_read_custom_fields( $cached );
		}

		$this->complete();
	}
}
