<?php
/**
 * AvatarHandler — upload, retrieve, and remove user avatars.
 *
 * @package BuddyCommunity\Modules\Profile
 */

declare( strict_types=1 );

namespace BuddyCommunity\Modules\Profile;

/**
 * Class AvatarHandler
 */
class AvatarHandler {

	/** Allowed MIME types for avatar uploads. */
	private const ALLOWED_TYPES = [
		'image/jpeg',
		'image/png',
		'image/gif',
		'image/webp',
	];

	/**
	 * Get avatar URL for a user.
	 * Falls back to Gravatar / WordPress default.
	 *
	 * @param int $user_id
	 * @param int $size    Pixel size (default 80).
	 */
	public function get_avatar_url( int $user_id, int $size = 80 ): string {
		$custom_url = get_user_meta( $user_id, 'bc_avatar_url', true );

		if ( $custom_url ) {
			/**
			 * Filter the user avatar URL.
			 *
			 * @since 1.0.0
			 * @param string $url     The avatar URL.
			 * @param int    $user_id The user ID.
			 * @param int    $size    Requested size in pixels.
			 */
			return (string) apply_filters( 'bc_user_avatar_url', esc_url_raw( $custom_url ), $user_id, $size );
		}

		$fallback = get_avatar_url( $user_id, [ 'size' => $size ] );

		return (string) apply_filters( 'bc_user_avatar_url', $fallback, $user_id, $size );
	}

	/**
	 * Handle AJAX avatar upload.
	 */
	public function handle_upload(): void {
		check_ajax_referer( 'bc_avatar_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'buddycommunity' ) ], 401 );
		}

		if ( empty( $_FILES['avatar'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No file received.', 'buddycommunity' ) ] );
		}

		$user_id  = get_current_user_id();
		$max_size = (int) get_option( 'bc_avatar_max_size_kb', 2048 ) * 1024;

		$file = $_FILES['avatar']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		// Validate size.
		if ( $file['size'] > $max_size ) {
			wp_send_json_error( [
				'message' => sprintf(
					/* translators: %sMB limit */
					__( 'File is too large. Maximum size is %s MB.', 'buddycommunity' ),
					number_format( $max_size / 1024 / 1024, 1 )
				),
			] );
		}

		// Validate MIME type server-side (NOT by extension).
		$finfo     = new \finfo( FILEINFO_MIME_TYPE );
		$mime_type = $finfo->file( $file['tmp_name'] );

		if ( ! in_array( $mime_type, self::ALLOWED_TYPES, true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid file type. Please upload a JPG, PNG, GIF, or WebP image.', 'buddycommunity' ) ] );
		}

		// Upload via WordPress media library.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_handle_upload( 'avatar', 0 );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( [ 'message' => $attachment_id->get_error_message() ] );
		}

		$avatar_url = wp_get_attachment_url( $attachment_id );

		// Remove old avatar attachment if any.
		$old_attachment_id = (int) get_user_meta( $user_id, 'bc_avatar_attachment_id', true );
		if ( $old_attachment_id ) {
			wp_delete_attachment( $old_attachment_id, true );
		}

		update_user_meta( $user_id, 'bc_avatar_url',           $avatar_url );
		update_user_meta( $user_id, 'bc_avatar_attachment_id', $attachment_id );

		/**
		 * Fires after a user's avatar is updated.
		 *
		 * @since 1.0.0
		 * @param int $user_id       The user ID.
		 * @param int $attachment_id The new attachment ID.
		 */
		do_action( 'bc_profile_avatar_updated', $user_id, $attachment_id );

		wp_send_json_success( [
			'avatar_url' => esc_url( $avatar_url ),
			'message'    => __( 'Avatar updated successfully.', 'buddycommunity' ),
		] );
	}

	/**
	 * Handle AJAX cover photo upload.
	 *
	 * Saves the uploaded image as a WordPress attachment and stores the
	 * URL in the bc_cover_url user meta key.
	 */
	public function handle_cover_upload(): void {
		check_ajax_referer( 'bc_cover_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'buddycommunity' ) ], 401 );
		}

		if ( empty( $_FILES['cover'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No file received.', 'buddycommunity' ) ] );
		}

		$user_id  = get_current_user_id();
		$max_size = (int) get_option( 'bc_cover_max_size_kb', 4096 ) * 1024;

		$file = $_FILES['cover']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( $file['size'] > $max_size ) {
			wp_send_json_error( [
				'message' => sprintf(
					/* translators: %s = MB limit */
					__( 'File is too large. Maximum size is %s MB.', 'buddycommunity' ),
					number_format( $max_size / 1024 / 1024, 1 )
				),
			] );
		}

		$finfo     = new \finfo( FILEINFO_MIME_TYPE );
		$mime_type = $finfo->file( $file['tmp_name'] );

		if ( ! in_array( $mime_type, self::ALLOWED_TYPES, true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid file type. Please upload a JPG, PNG, GIF, or WebP image.', 'buddycommunity' ) ] );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Temporarily rename the $_FILES key so media_handle_upload finds it.
		$_FILES['cover_upload'] = $_FILES['cover'];
		$attachment_id          = media_handle_upload( 'cover_upload', 0 );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( [ 'message' => $attachment_id->get_error_message() ] );
		}

		$cover_url = wp_get_attachment_url( $attachment_id );

		// Delete old cover attachment.
		$old_id = (int) get_user_meta( $user_id, 'bc_cover_attachment_id', true );
		if ( $old_id ) {
			wp_delete_attachment( $old_id, true );
		}

		update_user_meta( $user_id, 'bc_cover_url',           $cover_url );
		update_user_meta( $user_id, 'bc_cover_attachment_id', $attachment_id );

		/**
		 * Fires after a user's cover photo is updated.
		 *
		 * @since 1.0.0
		 * @param int $user_id       The user ID.
		 * @param int $attachment_id The new attachment ID.
		 */
		do_action( 'bc_profile_cover_updated', $user_id, $attachment_id );

		wp_send_json_success( [
			'cover_url' => esc_url( $cover_url ),
			'message'   => __( 'Cover photo updated successfully.', 'buddycommunity' ),
		] );
	}

	/**
	 * Handle AJAX cover photo removal.
	 */
	public function handle_cover_remove(): void {
		check_ajax_referer( 'bc_cover_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'buddycommunity' ) ], 401 );
		}

		$user_id = get_current_user_id();
		$old_id  = (int) get_user_meta( $user_id, 'bc_cover_attachment_id', true );

		if ( $old_id ) {
			wp_delete_attachment( $old_id, true );
		}

		delete_user_meta( $user_id, 'bc_cover_url' );
		delete_user_meta( $user_id, 'bc_cover_attachment_id' );

		wp_send_json_success( [ 'message' => __( 'Cover photo removed.', 'buddycommunity' ) ] );
	}

	/**
	 * Handle AJAX avatar removal.
	 */
	public function handle_remove(): void {
		check_ajax_referer( 'bc_avatar_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'buddycommunity' ) ], 401 );
		}

		$user_id         = get_current_user_id();
		$attachment_id   = (int) get_user_meta( $user_id, 'bc_avatar_attachment_id', true );

		if ( $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}

		delete_user_meta( $user_id, 'bc_avatar_url' );
		delete_user_meta( $user_id, 'bc_avatar_attachment_id' );

		wp_send_json_success( [
			'message' => __( 'Avatar removed.', 'buddycommunity' ),
			// Returned so the client can swap the image immediately. Read after
			// the meta is deleted, so this is the fallback the user will now
			// have — Gravatar, or the site's default — rather than the URL that
			// has just stopped existing.
			'avatar_url' => $this->get_avatar_url( $user_id, 120 ),
		] );
	}
}
