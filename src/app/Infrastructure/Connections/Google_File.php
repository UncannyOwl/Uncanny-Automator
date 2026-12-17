<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use InvalidArgumentException;

/**
 * One Google file or folder the site's Google connections can reach, as the
 * site keeps it for the fields that pick one.
 *
 * Under `drive.file` a connection reaches only the files the person picked in
 * the platform's picker and the files an integration created, so the site
 * keeps both: a pick (`picked`) and a file a recipe made (`created`). The name
 * is plain text, so no place that prints it can run markup from a file name.
 *
 * A file moved to the trash in Google Drive is kept with the time the site
 * learned of it (`trashed_at`): no field offers it, but the site still knows
 * what it is, so a trigger watching it keeps watching until it is restored or
 * gone for good.
 *
 * @since 8.3.0
 */
final class Google_File {

	/**
	 * Picked in the platform's picker.
	 */
	public const ORIGIN_PICKED = 'picked';

	/**
	 * Made by a recipe step.
	 */
	public const ORIGIN_CREATED = 'created';

	/**
	 * @var string
	 */
	private $id;

	/**
	 * @var string
	 */
	private $name;

	/**
	 * @var string
	 */
	private $mime_type;

	/**
	 * @var string
	 */
	private $url;

	/**
	 * @var string
	 */
	private $origin;

	/**
	 * @var int
	 */
	private $added_at;

	/**
	 * @var int
	 */
	private $trashed_at;

	/**
	 * @param string $id        Google's file id.
	 * @param string $name      The file's name.
	 * @param string $mime_type Google's type for the file; '' when not known.
	 * @param string $url       The file's link; '' when not known.
	 * @param string $origin    {@see self::ORIGIN_PICKED} or {@see self::ORIGIN_CREATED}.
	 * @param int    $added_at   When the site learned of it, as a Unix time.
	 * @param int    $trashed_at When the site learned it was moved to the trash, as a Unix time; 0 when it is not in the trash.
	 *
	 * @throws InvalidArgumentException When the id, the name or the origin is not one.
	 */
	public function __construct( string $id, string $name, string $mime_type, string $url, string $origin, int $added_at, int $trashed_at = 0 ) {

		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]+$/', $id ) ) {
			throw new InvalidArgumentException( 'A Google file id holds only letters, digits, "-" and "_".' );
		}

		$name = sanitize_text_field( $name );

		if ( '' === $name ) {
			throw new InvalidArgumentException( 'A Google file needs its name.' );
		}

		if ( self::ORIGIN_PICKED !== $origin && self::ORIGIN_CREATED !== $origin ) {
			throw new InvalidArgumentException( sprintf( 'A Google file was picked or created, not "%s".', esc_html( $origin ) ) );
		}

		if ( $added_at < 0 || $trashed_at < 0 ) {
			throw new InvalidArgumentException( 'A Google file cannot be added or trashed before 1970.' );
		}

		$this->id         = $id;
		$this->name       = $name;
		$this->mime_type  = sanitize_mime_type( $mime_type );
		$this->url        = esc_url_raw( $url, array( 'https' ) );
		$this->origin     = $origin;
		$this->added_at   = $added_at;
		$this->trashed_at = $trashed_at;
	}

	/**
	 * A file as the platform's picker reports it (`id`, `name`, `mime_type`, `url`), picked now.
	 *
	 * @param array<string, mixed> $file The picker's entry.
	 * @param int                  $now  The Unix time now.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the entry is not a file.
	 */
	public static function picked( array $file, int $now ): self {
		return self::from_entry( $file, self::ORIGIN_PICKED, $now );
	}

	/**
	 * A file a recipe step made, from its id, name, type and link, made now.
	 *
	 * @param array<string, mixed> $file `id`, `name`, `mime_type`, `url`.
	 * @param int                  $now  The Unix time now.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the entry is not a file.
	 */
	public static function created( array $file, int $now ): self {
		return self::from_entry( $file, self::ORIGIN_CREATED, $now );
	}

	/**
	 * A file as the site keeps it (`id` and the fields {@see self::to_array()} writes).
	 *
	 * @param array<string, mixed> $stored The stored entry.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the entry is not a file.
	 */
	public static function from_array( array $stored ): self {

		return new self(
			self::text( $stored, 'id' ),
			self::text( $stored, 'name' ),
			self::text( $stored, 'mime_type' ),
			self::text( $stored, 'url' ),
			self::text( $stored, 'origin' ),
			isset( $stored['added_at'] ) && is_int( $stored['added_at'] ) ? $stored['added_at'] : 0,
			isset( $stored['trashed_at'] ) && is_int( $stored['trashed_at'] ) && 0 < $stored['trashed_at'] ? $stored['trashed_at'] : 0
		);
	}

	/**
	 * @return string Google's file id.
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * @return string The file's name, plain text.
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * @return string Google's type for the file; '' when not known.
	 */
	public function mime_type(): string {
		return $this->mime_type;
	}

	/**
	 * @return string The file's link; '' when not known.
	 */
	public function url(): string {
		return $this->url;
	}

	/**
	 * @return string {@see self::ORIGIN_PICKED} or {@see self::ORIGIN_CREATED}.
	 */
	public function origin(): string {
		return $this->origin;
	}

	/**
	 * @return int When the site learned of it, as a Unix time.
	 */
	public function added_at(): int {
		return $this->added_at;
	}

	/**
	 * Whether it is in the trash: no field offers it.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function is_trashed(): bool {
		return 0 < $this->trashed_at;
	}

	/**
	 * Whether the person picked it.
	 *
	 * @return bool
	 */
	public function is_picked(): bool {
		return self::ORIGIN_PICKED === $this->origin;
	}

	/**
	 * Whether it is a folder.
	 *
	 * @return bool
	 */
	public function is_folder(): bool {
		return Google_Account_Apps::FOLDER_MIME_TYPE === $this->mime_type;
	}

	/**
	 * The same file learned of again: a pick of a file a recipe made makes it
	 * picked; a newer name, type or link replaces the old one; it keeps the time
	 * the site first learned of it. It is in the trash only when the newer entry
	 * is: a file picked or made again is out of it.
	 *
	 * @param self $again The same file, learned of again.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the files are not the same.
	 */
	public function merged_with( self $again ): self {

		if ( $again->id !== $this->id ) {
			throw new InvalidArgumentException( 'Only the same Google file merges.' );
		}

		return new self(
			$this->id,
			$again->name,
			'' !== $again->mime_type ? $again->mime_type : $this->mime_type,
			'' !== $again->url ? $again->url : $this->url,
			$this->is_picked() || $again->is_picked() ? self::ORIGIN_PICKED : self::ORIGIN_CREATED,
			min( $this->added_at, $again->added_at ),
			$again->trashed_at
		);
	}

	/**
	 * The same file under a new name, as Google answers after a rename; everything else stays.
	 *
	 * @since 8.3.0
	 *
	 * @param string $name The new name.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the name is empty.
	 */
	public function with_name( string $name ): self {

		return new self( $this->id, $name, $this->mime_type, $this->url, $this->origin, $this->added_at, $this->trashed_at );
	}

	/**
	 * The same file in the trash since `$now`; one already there keeps the time it went.
	 *
	 * @since 8.3.0
	 *
	 * @param int $now The Unix time now.
	 *
	 * @return self
	 */
	public function in_trash( int $now ): self {

		return new self( $this->id, $this->name, $this->mime_type, $this->url, $this->origin, $this->added_at, $this->is_trashed() ? $this->trashed_at : max( 1, $now ) );
	}

	/**
	 * The same file taken out of the trash.
	 *
	 * @since 8.3.0
	 *
	 * @return self
	 */
	public function out_of_trash(): self {

		return new self( $this->id, $this->name, $this->mime_type, $this->url, $this->origin, $this->added_at );
	}

	/**
	 * The file as the site keeps it; `trashed_at` only while it is in the trash.
	 *
	 * @return array{id: string, name: string, mime_type: string, url: string, origin: string, added_at: int, trashed_at?: int}
	 */
	public function to_array(): array {

		$stored = array(
			'id'        => $this->id,
			'name'      => $this->name,
			'mime_type' => $this->mime_type,
			'url'       => $this->url,
			'origin'    => $this->origin,
			'added_at'  => $this->added_at,
		);

		if ( $this->is_trashed() ) {
			$stored['trashed_at'] = $this->trashed_at;
		}

		return $stored;
	}

	/**
	 * A file of an entry from the picker or a step.
	 *
	 * @param array<string, mixed> $file   The entry.
	 * @param string               $origin Its origin.
	 * @param int                  $now    The Unix time now.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the entry is not a file.
	 */
	private static function from_entry( array $file, string $origin, int $now ): self {

		return new self(
			self::text( $file, 'id' ),
			self::text( $file, 'name' ),
			self::text( $file, 'mime_type' ),
			self::text( $file, 'url' ),
			$origin,
			$now
		);
	}

	/**
	 * A string field of an entry; '' when it is missing or not a string.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param string               $key   The field.
	 *
	 * @return string
	 */
	private static function text( array $entry, string $key ): string {
		return isset( $entry[ $key ] ) && is_string( $entry[ $key ] ) ? $entry[ $key ] : '';
	}
}
