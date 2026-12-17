<?php

namespace Uncanny_Automator\Integrations\Optinmonster;

use OMAPI;
use Uncanny_Automator\Recipe\Abstract_Helpers;

/**
 * Class Optinmonster_Helpers
 *
 * The site's OptinMonster campaigns, as the "Show a campaign" action offers and checks them.
 *
 * @package Uncanny_Automator
 */
class Optinmonster_Helpers extends Abstract_Helpers {

	/**
	 * The campaigns the action can show, by title: every campaign that is switched on and is not inline.
	 *
	 * @return array<int, array{value: string, text: string}> Each campaign's slug and title.
	 */
	public function get_campaigns() {

		$options = array();

		foreach ( $this->campaigns() as $campaign ) {

			if ( 'inline' === $campaign->campaign_type ) {
				continue;
			}

			if ( false === $campaign->enabled ) {
				continue;
			}

			$options[] = array(
				'value' => $campaign->post_name,
				'text'  => $campaign->post_title,
			);
		}

		usort(
			$options,
			static function ( $a, $b ) {
				return strcmp( $a['text'], $b['text'] );
			}
		);

		return $options;
	}

	/**
	 * Whether the site has this campaign and it is switched on.
	 *
	 * @param string $campaign_id The campaign's slug.
	 *
	 * @return bool
	 */
	public function campaign_is_active( $campaign_id ) {

		foreach ( $this->campaigns() as $campaign ) {

			if ( $campaign_id === $campaign->post_name ) {
				return false !== $campaign->enabled;
			}
		}

		return false;
	}

	/**
	 * The action's campaign picker.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_campaigns_strict( $request ): array {

		if ( ! class_exists( OMAPI::class ) ) {
			return $this->remote_data_error( esc_html_x( 'Activate the OptinMonster plugin to load campaigns.', 'OptinMonster', 'uncanny-automator' ) );
		}

		return $this->remote_data_success( $this->get_campaigns() );
	}

	/**
	 * The site's campaigns, as the OptinMonster plugin lists them. The plugin answers false for a site with
	 * none.
	 *
	 * @return object[] Campaign posts, each with `campaign_type` and `enabled`.
	 */
	protected function campaigns(): array {

		$campaigns = OMAPI::get_instance()->get_campaigns();

		return is_array( $campaigns ) ? $campaigns : array();
	}
}
