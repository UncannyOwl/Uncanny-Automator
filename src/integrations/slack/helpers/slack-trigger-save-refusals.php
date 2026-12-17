<?php
/**
 * Slack Trigger Save Refusals
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

/**
 * Refuses to save a Slack trigger that could never run with the listening
 * switches as they are, and says which switch to turn on (the lead,
 * 2026-11-27): a message trigger while neither message switch is on, or while
 * the one its channel needs is off (the channel's privacy as the site last
 * read it, or Slack when that list doesn't name it); with one message switch
 * on, a channel whose privacy can't be read, alike every time; a reaction trigger while Reactions is off; a channel-join
 * trigger while People joining channels is off; a file trigger while Files shared is off; a new-member trigger
 * while New people joining is off; a new-channel trigger while New channels is off; and a mention-or-keyword trigger with
 * neither a mention nor a keyword, which would be "A message is posted". The
 * builder's save, the Agent's save tools and every other trigger save ask
 * through `automator_item_save_refusals`, as Google Sheets' key check does, and
 * a recipe's publish asks the same of each live trigger (a new-member trigger
 * has no field, so its add is no save). A value that is missing is the field checks' job, never refused here.
 *
 * Switches turned off after a trigger was saved are told on the settings
 * page, on the channel's row.
 *
 * @since 8.3.0
 */
final class Slack_Trigger_Save_Refusals {

	/** @var Slack_Listening */
	private $listening;

	/** @var callable( string ): string */
	private $privacy;

	/**
	 * @param Slack_Listening|null $listening What the site listens to.
	 * @param callable|null        $privacy   Returns a channel's privacy, read from Slack when the site's list doesn't name it: `public`, `private` or ''.
	 */
	public function __construct( $listening = null, $privacy = null ) {
		$this->listening = $listening ?? new Slack_Listening();
		$this->privacy   = $privacy ?? static function ( $channel ) {
			return ( new Slack_App_Helpers( Slack_Integration::get_config() ) )->channel_privacy_now( $channel );
		};
	}

	/**
	 * Listen to the save check of every trigger and action.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'automator_item_save_refusals', array( $this, 'refuse' ), 10, 4 );
	}

	/**
	 * The refusals a save already has, plus Slack's for one of its triggers.
	 *
	 * @param mixed  $refusals  Option code => message.
	 * @param string $item_type 'trigger' or 'action'.
	 * @param string $item_code The item's code.
	 * @param mixed  $values    The field values the save would store.
	 *
	 * @return mixed
	 */
	public function refuse( $refusals, $item_type, $item_code, $values ) {
		if ( 'trigger' !== $item_type || ! is_array( $refusals ) || ! is_array( $values ) ) {
			return $refusals;
		}

		$refusal = $this->refusal( (string) $item_code, $values );
		if ( null !== $refusal ) {
			$refusals[ $refusal[0] ] = wp_specialchars_decode( $refusal[1], ENT_QUOTES );
		}

		return $refusals;
	}

	/**
	 * The field and the sentence a trigger's save is refused with, or null.
	 *
	 * @param string $code   The trigger's code.
	 * @param array  $values The field values the save would store.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private function refusal( $code, array $values ) {
		switch ( $code ) {
			case 'SLACK_MESSAGE_MENTION_KEYWORD':
				// Neither field is required alone; the trigger needs one of the two.
				if ( array() === Slack_App_Helpers::keywords_of( $values['SLACK_KEYWORDS'] ?? '' ) && array() === Slack_App_Helpers::mentions_of( $values['SLACK_MENTIONS'] ?? '' ) ) {
					return array( 'SLACK_KEYWORDS', esc_html_x( 'Choose a person to mention or add a keyword, then save this trigger.', 'Slack', 'uncanny-automator' ) );
				}
				return $this->message_refusal( $values );
			case 'SLACK_MESSAGE_POSTED':
				return $this->message_refusal( $values );
			case 'SLACK_REACTION_ADDED':
				return $this->listening->is_on( 'reactions' ) ? null : array( 'SLACKCHANNEL', $this->turn_on( array( 'reactions' ) ) );
			case 'SLACK_CHANNEL_JOINED':
				return $this->listening->is_on( 'channel_joins' ) ? null : array( 'SLACKCHANNEL', $this->turn_on( array( 'channel_joins' ) ) );
			case 'SLACK_FILE_SHARED':
				return $this->listening->is_on( 'file_shares' ) ? null : array( 'SLACKCHANNEL', $this->turn_on( array( 'file_shares' ) ) );
			case 'SLACK_PERSON_JOINED':
				return $this->listening->is_on( 'new_people' ) ? null : array( 'SLACK_WORKSPACE', $this->turn_on( array( 'new_people' ) ) );
			case 'SLACK_CHANNEL_CREATED':
				return $this->listening->is_on( 'new_channels' ) ? null : array( 'SLACK_NEW_CHANNEL', $this->turn_on( array( 'new_channels' ) ) );
		}

		return null;
	}

	/**
	 * A message trigger's refusal: the message switch its channel needs is off.
	 *
	 * @param array $values The field values the save would store.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private function message_refusal( array $values ) {
		$channel = is_string( $values['SLACKCHANNEL'] ?? null ) ? trim( $values['SLACKCHANNEL'] ) : '';
		$privacy = '' !== $channel ? (string) ( $this->privacy )( $channel ) : '';

		if ( 'public' === $privacy && ! $this->listening->is_on( 'public_messages' ) ) {
			return array( 'SLACKCHANNEL', $this->turn_on( array( 'public_messages' ) ) );
		}
		if ( 'private' === $privacy && ! $this->listening->is_on( 'private_messages' ) ) {
			return array( 'SLACKCHANNEL', $this->turn_on( array( 'private_messages' ) ) );
		}
		if ( array() === $this->listening->message_kinds() ) {
			return array( 'SLACKCHANNEL', $this->turn_on( array( 'public_messages', 'private_messages' ) ) );
		}
		if ( '' !== $channel && '' === $privacy && 2 > count( $this->listening->message_kinds() ) ) {
			// One kind on, and which one the channel needs can't be read: refused alike every time.
			return array( 'SLACKCHANNEL', esc_html_x( 'Automator couldn’t check whether this channel is public or private. Refresh the channels on the Slack settings page, then save this trigger.', 'Slack', 'uncanny-automator' ) );
		}

		return null;
	}

	/**
	 * Which switch to turn on, and where.
	 *
	 * @param string[] $switches Keys of Slack_Listening::OPTIONS; two are "one or the other".
	 *
	 * @return string
	 */
	private function turn_on( array $switches ) {
		$labels = Slack_Listening::labels();
		$named  = array_map(
			static function ( $key ) use ( $labels ) {
				return '“' . $labels[ $key ] . '”';
			},
			$switches
		);

		if ( 1 < count( $named ) ) {
			/* translators: 1: A switch on the Slack settings page, 2: another */
			return sprintf( esc_html_x( 'Turn on %1$s or %2$s on the Slack settings page, then save this trigger.', 'Slack', 'uncanny-automator' ), $named[0], $named[1] );
		}

		/* translators: %s: A switch on the Slack settings page, e.g. “Reactions” */
		return sprintf( esc_html_x( 'Turn on %s on the Slack settings page, then save this trigger.', 'Slack', 'uncanny-automator' ), $named[0] );
	}
}
