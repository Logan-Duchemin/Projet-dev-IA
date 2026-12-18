<?php
/**
 * Faux stockage d'articles en mémoire.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\Doubles;

use MarkdownGitPublisher\Core\Article;
use MarkdownGitPublisher\Core\ArticleStore;
use MarkdownGitPublisher\Core\Problem;

/**
 * Stockage qui garde les articles dans un tableau.
 */
final class InMemoryStore implements ArticleStore {

	/**
	 * Articles : identifiant => article, SHA et état.
	 *
	 * @var array<int, array{article: Article|null, path: string, sha: string, trashed: bool}>
	 */
	public array $posts = array();

	/**
	 * Chemins dont l'enregistrement échoue.
	 *
	 * @var string[]
	 */
	public array $failing_paths = array();

	/**
	 * Avertissements renvoyés pour chaque enregistrement.
	 *
	 * @var Problem[]
	 */
	public array $warnings = array();

	/**
	 * Prochain identifiant.
	 *
	 * @var int
	 */
	private int $next_id = 1;

	/**
	 * Ajoute un article déjà importé.
	 *
	 * @param string $path Chemin source.
	 * @param string $sha  SHA importé.
	 * @return int Identifiant.
	 */
	public function seed( string $path, string $sha ): int {
		$id                 = $this->next_id++;
		$this->posts[ $id ] = array(
			'article' => null,
			'path'    => $path,
			'sha'     => $sha,
			'trashed' => false,
		);

		return $id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function known_articles(): array {
		$known = array();
		foreach ( $this->posts as $id => $post ) {
			if ( ! $post['trashed'] ) {
				$known[ $post['path'] ] = array(
					'id'  => $id,
					'sha' => $post['sha'],
				);
			}
		}

		return $known;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Article $article Article.
	 * @param string  $sha     SHA.
	 * @throws \RuntimeException Si le test l'a demandé.
	 */
	public function create( Article $article, string $sha ): array {
		$this->fail_if_asked( $article->source_path );
		$id = $this->seed( $article->source_path, $sha );

		$this->posts[ $id ]['article'] = $article;

		return $this->warnings;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int     $id      Identifiant.
	 * @param Article $article Article.
	 * @param string  $sha     SHA.
	 * @throws \RuntimeException Si le test l'a demandé.
	 */
	public function update( int $id, Article $article, string $sha ): array {
		$this->fail_if_asked( $article->source_path );
		$this->posts[ $id ]['article'] = $article;
		$this->posts[ $id ]['sha']     = $sha;

		return $this->warnings;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Identifiant.
	 */
	public function trash( int $id ): void {
		$this->posts[ $id ]['trashed'] = true;
	}

	/**
	 * Lève une erreur pour un chemin listé dans $failing_paths.
	 *
	 * @param string $path Chemin.
	 * @throws \RuntimeException Si le chemin est listé.
	 */
	private function fail_if_asked( string $path ): void {
		if ( in_array( $path, $this->failing_paths, true ) ) {
			throw new \RuntimeException( 'cannot save' );
		}
	}
}
