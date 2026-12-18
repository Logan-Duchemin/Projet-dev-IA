<?php
/**
 * Faux client HTTP.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\Doubles;

use MarkdownGitPublisher\Source\HttpClient;
use MarkdownGitPublisher\Source\HttpResponse;

/**
 * Renvoie des réponses préparées et garde les requêtes reçues.
 */
final class FakeHttpClient implements HttpClient {

	/**
	 * Requêtes reçues.
	 *
	 * @var array<int, array{url: string, headers: array<string, string>}>
	 */
	public array $requests = array();

	/**
	 * Crée le client.
	 *
	 * @param HttpResponse[] $responses Réponses à renvoyer, dans l'ordre.
	 */
	public function __construct( private array $responses ) {
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string                $url     Adresse.
	 * @param array<string, string> $headers En-têtes.
	 */
	public function get( string $url, array $headers ): HttpResponse {
		$this->requests[] = array(
			'url'     => $url,
			'headers' => $headers,
		);

		return array_shift( $this->responses ) ?? new HttpResponse( 500, '' );
	}
}
