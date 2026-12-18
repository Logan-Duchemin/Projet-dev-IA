<?php
/**
 * Action de synchronisation.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

/**
 * Une action à faire sur un article.
 */
final class SyncAction {

	/**
	 * Crée l'action.
	 *
	 * @param SyncActionType $type    Créer, mettre à jour ou mettre à la corbeille.
	 * @param string         $path    Chemin du fichier source.
	 * @param string|null    $sha     SHA distant (null pour la corbeille).
	 * @param int|null       $post_id Identifiant de l'article existant (null pour une création).
	 */
	public function __construct(
		public readonly SyncActionType $type,
		public readonly string $path,
		public readonly ?string $sha,
		public readonly ?int $post_id,
	) {
	}
}
