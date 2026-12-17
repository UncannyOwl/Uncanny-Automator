<?php

namespace Uncanny_Automator\Integrations\Academy_Lms;

/**
 * Trait Academy_Lms_Requirements
 *
 * The setup step the Academy LMS quiz triggers share: Academy's Quizzes add-on,
 * which can be switched off on its own (R35).
 *
 * @package Uncanny_Automator
 *
 * @property Academy_Lms_Helpers $item_helpers
 *
 * @since 8.3.0
 */
trait Academy_Lms_Requirements {

	/**
	 * The Quizzes add-on turned on in Academy LMS.
	 *
	 * @since 8.3.0
	 *
	 * @return array The steps, each with its answer.
	 */
	protected function setup_requirements(): array {
		return array(
			array(
				'key'         => 'quizzes-addon',
				'description' => esc_html_x( 'Turn on the Quizzes add-on on the Academy LMS Add-ons page.', 'Academy LMS', 'uncanny-automator' ),
				'is_met'      => $this->item_helpers->is_quizzes_active(),
				'url'         => admin_url( 'admin.php?page=academy-addons' ),
			),
		);
	}
}
