<?php
/**
 * ContentGuard — enforces the word list on everything members write.
 *
 * Hooks rest_request_before_callbacks once, filtered to this plugin's REST
 * namespace and to write methods. Every piece of user-generated content in the
 * platform is created through those routes — activities, comments, messages,
 * workspaces, documents, tasks, groups, forum topics, profile fields — and any
 * mobile client uses the same ones, so a single guard covers web and mobile
 * together.
 *
 * The alternative, calling a helper inside each of roughly forty handlers, was
 * rejected. It is more code in more files, and it fails open: the day someone
 * adds a route and forgets the check, that content type is silently
 * unmoderated, and nothing anywhere reports it.
 *
 * @package BandhanCommunity\Modules\Moderation
 */

declare( strict_types=1 );

namespace BandhanCommunity\Modules\Moderation;

defined( 'ABSPATH' ) || exit;

class ContentGuard {

	/** Transient prefix remembering that a member was already warned. */
	private const WARNED_PREFIX = 'bndc_mod_warned_';

	public function __construct(
		private readonly WordFilter $filter,
		private readonly ModerationLogRepository $log
	) {}

	/**
	 * Parameter names carrying member-written prose.
	 *
	 * An allow-list, not "every string parameter". Scanning everything would
	 * run the matcher over slugs, hex colours and ids, and — worse — over
	 * search queries, which would stop a member searching for a term in order
	 * to report someone using it.
	 *
	 * @return string[]
	 */
	public static function text_fields(): array {
		return (array) apply_filters( 'bndc_moderation_text_fields', [
			'content', 'title', 'description', 'name', 'message', 'body',
			'text', 'excerpt', 'comment', 'bio', 'reason', 'subject',
			'note', 'caption', 'headline', 'answer',
		] );
	}

	/**
	 * Routes the filter must not police.
	 *
	 * Reporting abuse is the important one, and it is easy to get wrong. A
	 * member reporting a slur has to be able to quote it in the reason field —
	 * and `reason` is one of the inspected fields, so without this exclusion the
	 * filter would block the very report it exists to make possible. The same
	 * applies to a moderator resolving one.
	 *
	 * Search is excluded for the same shape of reason: a member searching for a
	 * term in order to find and report its use should not be refused.
	 */
	private function exempt_route( string $route ): bool {
		$exempt = (array) apply_filters( 'bndc_moderation_exempt_routes', [
			'/' . BNDC_REST_NS . '/reports',
			'/' . BNDC_REST_NS . '/search',
		] );

		foreach ( $exempt as $prefix ) {
			if ( str_starts_with( $route, (string) $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the current member is exempt by role.
	 *
	 * Empty by default. Exempting administrators sounds harmless and on a small
	 * community means most of the content is unmoderated, so it is offered
	 * rather than assumed.
	 */
	private function exempt_user(): bool {
		$roles = (array) get_option( 'bndc_moderation_exempt_roles', [] );

		if ( ! $roles ) {
			return false;
		}

		$user = wp_get_current_user();

		if ( ! $user || ! $user->exists() ) {
			return false;
		}

		return (bool) array_intersect( $roles, (array) $user->roles );
	}

	/**
	 * Inspect a write request before its handler runs.
	 *
	 * @param mixed            $response
	 * @param array            $handler
	 * @param \WP_REST_Request $request
	 * @return mixed
	 */
	public function guard( $response, $handler, $request ) {
		// Something earlier already errored or short-circuited; leave it alone.
		if ( ! empty( $response ) ) {
			return $response;
		}

		if ( ! $request instanceof \WP_REST_Request ) {
			return $response;
		}

		if ( ! in_array( strtoupper( $request->get_method() ), [ 'POST', 'PUT', 'PATCH' ], true ) ) {
			return $response;
		}

		$route = (string) $request->get_route();

		if ( ! str_starts_with( ltrim( $route, '/' ), BNDC_REST_NS ) ) {
			return $response;
		}

		if ( ! bndc_moderation_enabled() ) {
			return $response;
		}

		if ( $this->exempt_route( $route ) || $this->exempt_user() ) {
			return $response;
		}

		$verdict = $this->inspect_request( $request );

		if ( ! $verdict['matched'] ) {
			return $response;
		}

		$context = (string) $request->get_route();

		if ( WordFilter::BLOCK === $verdict['severity'] ) {
			$this->log->record( [
				'action'   => 'blocked',
				'severity' => $verdict['severity'],
				'term_id'  => $verdict['term_id'],
				'excerpt'  => $verdict['excerpt'],
				'context'  => $context,
			] );

			return $this->rejection( WordFilter::BLOCK );
		}

		if ( WordFilter::WARN === $verdict['severity'] ) {
			// Refuse once, accept on a deliberate resubmission of the same text.
			// A warning the member cannot act on is just a block with a softer
			// message; this gives them a real choice, and the second attempt is
			// flagged so a moderator still sees it.
			$key = $this->warn_key( $verdict['fingerprint'] );

			if ( ! get_transient( $key ) ) {
				set_transient( $key, 1, 30 * MINUTE_IN_SECONDS );

				$this->log->record( [
					'action'   => 'warned',
					'severity' => $verdict['severity'],
					'term_id'  => $verdict['term_id'],
					'excerpt'  => $verdict['excerpt'],
					'context'  => $context,
				] );

				return $this->rejection( WordFilter::WARN );
			}

			delete_transient( $key );
		}

		// Flag, or a confirmed warn: let it through and record it for review.
		$this->log->record( [
			'action'   => 'flagged',
			'severity' => $verdict['severity'],
			'term_id'  => $verdict['term_id'],
			'excerpt'  => $verdict['excerpt'],
			'context'  => $context,
		] );

		/**
		 * Fires when content is published but held for moderator review.
		 *
		 * @since 1.0.0
		 * @param array            $verdict
		 * @param \WP_REST_Request $request
		 */
		do_action( 'bndc_moderation_flagged', $verdict, $request );

		return $response;
	}

	/**
	 * Run every inspectable field and keep the most severe result.
	 *
	 * @return array{matched:bool,severity:string,term_id:int,excerpt:string,fingerprint:string}
	 */
	private function inspect_request( \WP_REST_Request $request ): array {
		$none   = [ 'matched' => false, 'severity' => '', 'term_id' => 0, 'excerpt' => '', 'fingerprint' => '' ];
		$fields = self::text_fields();
		$params = $request->get_params();
		$worst  = $none;
		$seen   = '';

		foreach ( $fields as $field ) {
			if ( ! isset( $params[ $field ] ) || ! is_string( $params[ $field ] ) ) {
				continue;
			}

			$value = $params[ $field ];
			$seen .= $value;

			$result = $this->filter->inspect( $value );

			if ( ! $result['matched'] ) {
				continue;
			}

			if ( ! $worst['matched'] || $this->more_severe( $result['severity'], $worst['severity'] ) ) {
				$worst = $result + [ 'fingerprint' => '' ];
			}
		}

		if ( ! $worst['matched'] ) {
			return $none;
		}

		// Fingerprint the submitted text, so "resubmitting the same thing"
		// means exactly that. Keyed to the user as well, so one member
		// confirming a warning never clears it for anyone else.
		$worst['fingerprint'] = hash( 'sha256', get_current_user_id() . '|' . $seen );

		return $worst;
	}

	private function more_severe( string $a, string $b ): bool {
		$rank = [ WordFilter::BLOCK => 3, WordFilter::WARN => 2, WordFilter::FLAG => 1 ];

		return ( $rank[ $a ] ?? 0 ) > ( $rank[ $b ] ?? 0 );
	}

	private function warn_key( string $fingerprint ): string {
		return self::WARNED_PREFIX . substr( $fingerprint, 0, 32 );
	}

	/**
	 * The member-facing refusal.
	 *
	 * Names no term. Repeating the word back is unpleasant, and it tells someone
	 * trying to get abuse through exactly which spelling was caught. The wording
	 * is also deliberately not an accusation — the allow-list exists because
	 * ordinary words contain other words, and a member may have written
	 * something entirely innocent.
	 */
	private function rejection( string $severity ): \WP_Error {
		if ( WordFilter::WARN === $severity ) {
			return new \WP_Error(
				'bndc_content_warned',
				__( 'This contains language that may not be allowed here. Please review it. If you send it again as it is, it will be published and passed to a moderator.', 'bandhan-community' ),
				[ 'status' => 422, 'severity' => WordFilter::WARN ]
			);
		}

		return new \WP_Error(
			'bndc_content_blocked',
			__( "This contains language that isn't allowed here. Please revise it and try again.", 'bandhan-community' ),
			[ 'status' => 422, 'severity' => WordFilter::BLOCK ]
		);
	}
}
