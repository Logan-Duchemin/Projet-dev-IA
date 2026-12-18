<?php
/**
 * Client HTTP minimal.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Source;

/**
 * Requête GET. WordPress fournit l'implémentation (wp_remote_get) ; les tests
 * utilisent de fausses réponses.
 */
interface HttpClient {

	/**
	 * Envoie une requête GET.
	 *
	 * @param string                $url     Adresse.
	 * @param array<string, string> $headers En-têtes à envoyer.
	 * @return HttpResponse Réponse, quel que soit son code HTTP.
	 * @throws SourceException Si la requête n'aboutit pas (réseau, délai dépassé).
	 */
	public function get( string $url, array $headers ): HttpResponse;
}
