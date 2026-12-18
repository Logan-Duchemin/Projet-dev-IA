<?php
/**
 * Erreur d'accès au dépôt.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Source;

use MarkdownGitPublisher\Core\Problem;

/**
 * Le dépôt est inaccessible (introuvable, jeton refusé, limite atteinte…).
 *
 * Le message est destiné à l'administrateur. Il ne contient jamais le jeton.
 */
class SourceException extends \RuntimeException {

	/**
	 * Problème à afficher dans le rapport.
	 *
	 * @var Problem
	 */
	public readonly Problem $problem;

	/**
	 * Crée l'exception.
	 *
	 * @param string                              $code     Code du problème.
	 * @param string                              $message  Message anglais complet.
	 * @param array<string, string|int|bool|null> $params   Valeurs du message.
	 * @param \Throwable|null                     $previous Exception d'origine éventuelle.
	 */
	public function __construct( string $code, string $message, array $params = array(), ?\Throwable $previous = null ) {
		$this->problem = new Problem( $code, $message, $params );

		parent::__construct( $message, 0, $previous );
	}
}
