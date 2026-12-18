<?php
/**
 * Ce que le CMS doit savoir faire pour recevoir les articles.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

/**
 * Stockage des articles importés (WordPress en v1).
 *
 * Une méthode qui échoue lève une \RuntimeException : l'erreur est notée
 * dans le rapport et la synchronisation continue avec les autres fichiers.
 * Les créations et mises à jour renvoient leurs avertissements (auteur
 * inconnu, modèle absent du thème…), qui vont aussi dans le rapport.
 */
interface ArticleStore {

	/**
	 * Articles déjà importés.
	 *
	 * @return array<string, array{id: int, sha: string}> Chemin du fichier source => identifiant et SHA importé.
	 */
	public function known_articles(): array;

	/**
	 * Crée un article.
	 *
	 * @param Article $article Article lu.
	 * @param string  $sha     SHA Git du fichier importé.
	 * @return Problem[] Avertissements.
	 * @throws \RuntimeException Si l'enregistrement échoue.
	 */
	public function create( Article $article, string $sha ): array;

	/**
	 * Met à jour un article existant.
	 *
	 * @param int     $id      Identifiant de l'article.
	 * @param Article $article Article lu.
	 * @param string  $sha     SHA Git du fichier importé.
	 * @return Problem[] Avertissements.
	 * @throws \RuntimeException Si l'enregistrement échoue.
	 */
	public function update( int $id, Article $article, string $sha ): array;

	/**
	 * Met un article à la corbeille.
	 *
	 * @param int $id Identifiant de l'article.
	 * @throws \RuntimeException Si l'opération échoue.
	 */
	public function trash( int $id ): void;
}
