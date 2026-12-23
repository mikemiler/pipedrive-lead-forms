<?php
/**
 * Form custom post type and field editor meta box.
 *
 * @package PipedriveLeadForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the pdlead_form CPT and the field configuration meta box.
 */
class Pdlead_Form_CPT {

	const META_FIELDS             = '_pdlead_fields';
	const META_SUCCESS_MSG        = '_pdlead_success_message';
	const META_ERROR_MSG          = '_pdlead_error_message';
	const META_VALIDATION_MSG     = '_pdlead_validation_message';
	const META_SENDING_MSG        = '_pdlead_sending_message';
	const META_BUTTON_TEXT        = '_pdlead_button_text';
	const META_SELECT_PLACEHOLDER = '_pdlead_select_placeholder';

	/**
	 * Design key of the form. Empty means the default from the settings.
	 */
	const META_DESIGN = '_pdlead_design';

	/**
	 * Whether the form sends to Pipedrive: '1' or '0'. Missing means on, so
	 * forms created before the switch existed keep sending.
	 */
	const META_PIPEDRIVE = '_pdlead_pipedrive';

	/**
	 * Prefix of map_to values that target a Pipedrive organization field; the
	 * field code follows, e.g. "org_field:website".
	 */
	const ORG_FIELD_PREFIX = 'org_field:';

	/**
	 * Prefix of map_to values that target a Pipedrive lead custom field; the
	 * field code follows, e.g. "lead_field:abc123".
	 */
	const LEAD_FIELD_PREFIX = 'lead_field:';

	/**
	 * Reserved payload key holding the cookie values of a submission. No form
	 * field may use it as its key. The value predates the generic cookie
	 * naming and is kept so stored submissions stay readable.
	 */
	const COOKIES_KEY = '_tracking';

	/**
	 * Supported field types.
	 *
	 * @return array
	 */
	public static function field_types() {
		return array(
			'text'     => __( 'Text', 'pipedrive-lead-forms' ),
			'email'    => __( 'Email', 'pipedrive-lead-forms' ),
			'tel'      => __( 'Phone', 'pipedrive-lead-forms' ),
			'textarea' => __( 'Textarea', 'pipedrive-lead-forms' ),
			'select'   => __( 'Select', 'pipedrive-lead-forms' ),
			'checkbox' => __( 'Checkbox', 'pipedrive-lead-forms' ),
			'consent'  => __( 'Consent checkbox', 'pipedrive-lead-forms' ),
			'file'     => __( 'File Upload', 'pipedrive-lead-forms' ),
			'hidden'   => __( 'Hidden (fixed value)', 'pipedrive-lead-forms' ),
			'cookie'   => __( 'Cookie value', 'pipedrive-lead-forms' ),
			'modified' => __( 'Page last modified (hidden)', 'pipedrive-lead-forms' ),
			'html'     => __( 'Text block (HTML)', 'pipedrive-lead-forms' ),
		);
	}

	/**
	 * Supported Pipedrive mapping targets.
	 *
	 * @return array
	 */
	public static function map_targets() {
		return array(
			'none'        => __( 'Do not send to Pipedrive', 'pipedrive-lead-forms' ),
			'person_name' => __( 'Person: Name', 'pipedrive-lead-forms' ),
			'email'       => __( 'Person: Email', 'pipedrive-lead-forms' ),
			'phone'       => __( 'Person: Phone', 'pipedrive-lead-forms' ),
			'org_name'    => __( 'Organization: Name', 'pipedrive-lead-forms' ),
			'lead_title'  => __( 'Lead: Title', 'pipedrive-lead-forms' ),
			'note'        => __( 'Lead: Note', 'pipedrive-lead-forms' ),
			'file'        => __( 'Lead: File attachment', 'pipedrive-lead-forms' ),
			'consent'     => __( 'Consent (not sent)', 'pipedrive-lead-forms' ),
		);
	}

	/**
	 * Whether a map_to value is a well-formed organization field target.
	 *
	 * @param string $map Mapping target.
	 * @return bool
	 */
	public static function is_org_field_target( $map ) {
		return 1 === preg_match( '/^' . preg_quote( self::ORG_FIELD_PREFIX, '/' ) . '[A-Za-z0-9_]+$/', (string) $map );
	}

	/**
	 * Whether a map_to value is a well-formed lead field target.
	 *
	 * @param string $map Mapping target.
	 * @return bool
	 */
	public static function is_lead_field_target( $map ) {
		return 1 === preg_match( '/^' . preg_quote( self::LEAD_FIELD_PREFIX, '/' ) . '[A-Za-z0-9_]+$/', (string) $map );
	}

	/**
	 * Whether a field type takes its value on the server instead of from the
	 * visitor. Such fields are never rendered and never required.
	 *
	 * @param string $type Field type.
	 * @return bool
	 */
	public static function is_server_value_type( $type ) {
		return in_array( $type, array( 'hidden', 'cookie', 'modified' ), true );
	}

	/**
	 * Date a published page was last saved, in the site's time zone. Formatted
	 * as Y-m-d, the format Pipedrive date fields accept.
	 *
	 * @param int $page_id Page ID.
	 * @return string Date, '' when the page is missing or not published.
	 */
	public static function page_modified_date( $page_id ) {
		// Without an ID WordPress would fall back to the current global post.
		if ( $page_id <= 0 || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}
		return (string) get_post_modified_time( 'Y-m-d', false, $page_id );
	}

	/**
	 * Parse the Options column of a Select field.
	 *
	 * Entries are comma separated. "Label|value" shows Label and submits
	 * value, as in Contact Form 7; an entry without a pipe is its own value.
	 *
	 * @param string $raw Options column.
	 * @return array Label keyed by value, in the admin's order.
	 */
	public static function select_choices( $raw ) {
		$choices = array();
		foreach ( explode( ',', (string) $raw ) as $entry ) {
			$parts = array_map( 'trim', explode( '|', $entry, 2 ) );
			$value = isset( $parts[1] ) && '' !== $parts[1] ? $parts[1] : $parts[0];
			if ( '' === $value ) {
				continue;
			}
			$choices[ $value ] = '' !== $parts[0] ? $parts[0] : $value;
		}
		return $choices;
	}

	/**
	 * Whether a form sends its submissions to Pipedrive.
	 *
	 * @param int $post_id Form post ID.
	 * @return bool
	 */
	public static function pipedrive_enabled( $post_id ) {
		return '0' !== get_post_meta( $post_id, self::META_PIPEDRIVE, true );
	}

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . PDLEAD_CPT, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ) );
		add_filter( 'manage_' . PDLEAD_CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . PDLEAD_CPT . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
	}

	/**
	 * Register the custom post type.
	 */
	public static function register() {
		register_post_type(
			PDLEAD_CPT,
			array(
				'labels'              => array(
					'name'          => __( 'Lead Forms', 'pipedrive-lead-forms' ),
					'singular_name' => __( 'Lead Form', 'pipedrive-lead-forms' ),
					'add_new_item'  => __( 'Add New Lead Form', 'pipedrive-lead-forms' ),
					'edit_item'     => __( 'Edit Lead Form', 'pipedrive-lead-forms' ),
					'menu_name'     => __( 'Pipedrive Leads', 'pipedrive-lead-forms' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'menu_icon'           => 'dashicons-feedback',
				'menu_position'       => 26,
				'supports'            => array( 'title' ),
				// Forms carry the Pipedrive mapping, so only administrators may
				// manage them, like the plugin settings.
				'capability_type'     => 'post',
				'capabilities'        => array(
					'edit_posts'             => 'manage_options',
					'edit_others_posts'      => 'manage_options',
					'edit_published_posts'   => 'manage_options',
					'edit_private_posts'     => 'manage_options',
					'publish_posts'          => 'manage_options',
					'read_private_posts'     => 'manage_options',
					'delete_posts'           => 'manage_options',
					'delete_others_posts'    => 'manage_options',
					'delete_published_posts' => 'manage_options',
					'delete_private_posts'   => 'manage_options',
					'create_posts'           => 'manage_options',
				),
				'map_meta_cap'        => true,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'show_in_rest'        => false,
			)
		);
	}

	/**
	 * Admin list columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		// The outputs go right after the title.
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['pdlead_outputs'] = __( 'Outputs', 'pipedrive-lead-forms' );
			}
		}
		$out['pdlead_shortcode'] = __( 'Shortcode', 'pipedrive-lead-forms' );
		return $out;
	}

	/**
	 * Render the shortcode column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function column_content( $column, $post_id ) {
		if ( 'pdlead_shortcode' === $column ) {
			echo '<code>[pdlead_form id="' . esc_attr( $post_id ) . '"]</code>';
		} elseif ( 'pdlead_outputs' === $column ) {
			self::render_outputs( $post_id );
		}
	}

	/**
	 * Render one badge per active output of a form.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function render_outputs( $post_id ) {
		$emails  = Pdlead_Notifier::get( $post_id, self::get_fields( $post_id ) );
		$outputs = array(
			__( 'Email to us', 'pipedrive-lead-forms' )      => ! empty( $emails['admin']['enabled'] ),
			__( 'Email to visitor', 'pipedrive-lead-forms' ) => ! empty( $emails['user']['enabled'] ),
			__( 'Pipedrive', 'pipedrive-lead-forms' )        => self::pipedrive_enabled( $post_id ),
			__( 'Endpoint', 'pipedrive-lead-forms' )         => Pdlead_Webhook::is_enabled( $post_id ),
		);

		$badges = array();
		foreach ( array_keys( array_filter( $outputs ) ) as $label ) {
			$badges[] = '<span class="pdlead-badge pdlead-badge-output">' . esc_html( $label ) . '</span>';
		}
		if ( ! $badges ) {
			echo '<span aria-hidden="true">-</span><span class="screen-reader-text">' . esc_html__( 'No output active', 'pipedrive-lead-forms' ) . '</span>';
			return;
		}
		echo implode( ' ', $badges ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each badge is escaped above.
	}

	/**
	 * Enqueue the styles on the form list and the editor, and the editor
	 * script on the edit screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function enqueue_admin( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || PDLEAD_CPT !== $screen->post_type ) {
			return;
		}
		if ( 'edit.php' === $hook ) {
			wp_enqueue_style( 'pdlead-admin', PDLEAD_URL . 'assets/admin.css', array(), PDLEAD_VERSION );
			return;
		}
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'pdlead-admin', PDLEAD_URL . 'assets/admin.css', array(), PDLEAD_VERSION );
		wp_enqueue_script( 'pdlead-admin-forms', PDLEAD_URL . 'assets/admin-forms.js', array( 'jquery-ui-sortable' ), PDLEAD_VERSION, true );
	}

	/**
	 * Register the meta box.
	 */
	public static function add_meta_box() {
		add_meta_box(
			'pdlead_fields_box',
			__( 'Form Fields', 'pipedrive-lead-forms' ),
			array( __CLASS__, 'render_meta_box' ),
			PDLEAD_CPT,
			'normal',
			'high'
		);
		add_meta_box(
			'pdlead_design_box',
			__( 'Design', 'pipedrive-lead-forms' ),
			array( __CLASS__, 'render_design_box' ),
			PDLEAD_CPT,
			'side'
		);
	}

	/**
	 * Get the design chosen for a form, or '' for the default from the settings.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_design( $post_id ) {
		return (string) get_post_meta( $post_id, self::META_DESIGN, true );
	}

	/**
	 * Render the design box. It is saved with the field editor, under its nonce.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_design_box( $post ) {
		Pdlead_Admin_Settings::render_design_choices( 'pdlead_design', self::get_design( $post->ID ), true );
		echo '<p class="description">' . esc_html__( 'The additional CSS from the settings applies to every design.', 'pipedrive-lead-forms' ) . '</p>';
	}

	/**
	 * Get the stored fields for a form.
	 *
	 * @param int $post_id Post ID.
	 * @return array[]
	 */
	public static function get_fields( $post_id ) {
		$raw = get_post_meta( $post_id, self::META_FIELDS, true );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		return $raw;
	}

	/**
	 * Get the form specific success message, or '' when none is set.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_success_message( $post_id ) {
		return (string) get_post_meta( $post_id, self::META_SUCCESS_MSG, true );
	}

	/**
	 * Get the form specific error message, or '' when none is set.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_error_message( $post_id ) {
		return (string) get_post_meta( $post_id, self::META_ERROR_MSG, true );
	}

	/**
	 * Get the form specific validation message, or '' when none is set.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_validation_message( $post_id ) {
		return (string) get_post_meta( $post_id, self::META_VALIDATION_MSG, true );
	}

	/**
	 * Get the form specific sending message, or '' when none is set.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_sending_message( $post_id ) {
		return (string) get_post_meta( $post_id, self::META_SENDING_MSG, true );
	}

	/**
	 * Get the form specific submit button text, or '' when none is set.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_button_text( $post_id ) {
		return (string) get_post_meta( $post_id, self::META_BUTTON_TEXT, true );
	}

	/**
	 * Get the form specific dropdown placeholder text, or '' when none is set.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_select_placeholder( $post_id ) {
		return (string) get_post_meta( $post_id, self::META_SELECT_PLACEHOLDER, true );
	}

	/**
	 * Render the field editor meta box.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'pdlead_save_fields', 'pdlead_fields_nonce' );

		$fields    = self::get_fields( $post->ID );
		$client    = new Pdlead_Pipedrive_Client();
		$pd_fields = array(
			'org'  => $client->get_organization_fields(),
			'lead' => $client->get_lead_fields(),
		);
		if ( empty( $fields ) ) {
			// Sensible starter set for a new form.
			$fields = array(
				array(
					'key'      => 'name',
					'label'    => __( 'Name', 'pipedrive-lead-forms' ),
					'type'     => 'text',
					'required' => 'yes',
					'map_to'   => 'person_name',
				),
				array(
					'key'      => 'email',
					'label'    => __( 'Email', 'pipedrive-lead-forms' ),
					'type'     => 'email',
					'required' => 'yes',
					'map_to'   => 'email',
				),
				array(
					'key'      => 'message',
					'label'    => __( 'Message', 'pipedrive-lead-forms' ),
					'type'     => 'textarea',
					'required' => 'no',
					'map_to'   => 'note',
				),
			);
		}

		echo '<p class="description">' . esc_html__( 'Define the fields shown in the form and how each maps to Pipedrive. At least one field should map to Person: Email.', 'pipedrive-lead-forms' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Organization fields are only sent when a field maps to Organization: Name. For Pipedrive choice fields use a Select field whose options match the Pipedrive option labels. Values Pipedrive cannot accept, and all values when an organization with the same name already exists, are added to the lead note instead.', 'pipedrive-lead-forms' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Lead fields are the custom fields leads share with deals in Pipedrive. Values Pipedrive cannot accept are added to the lead note instead.', 'pipedrive-lead-forms' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'For Select fields, separate options with commas. To show a different text than the submitted value, write Label|value, e.g. "United for Children|unicef".', 'pipedrive-lead-forms' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'For Hidden fields, enter the fixed value in the Options / value column. For Cookie value fields, pick the cookie to read from the suggestions (the cookies listed in the settings) or type any other cookie name. Both are added on the server at submission and never shown to the visitor.', 'pipedrive-lead-forms' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'A Page last modified field sends the date the selected page was last saved, e.g. your terms and conditions, as YYYY-MM-DD. It is read at submission and never shown to the visitor.', 'pipedrive-lead-forms' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'A Text block shows formatted text between the fields and submits nothing. Its label is optional, only visible here and never shown to the visitor.', 'pipedrive-lead-forms' ) . '</p>';
		if ( null === $pd_fields['org'] || null === $pd_fields['lead'] ) {
			echo '<p class="description">' . esc_html__( 'Pipedrive organization or lead fields could not be loaded. Save a valid API token and run "Test Pipedrive connection" in the settings to map form fields to them.', 'pipedrive-lead-forms' ) . '</p>';
		}

		echo '<table class="widefat pdlead-fields-table" id="pdlead-fields-table"><thead><tr>';
		echo '<th class="pdlead-handle-col"><span class="screen-reader-text">' . esc_html__( 'Reorder', 'pipedrive-lead-forms' ) . '</span></th>';
		echo '<th>' . esc_html__( 'Label', 'pipedrive-lead-forms' ) . '</th>';
		echo '<th>' . esc_html__( 'Key', 'pipedrive-lead-forms' ) . '</th>';
		echo '<th>' . esc_html__( 'Type', 'pipedrive-lead-forms' ) . '</th>';
		echo '<th>' . esc_html__( 'Required', 'pipedrive-lead-forms' ) . '</th>';
		echo '<th>' . esc_html__( 'Options / value', 'pipedrive-lead-forms' ) . '</th>';
		echo '<th>' . esc_html__( 'Maps to', 'pipedrive-lead-forms' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		foreach ( $fields as $field ) {
			self::render_field_row( $field, $pd_fields );
		}

		echo '</tbody></table>';

		echo '<datalist id="pdlead-cookie-names">';
		foreach ( Pdlead_Settings::cookie_names() as $cookie_name ) {
			echo '<option value="' . esc_attr( $cookie_name ) . '"></option>';
		}
		echo '</datalist>';

		echo '<p><button type="button" class="button" id="pdlead-add-field">' . esc_html__( 'Add field', 'pipedrive-lead-forms' ) . '</button></p>';

		// Form specific submission messages. Leaving a field empty falls back to
		// the built-in default. HTML links are allowed, like in the consent text.
		$success_message    = self::get_success_message( $post->ID );
		$error_message      = self::get_error_message( $post->ID );
		$validation_message = self::get_validation_message( $post->ID );
		$sending_message    = self::get_sending_message( $post->ID );
		$button_text        = self::get_button_text( $post->ID );
		$select_placeholder = self::get_select_placeholder( $post->ID );

		echo '<h2 class="pdlead-messages-title">' . esc_html__( 'Submission messages', 'pipedrive-lead-forms' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Shown to the visitor around submitting the form. Leave empty to use the default text. HTML links are allowed in the messages.', 'pipedrive-lead-forms' ) . '</p>';

		echo '<p><label for="pdlead-button-text"><strong>' . esc_html__( 'Button text', 'pipedrive-lead-forms' ) . '</strong></label><br />';
		echo '<input type="text" id="pdlead-button-text" name="pdlead_button_text" class="widefat" value="' . esc_attr( $button_text ) . '" placeholder="' . esc_attr__( 'Send', 'pipedrive-lead-forms' ) . '" /></p>';

		echo '<p><label for="pdlead-select-placeholder"><strong>' . esc_html__( 'Dropdown placeholder', 'pipedrive-lead-forms' ) . '</strong></label><br />';
		echo '<input type="text" id="pdlead-select-placeholder" name="pdlead_select_placeholder" class="widefat" value="' . esc_attr( $select_placeholder ) . '" placeholder="' . esc_attr__( 'Please choose', 'pipedrive-lead-forms' ) . '" /></p>';

		echo '<p><label for="pdlead-success-message"><strong>' . esc_html__( 'Success message', 'pipedrive-lead-forms' ) . '</strong></label><br />';
		echo '<textarea id="pdlead-success-message" name="pdlead_success_message" rows="2" class="widefat" placeholder="' . esc_attr__( 'Thank you. Your message has been sent.', 'pipedrive-lead-forms' ) . '">' . esc_textarea( $success_message ) . '</textarea></p>';

		echo '<p><label for="pdlead-validation-message"><strong>' . esc_html__( 'Validation message', 'pipedrive-lead-forms' ) . '</strong></label><br />';
		echo '<textarea id="pdlead-validation-message" name="pdlead_validation_message" rows="2" class="widefat" placeholder="' . esc_attr__( 'Please complete all required fields correctly.', 'pipedrive-lead-forms' ) . '">' . esc_textarea( $validation_message ) . '</textarea></p>';

		echo '<p><label for="pdlead-error-message"><strong>' . esc_html__( 'General error message', 'pipedrive-lead-forms' ) . '</strong></label><br />';
		echo '<textarea id="pdlead-error-message" name="pdlead_error_message" rows="2" class="widefat" placeholder="' . esc_attr__( 'Something went wrong. Please try again.', 'pipedrive-lead-forms' ) . '">' . esc_textarea( $error_message ) . '</textarea></p>';

		echo '<p><label for="pdlead-sending-message"><strong>' . esc_html__( 'Sending message', 'pipedrive-lead-forms' ) . '</strong></label><br />';
		echo '<textarea id="pdlead-sending-message" name="pdlead_sending_message" rows="2" class="widefat" placeholder="' . esc_attr__( 'Sending...', 'pipedrive-lead-forms' ) . '">' . esc_textarea( $sending_message ) . '</textarea></p>';

		// Hidden template row used by the repeater script.
		echo '<script type="text/html" id="pdlead-field-template">';
		self::render_field_row( array(), $pd_fields );
		echo '</script>';
	}

	/**
	 * Render a single editable field row.
	 *
	 * @param array $field     Field data.
	 * @param array $pd_fields Pipedrive fields ( org, lead ), each null when unavailable.
	 */
	private static function render_field_row( $field, $pd_fields ) {
		$field = wp_parse_args(
			$field,
			array(
				'label'        => '',
				'key'          => '',
				'type'         => 'text',
				'required'     => 'no',
				'options'      => '',
				'map_to'       => 'none',
				'consent_text' => '',
			)
		);

		echo '<tr class="pdlead-field-row">';

		echo '<td class="pdlead-handle-cell"><span class="pdlead-drag-handle dashicons dashicons-menu" aria-hidden="true" title="' . esc_attr__( 'Drag to reorder', 'pipedrive-lead-forms' ) . '"></span></td>';

		echo '<td><input type="text" name="pdlead_field_label[]" value="' . esc_attr( $field['label'] ) . '" class="widefat" /></td>';

		echo '<td><input type="text" name="pdlead_field_key[]" value="' . esc_attr( $field['key'] ) . '" class="widefat" /></td>';

		echo '<td><select name="pdlead_field_type[]">';
		foreach ( self::field_types() as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $field['type'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td>';

		echo '<td><select name="pdlead_field_required[]">';
		echo '<option value="no" ' . selected( $field['required'], 'no', false ) . '>' . esc_html__( 'No', 'pipedrive-lead-forms' ) . '</option>';
		echo '<option value="yes" ' . selected( $field['required'], 'yes', false ) . '>' . esc_html__( 'Yes', 'pipedrive-lead-forms' ) . '</option>';
		echo '</select></td>';

		// Cookie value rows suggest the known cookie names but still accept any
		// name; admin-forms.js keeps the list attribute in sync with the type.
		$list = 'cookie' === $field['type'] ? ' list="pdlead-cookie-names"' : '';
		echo '<td><input type="text" name="pdlead_field_options[]" value="' . esc_attr( $field['options'] ) . '" class="widefat"' . $list . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $list is a fixed attribute string.
		self::render_page_select( 'modified' === $field['type'] ? (int) $field['options'] : 0 );
		echo '</td>';

		echo '<td><select name="pdlead_field_map[]">';
		foreach ( self::map_targets() as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $field['map_to'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		self::render_target_options(
			$field['map_to'],
			$pd_fields['org'],
			self::ORG_FIELD_PREFIX,
			__( 'Pipedrive organization fields', 'pipedrive-lead-forms' ),
			/* translators: %s: Pipedrive organization field name. */
			__( 'Organization: %s', 'pipedrive-lead-forms' ),
			/* translators: %s: Pipedrive organization field code. */
			__( 'Organization: %s (not available)', 'pipedrive-lead-forms' )
		);
		self::render_target_options(
			$field['map_to'],
			$pd_fields['lead'],
			self::LEAD_FIELD_PREFIX,
			__( 'Pipedrive lead fields', 'pipedrive-lead-forms' ),
			/* translators: %s: Pipedrive lead field name. */
			__( 'Lead: %s', 'pipedrive-lead-forms' ),
			/* translators: %s: Pipedrive lead field code. */
			__( 'Lead: %s (not available)', 'pipedrive-lead-forms' )
		);
		echo '</select></td>';

		echo '<td><button type="button" class="button-link pdlead-remove-field" aria-label="' . esc_attr__( 'Remove field', 'pipedrive-lead-forms' ) . '">&times;</button></td>';

		echo '</tr>';

		// The consent text, or the content of a text block, lives in its own
		// full-width row directly below the field. admin-forms.js shows this row
		// only for the types that use it. The textarea still posts in field order,
		// so the index alignment in save() stays intact.
		echo '<tr class="pdlead-consent-row">';
		echo '<td colspan="8"><label class="pdlead-consent-label">' . esc_html__( 'Text (HTML allowed)', 'pipedrive-lead-forms' ) . ' ';
		echo '<textarea name="pdlead_field_consent[]" rows="2" class="widefat pdlead-consent-text" placeholder="' . esc_attr__( 'e.g. <strong>Bold text</strong> or a link to the <a href="/privacy">privacy policy</a>.', 'pipedrive-lead-forms' ) . '">' . esc_textarea( $field['consent_text'] ) . '</textarea>';
		echo '</label></td>';
		echo '</tr>';
	}

	/**
	 * Render the page dropdown of a Page last modified row. It has no name, so
	 * it is not submitted: admin-forms.js shows it instead of the Options input
	 * and copies the chosen page ID there. A stored page that is no longer
	 * published is still listed, so saving the form never drops it.
	 *
	 * @param int $current Stored page ID, 0 for none.
	 */
	private static function render_page_select( $current ) {
		$pages = array();
		foreach ( get_pages() as $page ) {
			$pages[ $page->ID ] = '' !== $page->post_title ? $page->post_title : '#' . $page->ID;
		}
		if ( $current > 0 && ! isset( $pages[ $current ] ) ) {
			/* translators: %d: page ID. */
			$pages[ $current ] = sprintf( __( 'Page #%d (not available)', 'pipedrive-lead-forms' ), $current );
		}

		echo '<select class="widefat pdlead-page-select" aria-label="' . esc_attr__( 'Page', 'pipedrive-lead-forms' ) . '">';
		echo '<option value="">' . esc_html__( 'Select a page', 'pipedrive-lead-forms' ) . '</option>';
		foreach ( $pages as $id => $title ) {
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( $current, $id, false ) . '>' . esc_html( $title ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Render the mapping targets of one Pipedrive entity as an option group.
	 *
	 * Choice fields carry their option labels in data-pdlead-options so the
	 * editor script can prefill the Options column. A stored target that is not
	 * in the loaded list (API unavailable, or the field was deleted in
	 * Pipedrive) is still rendered, so saving the form never drops it.
	 *
	 * @param string     $current        Stored map_to value of the row.
	 * @param array|null $fields         Pipedrive fields, or null when unavailable.
	 * @param string     $prefix         Target prefix, ORG_FIELD_PREFIX or LEAD_FIELD_PREFIX.
	 * @param string     $group_label    Option group label.
	 * @param string     $label_format   Option label, %s is the field name.
	 * @param string     $missing_format Label of an unavailable target, %s is the field code.
	 */
	private static function render_target_options( $current, $fields, $prefix, $group_label, $label_format, $missing_format ) {
		$found = false;
		$html  = '';
		foreach ( (array) $fields as $pd_field ) {
			$value = $prefix . $pd_field['code'];
			$found = $found || $value === $current;

			$data = '';
			if ( $pd_field['options'] ) {
				// Labels containing a comma or pipe cannot be prefilled as bare values: comma separates options, pipe splits Label|value.
				$labels = array_filter(
					array_column( $pd_field['options'], 'label' ),
					static function ( $label ) {
						return false === strpos( $label, ',' ) && false === strpos( $label, '|' );
					}
				);
				$data   = ' data-pdlead-options="' . esc_attr( implode( ', ', $labels ) ) . '"';
			}

			$label = sprintf( $label_format, $pd_field['name'] );
			$html .= '<option value="' . esc_attr( $value ) . '"' . $data . ' ' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}

		if ( ! $found && 0 === strpos( (string) $current, $prefix ) ) {
			$label = sprintf( $missing_format, substr( $current, strlen( $prefix ) ) );
			$html .= '<option value="' . esc_attr( $current ) . '" selected="selected">' . esc_html( $label ) . '</option>';
		}

		if ( '' !== $html ) {
			echo '<optgroup label="' . esc_attr( $group_label ) . '">' . $html . '</optgroup>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part of $html is escaped above.
		}
	}

	/**
	 * Persist field configuration on save.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object (unused; required by the save_post hook signature).
	 */
	public static function save( $post_id, $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $post is part of the save_post callback contract.
		// Verify nonce.
		if ( ! isset( $_POST['pdlead_fields_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['pdlead_fields_nonce'] ) ), 'pdlead_save_fields' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Capability check.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$labels   = isset( $_POST['pdlead_field_label'] ) ? (array) wp_unslash( $_POST['pdlead_field_label'] ) : array();
		$keys     = isset( $_POST['pdlead_field_key'] ) ? (array) wp_unslash( $_POST['pdlead_field_key'] ) : array();
		$types    = isset( $_POST['pdlead_field_type'] ) ? (array) wp_unslash( $_POST['pdlead_field_type'] ) : array();
		$required = isset( $_POST['pdlead_field_required'] ) ? (array) wp_unslash( $_POST['pdlead_field_required'] ) : array();
		$options  = isset( $_POST['pdlead_field_options'] ) ? (array) wp_unslash( $_POST['pdlead_field_options'] ) : array();
		$maps     = isset( $_POST['pdlead_field_map'] ) ? (array) wp_unslash( $_POST['pdlead_field_map'] ) : array();
		$consents = isset( $_POST['pdlead_field_consent'] ) ? (array) wp_unslash( $_POST['pdlead_field_consent'] ) : array();

		// $used_keys is seeded with the reserved cookies key so no field can claim it.
		$valid_types = array_keys( self::field_types() );
		$valid_maps  = array_keys( self::map_targets() );
		$used_keys   = array( self::COOKIES_KEY => true );
		$fields      = array();

		$count = count( $labels );
		for ( $i = 0; $i < $count; $i++ ) {
			$label = sanitize_text_field( $labels[ $i ] );
			$text  = isset( $consents[ $i ] ) ? wp_kses_post( $consents[ $i ] ) : '';

			// A text block only displays its content. Without a key it submits no
			// value and cannot take the key of a real field.
			if ( isset( $types[ $i ] ) && 'html' === $types[ $i ] ) {
				if ( '' !== $label || '' !== trim( $text ) ) {
					$fields[] = array(
						'key'          => '',
						'label'        => $label,
						'type'         => 'html',
						'required'     => 'no',
						'options'      => '',
						'map_to'       => 'none',
						'consent_text' => $text,
					);
				}
				continue;
			}

			if ( '' === $label ) {
				continue; // Skip empty template rows.
			}

			$type = isset( $types[ $i ] ) && in_array( $types[ $i ], $valid_types, true ) ? $types[ $i ] : 'text';
			$map  = isset( $maps[ $i ] ) && ( in_array( $maps[ $i ], $valid_maps, true ) || self::is_org_field_target( $maps[ $i ] ) || self::is_lead_field_target( $maps[ $i ] ) ) ? $maps[ $i ] : 'none';

			// Derive a unique key from the provided key or the label.
			$key = isset( $keys[ $i ] ) ? sanitize_key( $keys[ $i ] ) : '';
			if ( '' === $key ) {
				$key = sanitize_key( $label );
			}
			if ( '' === $key ) {
				$key = 'field';
			}
			$base = $key;
			$n    = 2;
			while ( isset( $used_keys[ $key ] ) ) {
				$key = $base . '_' . $n;
				++$n;
			}
			$used_keys[ $key ] = true;

			$fields[] = array(
				'key'          => $key,
				'label'        => $label,
				'type'         => $type,
				// A server-side value is not entered by the visitor, so it is never required.
				'required'     => ( ! self::is_server_value_type( $type ) && isset( $required[ $i ] ) && 'yes' === $required[ $i ] ) ? 'yes' : 'no',
				'options'      => isset( $options[ $i ] ) ? sanitize_text_field( $options[ $i ] ) : '',
				'map_to'       => $map,
				'consent_text' => $text,
			);
		}

		update_post_meta( $post_id, self::META_FIELDS, $fields );

		// Form specific submission messages. HTML links are allowed, like in the
		// consent text, so wp_kses_post is the right sanitizer here.
		$success_message    = isset( $_POST['pdlead_success_message'] ) ? wp_kses_post( wp_unslash( $_POST['pdlead_success_message'] ) ) : '';
		$error_message      = isset( $_POST['pdlead_error_message'] ) ? wp_kses_post( wp_unslash( $_POST['pdlead_error_message'] ) ) : '';
		$validation_message = isset( $_POST['pdlead_validation_message'] ) ? wp_kses_post( wp_unslash( $_POST['pdlead_validation_message'] ) ) : '';
		$sending_message    = isset( $_POST['pdlead_sending_message'] ) ? wp_kses_post( wp_unslash( $_POST['pdlead_sending_message'] ) ) : '';
		update_post_meta( $post_id, self::META_SUCCESS_MSG, $success_message );
		update_post_meta( $post_id, self::META_ERROR_MSG, $error_message );
		update_post_meta( $post_id, self::META_VALIDATION_MSG, $validation_message );
		update_post_meta( $post_id, self::META_SENDING_MSG, $sending_message );

		// The button text and dropdown placeholder are plain text: neither can hold links.
		$button_text = isset( $_POST['pdlead_button_text'] ) ? sanitize_text_field( wp_unslash( $_POST['pdlead_button_text'] ) ) : '';
		update_post_meta( $post_id, self::META_BUTTON_TEXT, $button_text );

		$select_placeholder = isset( $_POST['pdlead_select_placeholder'] ) ? sanitize_text_field( wp_unslash( $_POST['pdlead_select_placeholder'] ) ) : '';
		update_post_meta( $post_id, self::META_SELECT_PLACEHOLDER, $select_placeholder );

		$design = isset( $_POST['pdlead_design'] ) ? sanitize_key( wp_unslash( $_POST['pdlead_design'] ) ) : '';
		update_post_meta( $post_id, self::META_DESIGN, array_key_exists( $design, Pdlead_Form_Renderer::designs() ) ? $design : '' );
	}
}
