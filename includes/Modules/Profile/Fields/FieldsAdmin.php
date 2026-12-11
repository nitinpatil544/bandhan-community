<?php
/**
 * FieldsAdmin — the "Profile Fields" admin manager.
 *
 * One screen (Bandhan Community → Profile Fields) with:
 *  - the field list grouped by field group, drag-and-drop ordering
 *  - add / edit form with progressive disclosure for advanced settings
 *  - enable/disable, delete (with stored-value count warning)
 *  - live search filter, import/export (portable JSON, slug-keyed)
 *  - a live form preview
 *  - feature settings (default privacy, member privacy overrides)
 *
 * Follows the ReactionsModule admin pattern: admin_post_* form handlers +
 * bc-admin CSS components. All handlers require manage_options + a nonce.
 *
 * @package BandhanCommunity\Modules\Profile\Fields
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile\Fields;

defined( 'ABSPATH' ) || exit;

class FieldsAdmin {

	public const MENU_SLUG = 'bndc-profile-fields';
	private const NONCE    = 'bndc_pf_admin';

	public function __construct(
		private readonly FieldRepository $fields = new FieldRepository(),
		private readonly FieldValueRepository $values = new FieldValueRepository()
	) {}

	public function register(): void {
		add_action( 'admin_menu',                 [ $this, 'register_menu' ], 25 );
		add_action( 'admin_post_bndc_pf_save',      [ $this, 'handle_save' ] );
		add_action( 'admin_post_bndc_pf_delete',    [ $this, 'handle_delete' ] );
		add_action( 'admin_post_bndc_pf_toggle',    [ $this, 'handle_toggle' ] );
		add_action( 'admin_post_bndc_pf_import',    [ $this, 'handle_import' ] );
		add_action( 'admin_post_bndc_pf_export',    [ $this, 'handle_export' ] );
		add_action( 'admin_post_bndc_pf_settings',  [ $this, 'handle_settings' ] );
		add_action( 'wp_ajax_bndc_pf_reorder',      [ $this, 'ajax_reorder' ] );
	}

	public function register_menu(): void {
		add_submenu_page(
			'bandhan-community',
			__( 'Profile Fields', 'bandhan-community' ),
			__( 'Profile Fields', 'bandhan-community' ),
			'manage_options',
			self::MENU_SLUG,
			[ $this, 'render_page' ]
		);
	}

	// -------------------------------------------------------------------------
	// Handlers
	// -------------------------------------------------------------------------

	private function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'bandhan-community' ) );
		}
		check_admin_referer( self::NONCE );
	}

	private function back( array $args = [] ): void {
		wp_safe_redirect( add_query_arg(
			array_merge( [ 'page' => self::MENU_SLUG ], $args ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every handler below starts with guard(): capability check + check_admin_referer(). Options, regex and import JSON are validated by FieldRepository before they are stored.
	public function handle_save(): void {
		$this->guard();

		$id   = isset( $_POST['field_id'] ) ? absint( $_POST['field_id'] ) : 0;
		$data = [
			'name'           => sanitize_text_field( wp_unslash( (string) ( $_POST['pf_name'] ?? '' ) ) ),
			'slug'           => sanitize_key( wp_unslash( (string) ( $_POST['pf_slug'] ?? '' ) ) ),
			'type'           => sanitize_key( wp_unslash( (string) ( $_POST['pf_type'] ?? 'text' ) ) ),
			'field_group'    => sanitize_key( wp_unslash( (string) ( $_POST['pf_group'] ?? 'general' ) ) ),
			'description'    => sanitize_textarea_field( wp_unslash( (string) ( $_POST['pf_description'] ?? '' ) ) ),
			'options'        => (string) wp_unslash( (string) ( $_POST['pf_options'] ?? '' ) ),
			'placements'     => array_map( 'sanitize_key', (array) ( $_POST['pf_placements'] ?? [] ) ),
			'privacy'        => sanitize_key( wp_unslash( (string) ( $_POST['pf_privacy'] ?? 'public' ) ) ),
			'member_privacy' => ! empty( $_POST['pf_member_privacy'] ),
			'is_required'    => ! empty( $_POST['pf_required'] ),
			'is_enabled'     => ! empty( $_POST['pf_enabled'] ),
			'settings'       => [
				'placeholder'    => sanitize_text_field( wp_unslash( (string) ( $_POST['pf_placeholder'] ?? '' ) ) ),
				'default'        => sanitize_text_field( wp_unslash( (string) ( $_POST['pf_default'] ?? '' ) ) ),
				'min_length'     => absint( $_POST['pf_min_length'] ?? 0 ),
				'max_length'     => absint( $_POST['pf_max_length'] ?? 0 ),
				'min'            => sanitize_text_field( wp_unslash( (string) ( $_POST['pf_min'] ?? '' ) ) ),
				'max'            => sanitize_text_field( wp_unslash( (string) ( $_POST['pf_max'] ?? '' ) ) ),
				'regex'          => $this->clean_regex( sanitize_text_field( wp_unslash( (string) ( $_POST['pf_regex'] ?? '' ) ) ) ),
				'unique'         => ! empty( $_POST['pf_unique'] ),
				'required_scope' => sanitize_key( wp_unslash( (string) ( $_POST['pf_required_scope'] ?? 'always' ) ) ),
			],
		];

		$result = $this->fields->save( $data, $id );
		if ( is_wp_error( $result ) ) {
			set_transient( 'bndc_pf_admin_error', $result->get_error_message(), MINUTE_IN_SECONDS );
			$this->back( [ 'bndc_notice' => 'error' ] + ( $id ? [ 'edit' => $id ] : [ 'new' => 1 ] ) );
		}
		$this->back( [ 'bndc_notice' => 'saved' ] );
	}

	public function handle_delete(): void {
		$this->guard();
		$id = isset( $_POST['field_id'] ) ? absint( $_POST['field_id'] ) : 0;
		if ( $id ) {
			$this->fields->delete( $id );
		}
		$this->back( [ 'bndc_notice' => 'deleted' ] );
	}

	public function handle_toggle(): void {
		$this->guard();
		$id = isset( $_POST['field_id'] ) ? absint( $_POST['field_id'] ) : 0;
		$field = $id ? $this->fields->find( $id ) : null;
		if ( $field ) {
			$this->fields->set_enabled( $id, ! $field->is_enabled );
		}
		$this->back( [ 'bndc_notice' => 'saved' ] );
	}

	public function handle_import(): void {
		$this->guard();
		// Plain-text cleaned here; every decoded value is sanitized again, field by
		// field, in FieldRepository::normalise() before it is stored.
		$json = trim( sanitize_textarea_field( wp_unslash( (string) ( $_POST['pf_import_json'] ?? '' ) ) ) );

		if ( '' === $json ) {
			set_transient( 'bndc_pf_admin_error', __( 'Paste the JSON export into the box before clicking Import.', 'bandhan-community' ), MINUTE_IN_SECONDS );
			$this->back( [ 'bndc_notice' => 'error' ] );
		}

		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			set_transient(
				'bndc_pf_admin_error',
				sprintf(
					/* translators: %s = technical JSON parser error, e.g. "Syntax error" */
					__( 'That is not valid JSON (%s). Use "Download definitions" on another site to get a valid file, or check for missing quotes/brackets.', 'bandhan-community' ),
					json_last_error_msg()
				),
				MINUTE_IN_SECONDS
			);
			$this->back( [ 'bndc_notice' => 'error' ] );
		}

		// Accept a single field object as well as a list of them.
		if ( isset( $decoded['slug'] ) || isset( $decoded['name'] ) ) {
			$decoded = [ $decoded ];
		}

		$result = $this->fields->import( $decoded );
		if ( is_wp_error( $result ) ) {
			set_transient( 'bndc_pf_admin_error', $result->get_error_message(), MINUTE_IN_SECONDS );
			$this->back( [ 'bndc_notice' => 'error' ] );
		}
		$this->back( [ 'bndc_notice' => 'imported', 'created' => $result[0], 'updated' => $result[1] ] );
	}

	public function handle_export(): void {
		$this->guard();
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=bandhan-community-profile-fields-' . gmdate( 'Ymd' ) . '.json' );
		echo wp_json_encode( $this->fields->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	public function handle_settings(): void {
		$this->guard();
		$privacy = sanitize_key( wp_unslash( (string) ( $_POST['pf_default_privacy'] ?? 'public' ) ) );
		update_option( 'bndc_pf_default_privacy', in_array( $privacy, FieldRepository::PRIVACY_LEVELS, true ) ? $privacy : 'public' );
		update_option( 'bndc_pf_member_privacy_enabled', ! empty( $_POST['pf_member_privacy_enabled'] ) );
		$this->back( [ 'bndc_notice' => 'saved' ] );
	}

	public function ajax_reorder(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$order = array_map( 'absint', (array) ( $_POST['order'] ?? [] ) );
		$this->fields->reorder( $order );
		wp_send_json_success();
	}

	// -------------------------------------------------------------------------
	// Page
	// -------------------------------------------------------------------------

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'bandhan-community' ) );
		}

		$engine  = ProfileFieldsEngine::instance();
		$fields  = $this->fields->all();
		$types   = FieldTypes::all();
		$error   = get_transient( 'bndc_pf_admin_error' );
		if ( $error ) {
			delete_transient( 'bndc_pf_admin_error' );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view state.
		$notice   = isset( $_GET['bndc_notice'] ) ? sanitize_key( $_GET['bndc_notice'] ) : '';
		$edit_id  = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$show_new = isset( $_GET['new'] );
		// phpcs:enable
		$editing  = $edit_id ? ( $fields[ $edit_id ] ?? null ) : null;

		require BNDC_PLUGIN_DIR . 'admin/views/profile-fields.php';
	}

	/**
	 * Stored-value count, exposed for the view's delete warnings.
	 */
	public function value_count( int $field_id ): int {
		return $this->values->count_values( $field_id );
	}

	public function nonce(): string {
		return self::NONCE;
	}

	/**
	 * Keep a custom validation pattern only when it is short and compiles.
	 *
	 * @param string $pattern Pattern body without delimiters.
	 */
	private function clean_regex( string $pattern ): string {
		$pattern = substr( $pattern, 0, 200 );
		if ( '' === $pattern ) {
			return '';
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern must be rejected, not raise a warning.
		$ok = @preg_match( '/' . str_replace( '/', '\\/', $pattern ) . '/u', '' );
		return false === $ok ? '' : $pattern;
	}
}
