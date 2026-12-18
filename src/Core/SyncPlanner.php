<?php
/**
 * Calcul du plan de synchronisation.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

/**
 * Compare les fichiers du dépôt aux articles connus. Fonction pure.
 *
 * | Distant                | Connu   | Action               |
 * |------------------------|---------|----------------------|
 * | présent                | absent  | créer                |
 * | présent, SHA différent | présent | mettre à jour        |
 * | présent, même SHA      | présent | rien                 |
 * | absent                 | présent | mettre à la corbeille |
 */
final class SyncPlanner {

	/**
	 * Calcule les actions.
	 *
	 * @param array<string, string>                      $remote Fichiers du dépôt : chemin => SHA.
	 * @param array<string, array{id: int, sha: string}> $known  Articles connus : chemin => identifiant et SHA.
	 * @param string                                     $folder Dossier des articles (vide = racine du dépôt).
	 * @return SyncAction[] Actions triées par chemin, créations et mises à jour d'abord.
	 */
	public function plan( array $remote, array $known, string $folder ): array {
		$remote = array_filter(
			$remote,
			fn( string $path ): bool => $this->is_article_path( $path, $folder ),
			ARRAY_FILTER_USE_KEY
		);
		ksort( $remote, SORT_STRING );
		ksort( $known, SORT_STRING );

		$writes = array();
		foreach ( $remote as $path => $sha ) {
			$path = (string) $path;
			if ( ! isset( $known[ $path ] ) ) {
				$writes[] = new SyncAction( SyncActionType::Create, $path, $sha, null );
			} elseif ( $known[ $path ]['sha'] !== $sha ) {
				$writes[] = new SyncAction( SyncActionType::Update, $path, $sha, $known[ $path ]['id'] );
			}
		}

		$trashes = array();
		foreach ( $known as $path => $stored ) {
			$path = (string) $path;
			if ( ! isset( $remote[ $path ] ) ) {
				$trashes[] = new SyncAction( SyncActionType::Trash, $path, null, $stored['id'] );
			}
		}

		return array_merge( $writes, $trashes );
	}

	/**
	 * Indique si un chemin est un fichier `.md` du dossier (sous-dossiers compris).
	 *
	 * @param string $path   Chemin du fichier.
	 * @param string $folder Dossier des articles.
	 * @return bool
	 */
	public function is_article_path( string $path, string $folder ): bool {
		if ( ! preg_match( '/\.md\z/i', $path ) ) {
			return false;
		}

		$folder = trim( $folder, '/' );

		return '' === $folder || str_starts_with( $path, $folder . '/' );
	}
}
