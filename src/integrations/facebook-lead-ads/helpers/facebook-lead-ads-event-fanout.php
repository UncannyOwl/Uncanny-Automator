<?php
/**
 * Facebook Lead Ads Event Fanout
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Facebook_Lead_Ads;

use Uncanny_Automator\App\Integration_Catalog\App_Events\App_Event_Data;
use Uncanny_Automator\App\Integration_Catalog\App_Events\Value_Objects\App_Event_Summary;
use Uncanny_Automator\App_Integrations\App_Event_Fanout;


/**
 * Fires the Lead Ads trigger for each lead the platform delivers signed
 * (signed delivery design §7.3). An event whose lead, page or form id is not
 * a Graph id (digits) is skipped and logged.
 *
 * The platform fetches each lead from Graph once and delivers it, fields
 * included, through the site's signed inbox. Per event:
 *
 *     [
 *         'event_type'   => 'leadgen',
 *         'leadgen_id'   => '…', 'page_id' => '…', 'form_id' => '…', 'created_time' => 1759831200,
 *         'change'       => [ …Meta's change value… ],
 *         'lead'         => [ 'id', 'created_time', 'field_data' => [ [ 'name', 'values' ] ], … ],
 *     ]
 *
 * When the platform could not fetch the lead, `lead` is null and
 * `lead_error` says why (`{type, code, subcode}`): `lead_access_denied`, the
 * page will not release the lead to the app (its Leads Access Manager, say);
 * `token_rejected`, Graph refused the platform's stored token for the page.
 * The trigger still fires, with `verified_lead` null: it has no verified
 * fields, so the trigger fetches the lead with this site's own token. A
 * rejected token also owes the page's adoption, so this site's token is
 * offered to the platform ({@see Facebook_Lead_Ads_Page_Adoption::token_rejected()}).
 *
 * The delivery names the platform connection it was made for
 * (`connection_id`). It runs only when that is the connection this site holds
 * for the lead's page: an inbox row for a page this site never connected, for
 * a connection since replaced, or from a site that is not this one, runs
 * nothing and claims nothing. The connection is compared, not the row's
 * subscription flag: the platform decides who is subscribed, so a site that
 * thinks a page is not subscribed still runs a lead the platform made for
 * its connection.
 *
 * A lead is done when its recipe ran, or the connection is not this site's:
 * the site has no row for it, or the row is switched off. A database read that
 * did not answer throws, so the inbox drain marks the row failed and its sweep
 * retries it: a failed read of the connection's row is not "no row".
 *
 * The platform signs a lead only for a connection that is active and
 * subscribed there, so a local row that says otherwise (needs sign-in,
 * expired, revoked) runs the lead too: a stored token Meta rejected is an
 * account mark on the platform, not a revocation, and leads keep arriving.
 *
 * The trigger's hook gets the change value under `data.data`, and the lead
 * under `verified_lead` with `source` `platform_signed`, both at the top level
 * of the argument. The trigger runs only for that source, so nothing but this
 * path can start it, and field values are trusted from this path alone (D5).
 *
 * The change value is passed as a form POST presents it: every value a
 * string, a boolean `1` or `0`, a null left out. Saved recipes read the same
 * tokens as before.
 *
 * Each lead is claimed first ({@see Facebook_Lead_Ads_Lead_Dedup}), so a
 * lead delivered twice runs once.
 *
 * @since 8.0.0
 * @since 8.2.0 Runs only for the connection this site holds for the page.
 *
 * @package Uncanny_Automator\Integrations\Facebook_Lead_Ads
 */
final class Facebook_Lead_Ads_Event_Fanout extends App_Event_Fanout {

	/**
	 * The claim that lets a lead run once.
	 *
	 * @var Facebook_Lead_Ads_Lead_Dedup
	 */
	private $dedup;

	/**
	 * The site's platform connections for its pages.
	 *
	 * @var Facebook_Lead_Ads_Page_Connections
	 */
	private $connections;

	/**
	 * Adopts a page again when its stored token was rejected.
	 *
	 * @var Facebook_Lead_Ads_Page_Adoption
	 */
	private $adoption;

	/**
	 * Constructor.
	 *
	 * @param Facebook_Lead_Ads_Lead_Dedup       $dedup       The claim that lets a lead run once.
	 * @param Facebook_Lead_Ads_Page_Adoption    $adoption    Adopts a page again when its stored token was rejected.
	 * @param Facebook_Lead_Ads_Page_Connections $connections The site's platform connections for its pages.
	 */
	public function __construct( Facebook_Lead_Ads_Lead_Dedup $dedup, Facebook_Lead_Ads_Page_Adoption $adoption, Facebook_Lead_Ads_Page_Connections $connections ) {
		$this->dedup       = $dedup;
		$this->adoption    = $adoption;
		$this->connections = $connections;
	}

	/**
	 * Get integration slug.
	 *
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'facebook_lead_ads';
	}

	/**
	 * The integration code Facebook Lead Ads' trigger carries.
	 *
	 * @since 8.1.0
	 *
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'FACEBOOK_LEAD_ADS';
	}

	/**
	 * What a delivery says on the Logs page: its leads counted ("2 leads"),
	 * and the form each came through ("Form 1234"), once per form. Any other
	 * kind of event is counted as a change.
	 *
	 * @since 8.1.0
	 *
	 * @param array<string, mixed> $data The vendor event's data block.
	 *
	 * @return App_Event_Summary
	 */
	public function summarize( array $data ): App_Event_Summary {

		$events = App_Event_Data::events( $data );
		$leads  = 0;
		$forms  = array();

		foreach ( $events as $event ) {
			if ( 'leadgen' !== self::text( $event, 'event_type' ) ) {
				continue;
			}

			++$leads;
			$form_id = self::text( $event, 'form_id' );

			if ( '' !== $form_id ) {
				$forms[ $form_id ] = $form_id;
			}
		}

		if ( 0 === $leads ) {
			return App_Event_Data::summarize_changes( $data );
		}

		/* translators: %d: How many Facebook leads the delivery held. */
		$parts  = array( sprintf( esc_html( _nx( '%d lead', '%d leads', $leads, 'App event summary', 'uncanny-automator' ) ), $leads ) );
		$others = count( $events ) - $leads;

		if ( $others > 0 ) {
			$parts[] = App_Event_Data::changes_label( $others );
		}

		$items = array();

		foreach ( $forms as $form_id ) {
			/* translators: %s: A Facebook lead form's ID. */
			$items[] = sprintf( esc_html_x( 'Form %s', 'App event summary', 'uncanny-automator' ), $form_id );
		}

		return new App_Event_Summary( implode( ', ', $parts ), count( $events ), $items );
	}

	/**
	 * Fire the trigger for one signed lead.
	 *
	 * @param array<string, mixed> $event    One delivered event.
	 * @param array<string, mixed> $envelope The delivery, which names its connection.
	 *
	 * @return void
	 */
	protected function dispatch_event( array $event, array $envelope ): void {

		if ( 'leadgen' !== self::text( $event, 'event_type' ) ) {
			return;
		}

		if ( ! $this->has_graph_ids( $event ) ) {
			automator_log(
				'A signed Facebook lead event whose ids are not Graph ids was skipped: ' . wp_json_encode( array_intersect_key( $event, array_flip( array( 'event_id', 'leadgen_id', 'page_id', 'form_id' ) ) ) ),
				'Facebook_Lead_Ads_Event_Fanout',
				true
			);
			return;
		}

		$leadgen_id = self::text( $event, 'leadgen_id' );
		$page_id    = self::text( $event, 'page_id' );

		if ( ! $this->is_for_this_sites_connection( $page_id, self::text( $envelope, 'connection_id' ) ) ) {
			automator_log(
				'A signed Facebook lead event for a connection this site does not hold for the page was skipped: ' . wp_json_encode(
					array(
						'leadgen_id'    => $leadgen_id,
						'page_id'       => $page_id,
						'connection_id' => self::text( $envelope, 'connection_id' ),
					)
				),
				'Facebook_Lead_Ads_Event_Fanout',
				true
			);
			return;
		}

		if ( isset( $event['lead_error'] ) && is_array( $event['lead_error'] ) && 'token_rejected' === self::text( $event['lead_error'], 'type' ) ) {
			$this->adoption->token_rejected( $page_id );
		}

		if ( ! $this->dedup->claim( $leadgen_id ) ) {
			return;
		}

		$change = isset( $event['change'] ) && is_array( $event['change'] ) ? $event['change'] : array();
		$lead   = isset( $event['lead'] ) && is_array( $event['lead'] ) ? $event['lead'] : null;

		do_action(
			'automator_facebook_lead_ads_rest_api_handle_request_after',
			array(
				'data'          => array(
					'data' => self::as_posted(
						$change + array(
							'page_id'      => $page_id,
							'form_id'      => self::text( $event, 'form_id' ),
							'leadgen_id'   => $leadgen_id,
							'created_time' => self::text( $event, 'created_time' ),
						)
					),
				),
				'verified_lead' => $lead,
				'source'        => 'platform_signed',
			)
		);
	}

	/**
	 * Whether the lead is for a connection this site holds for the page: its
	 * row is active, or down here while the platform, which signed the lead,
	 * holds it active. No row, or a switched-off one, is not this site's.
	 *
	 * @param string $page_id       The lead's page.
	 * @param string $connection_id The connection the delivery names.
	 *
	 * @return bool
	 *
	 * @throws \RuntimeException When the connection's row could not be read, so the drain retries the delivery.
	 */
	private function is_for_this_sites_connection( $page_id, $connection_id ) {

		return in_array( $this->standing( $page_id, $connection_id ), array( Facebook_Lead_Ads_Page_Connections::ACTIVE, Facebook_Lead_Ads_Page_Connections::DOWN ), true );
	}

	/**
	 * Where the connection stands for the page, never taking a failed read as
	 * an answer.
	 *
	 * @param string $page_id       The lead's page.
	 * @param string $connection_id The connection the delivery names.
	 *
	 * @return string ACTIVE, DOWN, QUARANTINED or ABSENT.
	 *
	 * @throws \RuntimeException When the database did not answer, so the drain retries the delivery.
	 */
	private function standing( $page_id, $connection_id ) {

		$standing = $this->connections->standing_for_page( $page_id, $connection_id );

		if ( Facebook_Lead_Ads_Page_Connections::UNREADABLE === $standing ) {
			throw new \RuntimeException(
				sprintf(
					'The row for connection %s could not be read, so a signed Facebook lead event was left to be retried.',
					esc_html( $connection_id )
				)
			);
		}

		return $standing;
	}

	/**
	 * Whether the event's lead, page and form ids are Graph ids. The lead id
	 * reaches get_lead( int, int ) when the lead's fields are not verified.
	 *
	 * @param array<string, mixed> $event One delivered event.
	 *
	 * @return bool
	 */
	private function has_graph_ids( array $event ) {
		return Facebook_Lead_Ads_App_Helpers::is_graph_id( $event['leadgen_id'] ?? null )
			&& Facebook_Lead_Ads_App_Helpers::is_graph_id( $event['page_id'] ?? null )
			&& Facebook_Lead_Ads_App_Helpers::is_graph_id( $event['form_id'] ?? null );
	}

	/**
	 * Values as a form POST presents them: strings, booleans as `1` / `0`,
	 * nulls left out — the shape the trigger's tokens have always read.
	 *
	 * @param array<string|int, mixed> $values Decoded JSON values.
	 *
	 * @return array<string|int, mixed>
	 */
	private static function as_posted( array $values ) {

		$posted = array();

		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) ) {
				$posted[ $key ] = self::as_posted( $value );
			} elseif ( is_bool( $value ) ) {
				$posted[ $key ] = $value ? '1' : '0';
			} elseif ( is_scalar( $value ) ) {
				$posted[ $key ] = (string) $value;
			}
		}

		return $posted;
	}

	/**
	 * @param array<string, mixed> $source A decoded object.
	 * @param string               $key    The field.
	 *
	 * @return string The field as a string, '' when absent or not scalar.
	 */
	private static function text( array $source, $key ) {
		return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? trim( (string) $source[ $key ] ) : '';
	}
}
