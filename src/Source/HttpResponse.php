<?php
/**
 * Réponse HTTP.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Source;

/**
 * Réponse reçue par un {@see HttpClient}.
 */
final class HttpResponse {

	/**
	 * En-têtes, noms en minuscules.
	 *
	 * @var array<string, string>
	 */
	public readonly array $headers;

	/**
	 * Crée la réponse.
	 *
	 * @param int                   $status  Code HTTP.
	 * @param string                $body    Corps.
	 * @param array<string, string> $headers En-têtes (la casse des noms est ignorée).
	 */
	public function __construct(
		public readonly int $status,
		public readonly string $body,
		array $headers = array(),
	) {
		$this->headers = array_change_key_case( $headers, CASE_LOWER );
	}

	/**
	 * Valeur d'un en-tête, ou null.
	 *
	 * @param string $name Nom de l'en-tête.
	 * @return string|null
	 */
	public function header( string $name ): ?string {
		return $this->headers[ strtolower( $name ) ] ?? null;
	}
}
