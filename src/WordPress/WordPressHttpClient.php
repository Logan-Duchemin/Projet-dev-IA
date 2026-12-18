<?php
/**
 * Client HTTP de WordPress.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

use MarkdownGitPublisher\Source\HttpClient;
use MarkdownGitPublisher\Source\HttpResponse;
use MarkdownGitPublisher\Source\SourceException;

/**
 * Requêtes GET avec wp_remote_get().
 */
final class WordPressHttpClient implements HttpClient {

	/**
	 * {@inheritDoc}
	 *
	 * @param string                $url     Adresse.
	 * @param array<string, string> $headers En-têtes.
	 * @throws SourceException Si la requête n'aboutit pas.
	 */
	public function get( string $url, array $headers ): HttpResponse {
		$response = wp_remote_get(
			$url,
			array(
				'headers' => $headers,
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- message noté dans le rapport, échappé à l'affichage.
			throw new SourceException(
				'network',
				'Cannot reach GitHub: ' . $response->get_error_message(),
				array( 'detail' => $response->get_error_message() )
			);
			// phpcs:enable
		}

		$received = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$received[ (string) $name ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}

		return new HttpResponse(
			(int) wp_remote_retrieve_response_code( $response ),
			(string) wp_remote_retrieve_body( $response ),
			$received
		);
	}
}
