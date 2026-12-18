<?php
/**
 * Route REST du webhook GitHub (décision 0007).
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

use MarkdownGitPublisher\Core\WebhookSignature;

/**
 * POST /wp-json/mdgitpub/v1/webhook
 *
 * La signature est vérifiée avant tout traitement. Seul le champ `ref` du
 * payload est lu, pour savoir si le push concerne la branche configurée ;
 * la synchronisation relit ensuite le dépôt lui-même.
 *
 * Les réponses sont destinées au journal des livraisons de GitHub : elles
 * sont en anglais et ne sont pas traduites.
 */
final class WebhookController {

	public const NAMESPACE = 'mdgitpub/v1';
	public const ROUTE     = '/webhook';

	/**
	 * Crée le contrôleur.
	 *
	 * @param Settings    $settings Réglages.
	 * @param SyncService $sync     Service de synchronisation.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly SyncService $sync,
	) {
	}

	/**
	 * Adresse du webhook, à copier dans GitHub.
	 *
	 * @return string
	 */
	public static function url(): string {
		return rest_url( self::NAMESPACE . self::ROUTE );
	}

	/**
	 * Déclare la route.
	 */
	public function register_route(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'check_signature' ),
			)
		);
	}

	/**
	 * Vérifie que le plugin est configuré et que la requête est signée.
	 *
	 * @param \WP_REST_Request $request Requête.
	 * @return true|\WP_Error
	 */
	public function check_signature( \WP_REST_Request $request ): bool|\WP_Error {
		$settings = $this->settings->get();
		if ( ! $this->settings->is_configured() || '' === $settings['webhook_secret'] ) {
			return new \WP_Error( 'mdgitpub_not_configured', 'Markdown Git Publisher is not configured.', array( 'status' => 503 ) );
		}

		$valid = ( new WebhookSignature() )->is_valid(
			$request->get_body(),
			$request->get_header( 'X-Hub-Signature-256' ),
			$settings['webhook_secret']
		);

		if ( ! $valid ) {
			return new \WP_Error( 'mdgitpub_invalid_signature', 'Missing or invalid X-Hub-Signature-256 signature.', array( 'status' => 401 ) );
		}

		return true;
	}

	/**
	 * Traite une livraison signée.
	 *
	 * @param \WP_REST_Request $request Requête.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$event = (string) $request->get_header( 'X-GitHub-Event' );

		if ( 'ping' === $event ) {
			return $this->reply( 200, 'pong', 'Webhook received and signature verified.' );
		}

		if ( 'push' !== $event ) {
			return $this->reply( 200, 'ignored', sprintf( 'Event "%s" ignored: only push events are handled.', $event ) );
		}

		$content_type = $request->get_content_type();
		if ( null === $content_type || 'application/json' !== $content_type['value'] ) {
			return $this->reply( 415, 'unsupported_content_type', 'Set the webhook content type to application/json.' );
		}

		$payload = json_decode( $request->get_body(), true );
		$ref     = is_array( $payload ) && is_string( $payload['ref'] ?? null ) ? $payload['ref'] : '';
		$branch  = $this->settings->get()['branch'];

		if ( 'refs/heads/' . $branch !== $ref ) {
			return $this->reply( 200, 'ignored', sprintf( 'Push to "%s" ignored: the configured branch is "%s".', $ref, $branch ) );
		}

		$result = $this->sync->run( 'webhook' );

		if ( SyncService::STATUS_LOCKED === $result['status'] ) {
			return $this->reply( 409, 'locked', 'A synchronization is already running. Redeliver this event later.' );
		}

		$report = $result['report'];
		if ( null === $report ) {
			return $this->reply( 503, 'not_configured', 'Markdown Git Publisher is not configured.' );
		}

		$summary = array(
			'created'   => count( $report->created() ),
			'updated'   => count( $report->updated() ),
			'trashed'   => count( $report->trashed() ),
			'unchanged' => $report->unchanged(),
			'errors'    => count( $report->errors() ),
		);

		$fatal = $report->fatal_error();
		if ( null !== $fatal ) {
			// Échec visible dans GitHub, pour pouvoir relivrer après correction.
			return $this->reply( 500, 'failed', $fatal->message, $summary + array( 'error' => $fatal->code ) );
		}

		return $this->reply( 200, 'synchronized', 'Synchronization finished.', $summary );
	}

	/**
	 * Réponse JSON.
	 *
	 * @param int                  $status  Code HTTP.
	 * @param string               $code    Code du résultat.
	 * @param string               $message Message en anglais.
	 * @param array<string, mixed> $extra   Valeurs à ajouter.
	 * @return \WP_REST_Response
	 */
	private function reply( int $status, string $code, string $message, array $extra = array() ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'code'    => $code,
				'message' => $message,
			) + $extra,
			$status
		);
	}
}
