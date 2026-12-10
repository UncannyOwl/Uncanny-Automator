<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Recipe_Builder\Recipe\Template_Library;

use LogicException;

/**
 * One reading of the template feed, a page at a time.
 *
 * pages() hands out one reader per feed page. Reading a page reads its cards, turns each into a template and
 * returns them, keeping none of the page's cards or templates, so only one page of the library is in memory at
 * once. What the categories need is kept as the pages are read: how many templates are shown and the ids of the
 * shown templates in each category. categories() returns the categories once every page has been read. Pages are
 * read once each, in feed order; a page read out of turn or twice, or the categories read early, throws, so a
 * partial or reordered feed is never returned.
 *
 * @since 8.2.0
 */
final class Template_Feed_Stream {

	/**
	 * One reader per feed page, in feed order; each returns that page's cards.
	 *
	 * @since 8.2.0
	 *
	 * @var array<int,callable>
	 */
	private $card_readers;

	/**
	 * The feed index's categories.
	 *
	 * @since 8.2.0
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private $index_categories;

	/**
	 * Turns a card into its template: function ( array $card ): array.
	 *
	 * @since 8.2.0
	 *
	 * @var callable
	 */
	private $to_template;

	/**
	 * Builds the categories: function ( array $index_categories, array $in_category, int $shown ): array.
	 *
	 * @since 8.2.0
	 *
	 * @var callable
	 */
	private $to_categories;

	/**
	 * How many pages have been read, which is also the number of the page to read next.
	 *
	 * @since 8.2.0
	 *
	 * @var int
	 */
	private $pages_read = 0;

	/**
	 * How many templates the pages read so far returned.
	 *
	 * @since 8.2.0
	 *
	 * @var int
	 */
	private $shown = 0;

	/**
	 * Category id => ids of the shown templates in it, from the pages read so far.
	 *
	 * @since 8.2.0
	 *
	 * @var array<int,array<int,int>>
	 */
	private $in_category = array();

	/**
	 * One reading of the feed.
	 *
	 * @since 8.2.0
	 *
	 * @param array<int,callable>            $card_readers     One reader per feed page, in feed order; each returns that page's cards.
	 * @param array<int,array<string,mixed>> $index_categories The feed index's categories.
	 * @param callable                       $to_template      function ( array $card ): array. The card as a template.
	 * @param callable                       $to_categories    function ( array $index_categories, array $in_category, int $shown ): array.
	 */
	public function __construct( array $card_readers, array $index_categories, callable $to_template, callable $to_categories ) {
		$this->card_readers     = array_values( $card_readers );
		$this->index_categories = $index_categories;
		$this->to_template      = $to_template;
		$this->to_categories    = $to_categories;
	}

	/**
	 * One reader per feed page, in feed order. Each returns that page's templates. They are called once each, in order.
	 *
	 * @since 8.2.0
	 *
	 * @return array<int,\Closure> Each: function (): array<int,array<string,mixed>>, throwing LogicException when called
	 *                             out of turn or a second time.
	 */
	public function pages(): array {
		$pages = array();
		foreach ( array_keys( $this->card_readers ) as $number ) {
			$pages[] = function () use ( $number ): array {
				return $this->read_page( $number );
			};
		}

		return $pages;
	}

	/**
	 * The categories, built from the index's categories and the shown templates of every page.
	 *
	 * @since 8.2.0
	 *
	 * @return array<int,array<string,mixed>>
	 * @throws LogicException Until every page has been read.
	 */
	public function categories(): array {
		if ( count( $this->card_readers ) !== $this->pages_read ) {
			throw new LogicException( 'The categories are read once every feed page has been read.' );
		}

		return ( $this->to_categories )( $this->index_categories, $this->in_category, $this->shown );
	}

	/**
	 * Read one page: its cards as templates, and note each template's categories.
	 *
	 * @since 8.2.0
	 *
	 * @param int $number The page's place in the feed, from 0.
	 * @return array<int,array<string,mixed>>
	 * @throws LogicException When the page is not the next one to read.
	 */
	private function read_page( int $number ): array {
		if ( $this->pages_read !== $number ) {
			throw new LogicException( 'The feed pages are read once each, in feed order.' );
		}
		++$this->pages_read;

		$templates = array();
		foreach ( ( $this->card_readers[ $number ] )() as $card ) {
			$templates[] = ( $this->to_template )( $card );
			foreach ( (array) ( $card['categories'] ?? array() ) as $category_id ) {
				$this->in_category[ (int) $category_id ][] = (int) ( $card['id'] ?? 0 );
			}
		}
		$this->shown += count( $templates );

		return $templates;
	}
}
