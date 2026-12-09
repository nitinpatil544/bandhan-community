<?php
/**
 * AvatarHandler — upload, retrieve, and remove user avatars.
 *
 * @package BandhanCommunity\Modules\Profile
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Profile;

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
		$custom_url = get_user_meta( $user_id, 'bndc_avatar_url', true );

		if ( $custom_url ) {
			/**
			 * Filter the user avatar URL.
			 *
			 * @since 1.0.0
			 * @param string $url     The avatar URL.
			 * @param int    $user_id The user ID.
			 * @param int    $size    Requested size in pixels.
			 */
			return (string) apply_filters( 'bndc_user_avatar_url', esc_url_raw( $custom_url ), $user_id, $size );
		}

		$fallback = get_avatar_url( $user_id, [ 'size' => $size ] );

		return (string) apply_filters( 'bndc_user_avatar_url', $fallback, $user_id, $size );
	}

	/**
	 * Handle AJAX avatar upload.
	 */
	public function handle_upload(): void {
		check_ajax_referer( 'bndc_avatar_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'bandhan-community' ) ], 401 );
		}

		if ( empty( $_FILES['avatar'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No file received.', 'bandhan-community' ) ] );
		}

		$user_id  = get_current_user_id();
		$max_size = (int) get_option( 'bndc_avatar_max_size_kb', 2048 ) * 1024;

		$file = $_FILES['avatar']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		// Validate size.
		if ( $file['size'] > $max_size ) {
			wp_send_json_error( [
				'message' => sprintf(
					/* translators: %sMB limit */
					__( 'File is too large. Maximum size is %s MB.', 'bandhan-community' ),
					number_format( $max_size / 1024 / 1024, 1 )
				),
			] );
		}

		// Validate MIME type server-side (NOT by extension).
		$finfo     = new \finfo( FILEINFO_MIME_TYPE );
		$mime_type = $finfo->file( $file['tmp_name'] );

		if ( ! in_array( $mime_type, self::ALLOWED_TYPES, true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid file type. Please upload a JPG, PNG, GIF, or WebP image.', 'bandhan-community' ) ] );
		}

		// Upload via WordPress media library.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_handle_upload( 'avatar', 0 );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( [ 'message' => $attachment_id->get_error_message() ] );
		}

		// Crop and downscale. Done here rather than in the browser so the image
		// is encoded once instead of twice, and so WordPress handles the EXIF
		// rotation that would otherwise leave phone photos on their side.
		$this->process_uploaded_image( $attachment_id, [
			// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; values are cast to float.
			'x' => isset( $_POST['crop_x'] ) ? (float) wp_unslash( $_POST['crop_x'] ) : null,
			'y' => isset( $_POST['crop_y'] ) ? (float) wp_unslash( $_POST['crop_y'] ) : null,
			'w' => isset( $_POST['crop_w'] ) ? (float) wp_unslash( $_POST['crop_w'] ) : null,
			'h' => isset( $_POST['crop_h'] ) ? (float) wp_unslash( $_POST['crop_h'] ) : null,
			// phpcs:enable
		] );

		$avatar_url = wp_get_attachment_url( $attachment_id );

		// The previous avatar is detached from the user but deliberately NOT
		// deleted: the "updated their profile photo" activity from that day
		// points at it, and force-deleting it left every historical entry
		// rendering an empty card. Detaching is enough — nothing reads the old
		// meta, and the file stays available to the history that references it.
		$old_attachment_id = (int) get_user_meta( $user_id, 'bndc_avatar_attachment_id', true );
		if ( $old_attachment_id ) {
			/**
			 * Fires when an avatar is replaced, before the new one is stored.
			 *
			 * Superseded avatars are retained so past activities keep their
			 * image. Sites that would rather reclaim the space can delete the
			 * attachment here, accepting that older entries lose their photo.
			 *
			 * @since 1.0.0
			 * @param int $old_attachment_id The superseded attachment.
			 * @param int $user_id           The user ID.
			 */
			do_action( 'bndc_avatar_superseded', $old_attachment_id, $user_id );
		}

		update_user_meta( $user_id, 'bndc_avatar_url',           $avatar_url );
		update_user_meta( $user_id, 'bndc_avatar_attachment_id', $attachment_id );

		/**
		 * Fires after a user's avatar is updated.
		 *
		 * @since 1.0.0
		 * @param int $user_id       The user ID.
		 * @param int $attachment_id The new attachment ID.
		 */
		do_action( 'bndc_profile_avatar_updated', $user_id, $attachment_id );

		wp_send_json_success( [
			'avatar_url' => esc_url( $avatar_url ),
			'message'    => __( 'Avatar updated successfully.', 'bandhan-community' ),
		] );
	}

	/**
	 * Handle AJAX cover photo upload.
	 *
	 * Saves the uploaded image as a WordPress attachment and stores the
	 * URL in the bndc_cover_url user meta key.
	 */
	public function handle_cover_upload(): void {
		check_ajax_referer( 'bndc_cover_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'bandhan-community' ) ], 401 );
		}

		if ( empty( $_FILES['cover'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No file received.', 'bandhan-community' ) ] );
		}

		$user_id  = get_current_user_id();
		$max_size = (int) get_option( 'bndc_cover_max_size_kb', 4096 ) * 1024;

		$file = $_FILES['cover']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( $file['size'] > $max_size ) {
			wp_send_json_error( [
				'message' => sprintf(
					/* translators: %s = MB limit */
					__( 'File is too large. Maximum size is %s MB.', 'bandhan-community' ),
					number_format( $max_size / 1024 / 1024, 1 )
				),
			] );
		}

		$finfo     = new \finfo( FILEINFO_MIME_TYPE );
		$mime_type = $finfo->file( $file['tmp_name'] );

		if ( ! in_array( $mime_type, self::ALLOWED_TYPES, true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid file type. Please upload a JPG, PNG, GIF, or WebP image.', 'bandhan-community' ) ] );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Temporarily rename the $_FILES key so media_handle_upload finds it.
		$_FILES['cover_upload'] = $_FILES['cover']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- nonce checked above; the file is validated by media_handle_upload().
		$attachment_id          = media_handle_upload( 'cover_upload', 0 );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( [ 'message' => $attachment_id->get_error_message() ] );
		}

		$cover_url = wp_get_attachment_url( $attachment_id );

		// Delete old cover attachment.
		$old_id = (int) get_user_meta( $user_id, 'bndc_cover_attachment_id', true );
		if ( $old_id ) {
			wp_delete_attachment( $old_id, true );
		}

		update_user_meta( $user_id, 'bndc_cover_url',           $cover_url );
		update_user_meta( $user_id, 'bndc_cover_attachment_id', $attachment_id );

		/**
		 * Fires after a user's cover photo is updated.
		 *
		 * @since 1.0.0
		 * @param int $user_id       The user ID.
		 * @param int $attachment_id The new attachment ID.
		 */
		do_action( 'bndc_profile_cover_updated', $user_id, $attachment_id );

		wp_send_json_success( [
			'cover_url' => esc_url( $cover_url ),
			'message'   => __( 'Cover photo updated successfully.', 'bandhan-community' ),
		] );
	}

	/**
	 * Handle AJAX cover photo removal.
	 */
	public function handle_cover_remove(): void {
		check_ajax_referer( 'bndc_cover_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'bandhan-community' ) ], 401 );
		}

		$user_id = get_current_user_id();
		$old_id  = (int) get_user_meta( $user_id, 'bndc_cover_attachment_id', true );

		if ( $old_id ) {
			wp_delete_attachment( $old_id, true );
		}

		delete_user_meta( $user_id, 'bndc_cover_url' );
		delete_user_meta( $user_id, 'bndc_cover_attachment_id' );

		wp_send_json_success( [ 'message' => __( 'Cover photo removed.', 'bandhan-community' ) ] );
	}

	/**
	 * Crop an uploaded avatar to a square and downscale it.
	 *
	 * Replaces the file in place, so the full-resolution original does not
	 * remain on the server after the member has cropped it — they would
	 * reasonably expect the part they cropped away to be gone.
	 *
	 * Without this an avatar was whatever was uploaded: a multi-megabyte photo
	 * served into a 120px circle, on every screen that lists members.
	 *
	 * @param int                                                        $attachment_id Attachment to rewrite.
	 * @param array{x:?float,y:?float,w:?float,h:?float} $crop          Crop rectangle in source pixels, from the client.
	 */
	private function process_uploaded_image( int $attachment_id, array $crop ): void {
		$path = get_attached_file( $attachment_id );

		if ( ! $path || ! file_exists( $path ) ) {
			return;
		}

		$editor = wp_get_image_editor( $path );

		if ( is_wp_error( $editor ) ) {
			// GD and Imagick both unavailable — leave the upload as it is
			// rather than failing the whole request over image processing.
			return;
		}

		/**
		 * Filters the stored avatar size in pixels.
		 *
		 * Square. 512 gives a sharp result on a high-density screen at the
		 * largest size the profile header uses, without storing more than that.
		 *
		 * @since 1.0.0
		 * @param int $size Pixel dimension.
		 */
		$target = (int) apply_filters( 'bndc_avatar_stored_size', 512 );
		$target = max( 64, min( 2048, $target ) );

		$size = $editor->get_size();
		$sw   = (int) ( $size['width'] ?? 0 );
		$sh   = (int) ( $size['height'] ?? 0 );

		if ( $sw < 1 || $sh < 1 ) {
			return;
		}

		$rect = $this->sanitize_crop( $crop, $sw, $sh );

		$result = $editor->crop(
			$rect['x'],
			$rect['y'],
			$rect['w'],
			$rect['h'],
			$target,
			$target
		);

		if ( is_wp_error( $result ) ) {
			return;
		}

		// Intermediate sizes were generated from the pre-crop file and are now
		// wrong. Remove them before regenerating, or the old ones linger on
		// disk forever with no metadata pointing at them.
		$old_meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! empty( $old_meta['sizes'] ) && is_array( $old_meta['sizes'] ) ) {
			$dir = dirname( $path );
			foreach ( $old_meta['sizes'] as $old_size ) {
				if ( empty( $old_size['file'] ) ) {
					continue;
				}
				$old_file = $dir . '/' . basename( (string) $old_size['file'] );
				if ( file_exists( $old_file ) ) {
					wp_delete_file( $old_file );
				}
			}
		}

		$saved = $editor->save( $path );

		if ( is_wp_error( $saved ) ) {
			return;
		}

		wp_update_attachment_metadata(
			$attachment_id,
			wp_generate_attachment_metadata( $attachment_id, $path )
		);
	}

	/**
	 * Reduce a client-supplied crop rectangle to something safe.
	 *
	 * The coordinates arrive from the browser and cannot be trusted: they may
	 * be missing, negative, fractional, or larger than the image. Anything that
	 * does not describe a usable region falls back to the largest centred
	 * square, which is what a sensible default crop looks like anyway.
	 *
	 * @param array{x:?float,y:?float,w:?float,h:?float} $crop
	 * @return array{x:int,y:int,w:int,h:int}
	 */
	private function sanitize_crop( array $crop, int $source_w, int $source_h ): array {
		$centred = static function () use ( $source_w, $source_h ): array {
			$side = min( $source_w, $source_h );
			return [
				'x' => (int) floor( ( $source_w - $side ) / 2 ),
				'y' => (int) floor( ( $source_h - $side ) / 2 ),
				'w' => $side,
				'h' => $side,
			];
		};

		foreach ( [ 'x', 'y', 'w', 'h' ] as $key ) {
			if ( ! isset( $crop[ $key ] ) || ! is_numeric( $crop[ $key ] ) ) {
				return $centred();
			}
		}

		$w = (int) round( (float) $crop['w'] );
		$h = (int) round( (float) $crop['h'] );
		$x = (int) round( (float) $crop['x'] );
		$y = (int) round( (float) $crop['y'] );

		// A crop smaller than a handful of pixels is a bug or an attack, not a
		// choice anybody made with a slider.
		if ( $w < 16 || $h < 16 ) {
			return $centred();
		}

		// Clamp the origin inside the image, then the extent inside what is
		// left, so the rectangle can never run past the edge.
		$x = max( 0, min( $x, $source_w - 1 ) );
		$y = max( 0, min( $y, $source_h - 1 ) );
		$w = min( $w, $source_w - $x );
		$h = min( $h, $source_h - $y );

		if ( $w < 16 || $h < 16 ) {
			return $centred();
		}

		return [ 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h ];
	}

	/**
	 * Handle AJAX avatar removal.
	 */
	public function handle_remove(): void {
		check_ajax_referer( 'bndc_avatar_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'bandhan-community' ) ], 401 );
		}

		$user_id         = get_current_user_id();
		$attachment_id   = (int) get_user_meta( $user_id, 'bndc_avatar_attachment_id', true );

		// Retained rather than deleted, for the same reason as replacement: the
		// activity announcing this photo still shows it. Removing the avatar
		// stops it being used going forward, which is what the user asked for.
		if ( $attachment_id ) {
			/** This action is documented in includes/Modules/Profile/AvatarHandler.php */
			do_action( 'bndc_avatar_superseded', $attachment_id, $user_id );
		}

		delete_user_meta( $user_id, 'bndc_avatar_url' );
		delete_user_meta( $user_id, 'bndc_avatar_attachment_id' );

		wp_send_json_success( [
			'message' => __( 'Avatar removed.', 'bandhan-community' ),
			// Returned so the client can swap the image immediately. Read after
			// the meta is deleted, so this is the fallback the user will now
			// have — Gravatar, or the site's default — rather than the URL that
			// has just stopped existing.
			'avatar_url' => $this->get_avatar_url( $user_id, 120 ),
		] );
	}
}
