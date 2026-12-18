<?php
/**
 * Vérification de la signature d'un webhook GitHub.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

/**
 * Vérifie l'en-tête `X-Hub-Signature-256` : `sha256=` suivi du HMAC-SHA256
 * hexadécimal du corps brut, calculé avec le secret du webhook.
 *
 * @see https://docs.github.com/en/webhooks/using-webhooks/validating-webhook-deliveries
 */
final class WebhookSignature {

	private const PREFIX = 'sha256=';

	/**
	 * Indique si la signature correspond au corps et au secret.
	 *
	 * @param string      $raw_body Corps brut de la requête, non décodé.
	 * @param string|null $header   Valeur de l'en-tête X-Hub-Signature-256, ou null s'il est absent.
	 * @param string      $secret   Secret configuré dans le webhook.
	 * @return bool
	 */
	public function is_valid( string $raw_body, ?string $header, string $secret ): bool {
		if ( '' === $secret || null === $header || ! str_starts_with( $header, self::PREFIX ) ) {
			return false;
		}

		$expected = self::PREFIX . hash_hmac( 'sha256', $raw_body, $secret );

		return hash_equals( $expected, strtolower( trim( $header ) ) );
	}
}
