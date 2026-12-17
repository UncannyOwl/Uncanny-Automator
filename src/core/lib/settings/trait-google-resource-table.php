<?php
namespace Uncanny_Automator\Settings;

use Uncanny_Automator\App_Integrations\App_Resource_Use;
use Uncanny_Automator\App_Integrations\Trigger_Item_State;

/**
 * Google_Resource_Table
 *
 * The one renderer of the item lists on the Google suite's settings pages: Sheets' spreadsheets, Calendar's calendars,
 * Drive's files and folders, Docs' documents, Slides' presentations, Forms' forms, and the actions list of Meet, Gmail
 * and Contacts. A page builds one config for each list (a "cohort"); this draws, for each:
 *
 * - a header: the title with how many items it holds, a sentence, and the list's buttons (a picker, a refresh);
 * - the items in collapsible groups by state, in one table: "Needs attention" (a trigger can't watch it, or it must be
 *   picked again; open), "In use" (a live recipe uses it; open) and "Not used yet" (closed). A group says once what
 *   holds for all its rows; a row's own problem is the row's description;
 * - for each item: its name (with a kind chip, and a line under it), the live actions that use it (Actions), what its
 *   triggers say (Trigger: a chip and how many live triggers), the recipes behind both (Used by, the first 50 and the
 *   exact count) and a Remove button. The Trigger column is left out where the app offers no triggers, and Actions
 *   where the cohort names no actions.
 *
 * A cohort is an array:
 *
 *     id          string   Unique on the page; prefixes its group ids.
 *     title       string   The header's title.
 *     description string   The header's sentence; none by default.
 *     buttons     callable Prints the header's buttons; none by default.
 *     column      string   The first column's header (Spreadsheet, Calendar, File, ...).
 *     icon        string   An integration icon code shown before each name; none by default.
 *     items       array    The items, each an array: `id`, `name`; `kind` (a chip beside the name), `sub` (a line
 *                          under it), `note` (the row's description), `trigger` (what trigger_item_states() says of
 *                          it), `attention` (true: the row needs attention), `remove` (false for a row with no
 *                          Remove, or an array of `heading` and `content` that words its confirmation), `button`
 *                          (true: the row shows the cohort's button).
 *     actions     array    The app's actions that store an item: code => `label`, `meta`
 *                          ({@see App_Resource_Use::for_items()}). None: no Actions column.
 *     codes       array    For an app with no item to list (Meet, Gmail, Contacts): the items are its actions, code
 *                          => short name, and a row says which recipes use the action.
 *     triggers    bool     Whether the app offers triggers: the Trigger column.
 *     remove      array    The Remove button: `action` (the settings action it posts), and the default `heading`,
 *                          `content` and `button` of its confirmation. None: no Remove column.
 *     button      array    A button the rows that ask for it show (Slack's Join): `action` (the settings action it
 *                          posts with the row's id), `label`, and `color` and `icon` when not the defaults. None: no
 *                          column.
 *     empty       array    What to show while there is no item: `heading`, `content`, `type`.
 *     sentences   array    The sentence of the Needs attention group, by the states it holds (`revoked`, `problem`,
 *                          `again`); one the cohort names replaces the default, and '' says nothing. The In use and
 *                          Not used yet groups say nothing: their headings are enough.
 *
 * A class that uses this also uses Premium_Integration_Templating_Helpers (the table, the header) and calls
 * output_google_resource_cohort() for each cohort. An app with triggers gives each item its `trigger` through
 * google_resource_items(), from App_Trigger_Settings::trigger_item_states().
 *
 * @package Uncanny_Automator\Settings
 *
 * @since 8.3.0
 */
trait Google_Resource_Table {

	/**
	 * Draw one cohort: its header, then its table, or what it says while it holds nothing.
	 *
	 * @param array $cohort The cohort.
	 *
	 * @return void
	 */
	protected function output_google_resource_cohort( array $cohort ) {
		$cohort = $this->google_resource_cohort_defaults( $cohort );

		$this->output_cohort_header(
			array(
				'title'       => $cohort['title'],
				'count'       => count( $cohort['items'] ),
				'description' => $cohort['description'],
				'buttons'     => $cohort['buttons'],
			)
		);

		if ( array() === $cohort['items'] ) {
			if ( array() !== $cohort['empty'] ) {
				$this->alert_html(
					array(
						'type'    => $cohort['empty']['type'] ?? 'warning',
						'heading' => $cohort['empty']['heading'] ?? '',
						'content' => $cohort['empty']['content'] ?? '',
						'class'   => 'uap-spacing-bottom',
					)
				);
			}
			return;
		}

		$table = $this->google_resource_table( $cohort );

		$this->output_grouped_settings_table( $table['columns'], $table['data'], $table['groups'] );
	}

	/**
	 * A cohort's items with what the app's triggers say of each, and, while Enable triggers is on, a row for each
	 * watched target no item answers to (a sheet the account has not linked, a file no list holds any more), so what the
	 * page said of it stays said.
	 *
	 * @param array         $items  The cohort's items, each with its `id`.
	 * @param array         $states What trigger_item_states() says, by item id.
	 * @param callable|null $claims Whether the cohort draws a state no item answers to; by default it does. It gets
	 *                              the state, with its `kind`.
	 *
	 * @return array
	 */
	protected function google_resource_items( array $items, array $states, $claims = null ) {
		$known = array();
		foreach ( $items as $index => $item ) {
			$id = (string) $item['id'];
			if ( isset( $states[ $id ] ) ) {
				$items[ $index ]['trigger'] = $states[ $id ];
			}
			$known[ $id ] = true;
		}

		foreach ( $states as $id => $state ) {
			$id = (string) $id;
			// While Enable triggers is off nothing is said of a target no list holds: its row would only say it is off.
			if ( isset( $known[ $id ] ) || Trigger_Item_State::OFF === $state['state'] || ( null !== $claims && ! $claims( $state ) ) ) {
				continue;
			}

			$items[] = array(
				'id'      => $id,
				'name'    => $state['name'],
				'kind'    => 'folder' === $state['kind'] ? esc_html_x( 'Folder', 'Google file', 'uncanny-automator' ) : '',
				'trigger' => $state,
				'remove'  => false,
			);
		}

		return $items;
	}

	/**
	 * The cohort of an app with no item to list: its actions, each with the live recipes that use it.
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, string> $codes The app's action codes, each with its short name.
	 *
	 * @return array
	 */
	protected function google_actions_cohort( array $codes ) {
		$items = array();
		foreach ( $codes as $code => $label ) {
			$items[] = array(
				'id'   => (string) $code,
				'name' => $label,
			);
		}

		return array(
			'id'     => 'actions',
			'title'  => esc_html_x( 'Actions in use', 'Google file', 'uncanny-automator' ),
			'column' => esc_html_x( 'Action', 'Google file', 'uncanny-automator' ),
			'items'  => $items,
			'codes'  => $codes,
		);
	}

	/**
	 * A cohort's columns, rows and groups, as the grouped table takes them.
	 *
	 * @param array $cohort The cohort.
	 *
	 * @return array{columns: array, data: array, groups: array}
	 */
	protected function google_resource_table( array $cohort ) {
		$cohort = $this->google_resource_cohort_defaults( $cohort );

		$ids      = array_map( 'strval', array_column( $cohort['items'], 'id' ) );
		$triggers = array();
		foreach ( $cohort['items'] as $item ) {
			$triggers[ (string) $item['id'] ] = (array) ( $item['trigger']['recipes'] ?? array() );
		}

		$uses = array() !== $cohort['codes']
			? ( new App_Resource_Use() )->for_codes( $cohort['codes'] )
			: ( new App_Resource_Use() )->for_items( $cohort['actions'], $ids, $triggers );

		$data = array();
		foreach ( $cohort['items'] as $item ) {
			$data[] = $this->google_resource_row( $cohort, $item, $uses[ (string) $item['id'] ] );
		}

		return array(
			'columns' => $this->google_resource_columns( $cohort ),
			'data'    => $data,
			'groups'  => $this->google_resource_groups( $cohort, $cohort['items'], $uses ),
		);
	}

	/**
	 * A cohort with every key it may leave out.
	 *
	 * @param array $cohort The cohort.
	 *
	 * @return array
	 */
	private function google_resource_cohort_defaults( array $cohort ) {
		return $cohort + array(
			'description' => '',
			'buttons'     => null,
			'column'      => esc_html_x( 'Name', 'Google file', 'uncanny-automator' ),
			'icon'        => '',
			'items'       => array(),
			'actions'     => array(),
			'codes'       => array(),
			'triggers'    => false,
			'remove'      => array(),
			'button'      => array(),
			'empty'       => array(),
			'sentences'   => array(),
		);
	}

	/**
	 * The table's columns.
	 *
	 * @param array $cohort The cohort.
	 *
	 * @return array<int, array{key: string, header: string}>
	 */
	private function google_resource_columns( array $cohort ) {
		$columns = array(
			array(
				'key'    => 'name',
				'header' => $cohort['column'],
			),
		);

		if ( array() !== $cohort['actions'] ) {
			$columns[] = array(
				'key'    => 'actions',
				'header' => esc_html_x( 'Actions', 'Google file', 'uncanny-automator' ),
			);
		}

		if ( $cohort['triggers'] ) {
			$columns[] = array(
				'key'    => 'trigger',
				'header' => esc_html_x( 'App events', 'Google file', 'uncanny-automator' ),
			);
		}

		$columns[] = array(
			'key'    => 'used_by',
			'header' => esc_html_x( 'Used by', 'Google file', 'uncanny-automator' ),
		);

		if ( array() !== $cohort['button'] ) {
			$columns[] = array(
				'key'    => 'button',
				'header' => '',
			);
		}

		if ( array() !== $cohort['remove'] ) {
			$columns[] = array(
				'key'    => 'remove',
				'header' => '',
			);
		}

		return $columns;
	}

	/**
	 * One item's row.
	 *
	 * @param array $cohort The cohort.
	 * @param array $item   The item.
	 * @param array $resource_use What App_Resource_Use says of it.
	 *
	 * @return array
	 */
	private function google_resource_row( array $cohort, array $item, array $resource_use ) {
		$columns = array( 'name' => $this->google_resource_name_cell( $cohort, $item ) );

		if ( array() !== $cohort['actions'] ) {
			$columns['actions'] = $this->google_resource_actions_cell( $cohort, $resource_use );
		}

		if ( $cohort['triggers'] ) {
			$columns['trigger'] = $this->google_resource_trigger_cell( $item, $resource_use );
		}

		$columns['used_by'] = $this->google_resource_used_by_cell( $resource_use );

		if ( array() !== $cohort['button'] ) {
			$columns['button'] = $this->google_resource_button_cell( $cohort, $item );
		}

		if ( array() !== $cohort['remove'] ) {
			$columns['remove'] = $this->google_resource_remove_cell( $cohort, $item );
		}

		$row = array(
			'id'      => (string) $item['id'],
			'columns' => $columns,
		);

		$description = $this->google_resource_description( $item );
		if ( '' !== $description ) {
			$row['description'] = $description;
		}

		return $row;
	}

	/**
	 * The name cell: the cohort's icon, the name, its kind as a chip, and a line under it.
	 *
	 * @param array $cohort The cohort.
	 * @param array $item   The item.
	 *
	 * @return array
	 */
	private function google_resource_name_cell( array $cohort, array $item ) {
		$options = array();

		if ( '' !== $cohort['icon'] ) {
			$options[] = array(
				'type' => 'icon',
				'data' => array( 'integration' => $cohort['icon'] ),
			);
		}

		$options[] = array(
			'type' => 'text',
			'data' => esc_html( (string) $item['name'] ),
		);

		if ( ! empty( $item['kind'] ) ) {
			$options[] = array(
				'type' => 'chip',
				'data' => array(
					'label' => (string) $item['kind'],
					'color' => 'neutral',
				),
			);
		}

		if ( ! empty( $item['sub'] ) ) {
			$options[] = array(
				'type' => 'text',
				'data' => esc_html( (string) $item['sub'] ),
			);
		}

		return array( 'options' => $options );
	}

	/**
	 * The Actions cell: each action that uses the item, with how many of its actions do.
	 *
	 * @param array $cohort The cohort.
	 * @param array $resource_use What App_Resource_Use says of the item.
	 *
	 * @return array
	 */
	private function google_resource_actions_cell( array $cohort, array $resource_use ) {
		$options = array();

		foreach ( $cohort['actions'] as $code => $action ) {
			$count = (int) ( $resource_use['actions'][ $code ] ?? 0 );
			if ( 0 === $count ) {
				continue;
			}

			$options[] = array(
				'type' => 'text',
				'data' => esc_html( 1 < $count ? sprintf( '%1$s ×%2$d', $action['label'], $count ) : (string) $action['label'] ),
			);
		}

		if ( array() === $options ) {
			$options[] = array(
				'type' => 'text',
				'data' => esc_html_x( 'No action uses it', 'Google file', 'uncanny-automator' ),
			);
		}

		return array(
			'options' => $options,
			'layout'  => 'vertical',
		);
	}

	/**
	 * The Trigger cell: the chip of the item's trigger state, and how many live triggers it has.
	 *
	 * @param array $item The item.
	 * @param array $resource_use What App_Resource_Use says of the item.
	 *
	 * @return array
	 */
	private function google_resource_trigger_cell( array $item, array $resource_use ) {
		$options = array();
		$chip    = Trigger_Item_State::chip( $this->google_resource_state( $item ) );

		if ( null !== $chip ) {
			$data = $chip;
			// The chip's tooltip is plain text: the platform's sentence about the target, when it only says it is watched.
			$tip = wp_specialchars_decode( (string) ( $item['trigger']['tooltip'] ?? '' ), ENT_QUOTES );
			if ( '' !== $tip ) {
				$data['tooltip'] = $tip;
			}

			$options[] = array(
				'type' => 'chip',
				'data' => $data,
			);
		}

		$count = (int) $resource_use['triggers'];
		if ( 0 < $count ) {
			$options[] = array(
				'type' => 'text',
				// translators: %d: How many triggers use the resource.
				'data' => esc_html( sprintf( _n( '%d trigger', '%d triggers', $count, 'uncanny-automator' ), $count ) ),
			);
		}

		if ( array() === $options ) {
			$options[] = array(
				'type' => 'text',
				'data' => '—',
			);
		}

		return array(
			'options' => $options,
			'layout'  => 'vertical',
		);
	}

	/**
	 * The Used by cell: the first recipes that use the item, and how many there are.
	 *
	 * @param array $resource_use What App_Resource_Use says of the item.
	 *
	 * @return array
	 */
	private function google_resource_used_by_cell( array $resource_use ) {
		if ( 0 === (int) $resource_use['total'] ) {
			return array(
				'options' => array(
					array(
						'type' => 'text',
						'data' => '—',
					),
				),
			);
		}

		$data = array(
			'recipes' => $resource_use['recipes'],
			'total'   => (int) $resource_use['total'],
		);
		if ( '' !== $resource_use['more_url'] ) {
			$data['more_url'] = $resource_use['more_url'];
		}

		return array(
			'options' => array(
				array(
					'type' => 'recipes',
					'data' => $data,
				),
			),
		);
	}

	/**
	 * The Remove cell: the button that takes the item off the list, after asking.
	 *
	 * @param array $cohort The cohort.
	 * @param array $item   The item.
	 *
	 * @return array
	 */
	private function google_resource_remove_cell( array $cohort, array $item ) {
		if ( false === ( $item['remove'] ?? true ) ) {
			return array( 'options' => array() );
		}

		$words = array_merge( $cohort['remove'], is_array( $item['remove'] ?? null ) ? $item['remove'] : array() );

		return array(
			'options' => array(
				array(
					'type' => 'button',
					'data' => array(
						'type'                      => 'submit',
						'name'                      => 'automator_action',
						'value'                     => $cohort['remove']['action'],
						'row-submission'            => true,
						'label'                     => esc_html_x( 'Remove', 'Google file', 'uncanny-automator' ),
						'size'                      => 'small',
						'color'                     => 'danger',
						'needs-confirmation'        => true,
						'confirmation-heading'      => $words['heading'] ?? '',
						'confirmation-content'      => $words['content'] ?? '',
						'confirmation-button-label' => $words['button'] ?? esc_html_x( 'Remove', 'Google file', 'uncanny-automator' ),
						'icon'                      => 'trash',
					),
				),
			),
		);
	}

	/**
	 * The cohort's button, on a row that asks for it; nothing on any other row.
	 *
	 * @since 8.3.0
	 *
	 * @param array $cohort The cohort.
	 * @param array $item   The item.
	 *
	 * @return array
	 */
	private function google_resource_button_cell( array $cohort, array $item ) {
		if ( empty( $item['button'] ) ) {
			return array( 'options' => array() );
		}

		return array(
			'options' => array(
				array(
					'type' => 'button',
					'data' => array(
						'type'           => 'submit',
						'name'           => 'automator_action',
						'value'          => (string) $cohort['button']['action'],
						'row-submission' => true,
						'label'          => (string) $cohort['button']['label'],
						'size'           => 'small',
						'color'          => (string) ( $cohort['button']['color'] ?? 'secondary' ),
						'icon'           => (string) ( $cohort['button']['icon'] ?? 'plus' ),
					),
				),
			),
		);
	}

	/**
	 * The sentence about one row: its own note, then what each watched target of it says that is more than "watching".
	 *
	 * @param array $item The item.
	 *
	 * @return string
	 */
	private function google_resource_description( array $item ) {
		$sentences = array();

		if ( ! empty( $item['note'] ) ) {
			$sentences[] = (string) $item['note'];
		}

		$lines = (array) ( $item['trigger']['lines'] ?? array() );
		foreach ( $lines as $line ) {
			$sentences[] = 1 < count( $lines ) && '' !== (string) $line[0] ? sprintf( '%1$s: %2$s', $line[0], $line[1] ) : (string) $line[1];
		}

		return implode( ' ', $sentences );
	}

	/**
	 * The state of an item's triggers, as its chip shows it.
	 *
	 * @param array $item The item.
	 *
	 * @return string One of Trigger_Item_State's states.
	 */
	private function google_resource_state( array $item ) {
		return (string) ( $item['trigger']['state'] ?? Trigger_Item_State::NONE );
	}

	/**
	 * The groups, by state: Needs attention, In use, Not used yet. A group with no row is left out. Needs attention
	 * carries the `attention` tone, which the list draws (with its rows' notes) as needing attention.
	 *
	 * @param array $cohort The cohort.
	 * @param array $items  The items.
	 * @param array $uses   What App_Resource_Use says, by item id.
	 *
	 * @return array<int, array{id: string, heading: string, description?: string, open: bool, tone?: string, rows: string[]}>
	 */
	private function google_resource_groups( array $cohort, array $items, array $uses ) {
		$by = array(
			'attention' => array(),
			'in_use'    => array(),
			'unused'    => array(),
		);

		foreach ( $items as $item ) {
			$id    = (string) $item['id'];
			$state = $this->google_resource_state( $item );

			if ( ! empty( $item['attention'] ) || Trigger_Item_State::needs_attention( $state ) ) {
				$by['attention'][] = $item;
			} elseif ( 0 < (int) $uses[ $id ]['total'] || 0 < (int) $uses[ $id ]['action_total'] ) {
				$by['in_use'][] = $item;
			} else {
				$by['unused'][] = $item;
			}
		}

		$headings = array(
			'attention' => array( esc_html_x( 'Needs attention', 'Google file', 'uncanny-automator' ), true ),
			'in_use'    => array( esc_html_x( 'In use', 'Google file', 'uncanny-automator' ), true ),
			'unused'    => array( esc_html_x( 'Not used yet', 'Google file', 'uncanny-automator' ), false ),
		);

		$groups = array();
		foreach ( $by as $name => $group_items ) {
			if ( array() === $group_items ) {
				continue;
			}

			$group = array(
				'id'      => $cohort['id'] . '-' . str_replace( '_', '-', $name ),
				'heading' => $headings[ $name ][0],
			);

			// What holds for every row of a group is said once, and only Needs attention says anything.
			$description = 'attention' === $name ? $this->google_resource_attention_sentence( $cohort, $group_items ) : '';
			if ( '' !== $description ) {
				$group['description'] = $description;
			}

			$group['open'] = $headings[ $name ][1];
			if ( 'attention' === $name ) {
				$group['tone'] = 'attention';
			}
			$group['rows'] = array_map( 'strval', array_column( $group_items, 'id' ) );

			$groups[] = $group;
		}

		return $groups;
	}

	/**
	 * What holds for every row that needs attention, said once, by the states the group holds.
	 *
	 * @param array $cohort The cohort.
	 * @param array $items  The group's items.
	 *
	 * @return string
	 */
	private function google_resource_attention_sentence( array $cohort, array $items ) {
		$sentences = $cohort['sentences'];
		$present   = array();

		foreach ( $items as $item ) {
			$state = $this->google_resource_state( $item );
			if ( ! empty( $item['trigger']['revoked'] ) ) {
				$present['revoked'] = true;
			} elseif ( Trigger_Item_State::PROBLEM === $state ) {
				$present['problem'] = true;
			} elseif ( Trigger_Item_State::AGAIN === $state ) {
				$present['again'] = true;
			}
		}

		$parts = array();
		foreach ( array( 'revoked', 'problem', 'again' ) as $key ) {
			if ( isset( $present[ $key ] ) ) {
				$parts[] = $sentences[ $key ] ?? ( 'problem' === $key ? esc_html_x( 'Each row says what to fix.', 'Google file', 'uncanny-automator' ) : '' );
			}
		}

		return wp_specialchars_decode( implode( ' ', array_filter( $parts ) ), ENT_QUOTES );
	}
}
