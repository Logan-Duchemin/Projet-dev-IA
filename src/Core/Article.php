<?php
/**
 * Article lu dans un fichier Markdown.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

/**
 * Valeurs d'un article, déjà validées. Ne dépend pas de WordPress.
 */
final class Article {

	public const STATUS_DRAFT   = 'draft';
	public const STATUS_PUBLISH = 'publish';

	/**
	 * Crée un article.
	 *
	 * @param string      $source_path Chemin du fichier dans le dépôt.
	 * @param string      $title       Titre.
	 * @param string      $status      `draft` ou `publish`.
	 * @param string|null $date        Date locale du site, `AAAA-MM-JJ HH:MM:SS`, ou null (date de l'import).
	 * @param string|null $slug        Slug demandé, non assaini.
	 * @param string[]    $categories  Noms des catégories.
	 * @param string[]    $tags        Noms des étiquettes.
	 * @param string|null $excerpt     Extrait.
	 * @param string|null $template    Fichier de modèle demandé.
	 * @param string|null $author      Identifiant de l'auteur demandé.
	 * @param string      $content     Contenu HTML, non filtré.
	 */
	public function __construct(
		public readonly string $source_path,
		public readonly string $title,
		public readonly string $status,
		public readonly ?string $date,
		public readonly ?string $slug,
		public readonly array $categories,
		public readonly array $tags,
		public readonly ?string $excerpt,
		public readonly ?string $template,
		public readonly ?string $author,
		public readonly string $content,
	) {
	}
}
