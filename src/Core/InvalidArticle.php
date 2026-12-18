<?php
/**
 * Exception levée quand un fichier ne peut pas devenir un article.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

/**
 * Fichier refusé. Le problème nomme le fichier et, si possible, le champ fautif.
 */
final class InvalidArticle extends \RuntimeException {

	/**
	 * Problème à afficher dans le rapport.
	 *
	 * @var Problem
	 */
	public readonly Problem $problem;

	/**
	 * Crée l'exception.
	 *
	 * @param string                              $source_path Chemin du fichier dans le dépôt.
	 * @param string|null                         $field       Champ du front matter en cause, ou null.
	 * @param string                              $code        Code du problème.
	 * @param string                              $message     Message anglais complet.
	 * @param array<string, string|int|bool|null> $params      Valeurs du message (le chemin et le champ sont ajoutés).
	 * @param \Throwable|null                     $previous    Exception d'origine éventuelle.
	 */
	public function __construct(
		public readonly string $source_path,
		public readonly ?string $field,
		string $code,
		string $message,
		array $params = array(),
		?\Throwable $previous = null,
	) {
		$this->problem = new Problem(
			$code,
			$message,
			array(
				'path'  => $source_path,
				'field' => $field,
			) + $params
		);

		parent::__construct( $message, 0, $previous );
	}
}
