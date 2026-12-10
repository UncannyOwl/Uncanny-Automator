<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Recipe_Builder\Recipe\Template_Library;

use Uncanny_Automator\App\Infrastructure\Template_Library\Template_Library_Client;
use Uncanny_Automator\App\Integration_Catalog\Dependency\Dependencies_Resolver;
use Uncanny_Automator\App\Integration_Catalog\Dependency\Dependency_Context;
use Uncanny_Automator\App\Integration_Catalog\Scope_Tag\License_Tag_Catalog;
use Uncanny_Automator\App\Integration_Catalog\Services\Integration_Query_Service;
use Closure;
use WP_Error;

/**
 * Projects the upstream template feed (v2 cards) into the strict FE contract.
 *
 * A card already names its tier, integrations and block types; this
 * service turns the tier into a license tag (License_Tag_Catalog), collapses
 * per-site usability into the single `dependencies_met` boolean via the
 * catalog's setup-dependency resolution (plugin chains installed + apps
 * connected; tier/credits entitlements ride on `tags`, never here). Every card
 * in the feed is shown: what a template needs from a newer Automator is told
 * by the builder's dependency checks, not by the library. Categories come from
 * the feed index, headed by the "All templates" entry the library's menu
 * expects, each listing the templates it holds. The feed is converted a
 * page at a time (stream_feed() returns a Template_Feed_Stream), so the list
 * response can be sent as it is built; get_feed() reads it to the end.
 */
final class Template_Feed_Service {

	/**
	 * Slug of the "All templates" category the FE's menu and filter look for.
	 *
	 * @var string
	 */
	const ALL_CATEGORY_SLUG = 'all';

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Upstream client.
	 *
	 * @var Template_Library_Client
	 */
	private $client;

	/**
	 * Integration catalog query service.
	 *
	 * @var Integration_Query_Service
	 */
	private $query_service;

	/**
	 * Catalog dependency resolver (plugin-chain + account + license state).
	 *
	 * @var Dependencies_Resolver
	 */
	private $dependencies_resolver;

	/**
	 * Per-request memo of code => usable checks.
	 *
	 * @var array<string,bool>
	 */
	private $usable_memo = array();

	/**
	 * Per-instance memo of tier => license tags.
	 *
	 * @since 8.2.0
	 *
	 * @var array<string,array<int,array<string,string>>>
	 */
	private $license_tags_memo = array();

	/**
	 * Lazy-default constructor injection (Rule 9c). The resolver default
	 * mirrors Integration_Scope_Resolver's own construction.
	 *
	 * @param Template_Library_Client|null   $client                Upstream client.
	 * @param Integration_Query_Service|null $query_service         Catalog query service.
	 * @param Dependencies_Resolver|null     $dependencies_resolver Catalog dependency resolver.
	 */
	public function __construct(
		?Template_Library_Client $client = null,
		?Integration_Query_Service $query_service = null,
		?Dependencies_Resolver $dependencies_resolver = null
	) {
		$this->client                = $client ?? Template_Library_Client::instance();
		$this->query_service         = $query_service ?? Integration_Query_Service::get_instance();
		$this->dependencies_resolver = $dependencies_resolver ?? new Dependencies_Resolver( new Dependency_Context() );
	}

	/**
	 * Shared-instance accessor.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * The enriched feed in the exact FE contract shape, read from stream_feed() to the end.
	 *
	 * @since 8.2.0 Built from stream_feed().
	 *
	 * @return array{templates: array<int,array<string,mixed>>, categories: array<int,array<string,mixed>>}|WP_Error
	 */
	public function get_feed() {
		$stream = $this->stream_feed();
		if ( is_wp_error( $stream ) ) {
			return $stream;
		}

		$templates = array();
		foreach ( $stream->pages() as $read_page ) {
			foreach ( $read_page() as $template ) {
				$templates[] = $template;
			}
		}

		return array(
			'templates'  => $templates,
			'categories' => $stream->categories(),
		);
	}

	/**
	 * The enriched feed a feed page at a time, or the feed's failure, returned before any page is read.
	 *
	 * The stream's pages return the templates in the template contract shape; its categories are the
	 * categories with the templates each holds. Template_Feed_Stream
	 * holds the rules for reading them.
	 *
	 * @since 8.2.0
	 *
	 * @return Template_Feed_Stream|WP_Error
	 */
	public function stream_feed() {
		$feed = $this->client->get_feed_pages();
		if ( is_wp_error( $feed ) ) {
			return $feed;
		}

		return new Template_Feed_Stream(
			$feed['pages'],
			$feed['categories'],
			Closure::fromCallable( array( $this, 'project_template' ) ),
			Closure::fromCallable( array( $this, 'categories' ) )
		);
	}

	/**
	 * The categories in the FE contract: "All templates" first, then each index category with the shown templates it holds.
	 *
	 * @since 8.2.0
	 *
	 * @param array<int,array<string,mixed>> $categories  Index categories.
	 * @param array<int,array<int,int>>      $in_category Category id => ids of the shown templates in it.
	 * @param int                            $shown       How many templates are shown.
	 * @return array<int,array<string,mixed>>
	 */
	private function categories( array $categories, array $in_category, int $shown ): array {
		$projected = array(
			array(
				'id'           => -1,
				'name'         => esc_html_x( 'All templates', 'Template library', 'uncanny-automator' ),
				'slug'         => self::ALL_CATEGORY_SLUG,
				'count'        => $shown,
				'template_ids' => array(),
			),
		);
		foreach ( $categories as $category ) {
			$projected[] = $this->project_category( $category, $in_category[ (int) ( $category['id'] ?? 0 ) ] ?? array() );
		}

		return $projected;
	}

	/**
	 * Project one card to the template contract.
	 *
	 * @param array<string,mixed> $card Feed card.
	 * @return array<string,mixed>
	 */
	private function project_template( array $card ): array {
		$codes = array_values( array_map( 'strval', (array) ( $card['integrations'] ?? array() ) ) );

		return array(
			'id'                => (int) ( $card['id'] ?? 0 ),
			'title'             => (string) ( $card['title'] ?? '' ),
			'description'       => (string) ( $card['description'] ?? '' ),
			'tags'              => $this->license_tags( (string) ( $card['tier'] ?? 'lite' ) ),
			'integration_codes' => $codes,
			'dependencies_met'  => $this->dependencies_met( $codes ),
			'priority'          => (int) ( $card['priority'] ?? 0 ),
			'blocks'            => array_values( array_map( 'strval', (array) ( $card['blocks'] ?? array() ) ) ),
		);
	}

	/**
	 * License display tags for a card's tier, built once per tier. Free (`lite`) templates get [].
	 *
	 * @since 8.2.0 Built once per tier.
	 *
	 * @param string $tier lite, pro-basic, pro-plus or pro-elite.
	 * @return array<int,array<string,string>>
	 */
	private function license_tags( string $tier ): array {
		if ( ! array_key_exists( $tier, $this->license_tags_memo ) ) {
			$tag                              = License_Tag_Catalog::for_tier( $tier );
			$this->license_tags_memo[ $tier ] = null === $tag ? array() : array( $tag );
		}

		return $this->license_tags_memo[ $tier ];
	}

	/**
	 * True when every integration code is usable on this site.
	 *
	 * @param array<int,string> $codes Integration codes.
	 * @return bool
	 */
	private function dependencies_met( array $codes ): bool {
		foreach ( $codes as $code ) {
			if ( ! $this->is_integration_usable( $code ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether one integration is usable on this site, per the catalog's
	 * setup-dependency resolution (plugin installation chains + app
	 * connection; license entitlements excluded — they ride on `tags`).
	 * Codes the catalog does not know are never usable.
	 *
	 * @param string $code Integration code (e.g. "WC").
	 * @return bool
	 */
	private function is_integration_usable( string $code ): bool {
		if ( array_key_exists( $code, $this->usable_memo ) ) {
			return $this->usable_memo[ $code ];
		}

		$integration = $this->query_service->get_integration( $code );
		if ( null === $integration ) {
			$this->usable_memo[ $code ] = false;
			return $this->usable_memo[ $code ];
		}

		$dependencies = $this->dependencies_resolver->resolve_integration_setup_dependencies( $integration );

		$this->usable_memo[ $code ] = ! empty( $dependencies['all_met'] );
		return $this->usable_memo[ $code ];
	}

	/**
	 * Project one index category to the five-key contract, with the shown templates it holds.
	 *
	 * @param array<string,mixed> $category     Index category.
	 * @param array<int,int>      $template_ids Shown templates in it.
	 * @return array<string,mixed>
	 */
	private function project_category( array $category, array $template_ids ): array {
		return array(
			'id'           => (int) ( $category['id'] ?? 0 ),
			'name'         => (string) ( $category['name'] ?? '' ),
			'slug'         => (string) ( $category['slug'] ?? '' ),
			'count'        => count( $template_ids ),
			'template_ids' => $template_ids,
		);
	}
}
