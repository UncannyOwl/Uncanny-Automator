<?php

namespace Uncanny_Automator\Integrations\Facebook_Lead_Ads;

use Uncanny_Automator\App_Integrations\App_Webhooks;

/**
 * Facebook Lead Ads Webhooks
 *
 * The site takes no lead from a request. Leads reach it only through the
 * Automator platform's signed delivery
 * ({@see Facebook_Lead_Ads_Event_Fanout}), so this class registers no route.
 *
 * What it still answers for:
 * - the address the platform's sign-in asks for (`user_api_url`), and the one
 *   it names in its own messages (`site_url`). The platform requires one; the
 *   route behind it no longer exists, so a request to it is a 404;
 * - the hook the trigger listens on;
 * - whether the platform delivers this integration's triggers, which the
 *   settings notice for a local site reads.
 *
 * @since 8.0.0
 * @since 8.2.0 Registers no route and handles no request.
 *
 * @package Uncanny_Automator\Integrations\Facebook_Lead_Ads
 */
class Facebook_Lead_Ads_Webhooks extends App_Webhooks {

	/**
	 * Lead Ads' leads reach a site through the Automator platform's signed
	 * delivery, never from Meta directly.
	 *
	 * @return bool
	 */
	public function is_platform_delivered() {
		return true;
	}

	/**
	 * REST namespace of the address the platform's sign-in asks for.
	 *
	 * @var string
	 */
	const LEGACY_REST_NAMESPACE = 'automator/v1';

	/**
	 * Path of the address the platform's sign-in asks for.
	 *
	 * @var string
	 */
	const LEGACY_ROUTE_BASE = '/integration/facebook-lead-ads';

	/**
	 * The hook the trigger listens on.
	 *
	 * @var string
	 */
	const TRIGGER_ACTION_NAME = 'automator_facebook_lead_ads_rest_api_handle_request_after';

	/**
	 * The address the platform's sign-in asks for. No route serves it.
	 *
	 * @return string
	 */
	public function get_webhook_url() {
		return rest_url( self::LEGACY_REST_NAMESPACE . self::LEGACY_ROUTE_BASE );
	}

	/**
	 * No framework webhook is registered.
	 *
	 * @return bool
	 */
	public function should_register_webhooks() {
		return false;
	}
}
