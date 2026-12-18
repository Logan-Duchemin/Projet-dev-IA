<?php
/**
 * Accès en lecture à un dépôt Git.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Source;

/**
 * Ce que le plugin doit savoir lire dans un dépôt.
 *
 * GitHub (jeton fin) en v1 ; une GitHub App ou un autre hébergeur pourront
 * fournir leur propre implémentation.
 */
interface RepositorySource {

	/**
	 * Liste les fichiers de la branche configurée.
	 *
	 * @return array<string, string> Chemin du fichier => SHA Git de son contenu.
	 * @throws SourceException Si le dépôt ne peut pas être lu.
	 */
	public function list_files(): array;

	/**
	 * Lit le contenu brut d'un fichier.
	 *
	 * @param string $path Chemin du fichier.
	 * @param string $sha  SHA Git du contenu, tel que renvoyé par list_files().
	 * @return string Contenu brut.
	 * @throws SourceException Si le fichier ne peut pas être lu.
	 */
	public function read_file( string $path, string $sha ): string;
}
