<?php
/**
 * Synchronisation du dépôt vers le CMS.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

use MarkdownGitPublisher\Source\RepositorySource;
use MarkdownGitPublisher\Source\SourceException;

/**
 * Enchaîne la source, le plan, la lecture et le stockage.
 *
 * - Une erreur sur un fichier est notée et n'empêche pas les autres.
 * - Une erreur de la source arrête tout et rien n'est mis à la corbeille :
 *   une panne de GitHub ne doit pas vider le site.
 * - Si le dossier ne contient aucun fichier `.md` alors que des articles en
 *   proviennent, rien n'est fait : c'est presque toujours un dossier ou une
 *   branche mal saisis.
 */
final class Synchronizer {

	/**
	 * Crée le synchroniseur.
	 *
	 * @param RepositorySource $source  Dépôt à lire.
	 * @param ArticleStore     $store   Stockage des articles.
	 * @param ArticleParser    $parser  Lecteur de fichiers.
	 * @param SyncPlanner      $planner Calcul du plan.
	 * @param string           $folder  Dossier des articles dans le dépôt.
	 */
	public function __construct(
		private readonly RepositorySource $source,
		private readonly ArticleStore $store,
		private readonly ArticleParser $parser,
		private readonly SyncPlanner $planner,
		private readonly string $folder,
	) {
	}

	/**
	 * Lance une synchronisation complète.
	 *
	 * @return SyncReport
	 */
	public function synchronize(): SyncReport {
		$report = new SyncReport();

		try {
			$remote  = $this->source->list_files();
			$known   = $this->store->known_articles();
			$actions = $this->planner->plan( $remote, $known, $this->folder );

			$remote_articles = array_filter(
				$remote,
				fn( string $path ): bool => $this->planner->is_article_path( $path, $this->folder ),
				ARRAY_FILTER_USE_KEY
			);

			// Protection : un dossier mal saisi ou une branche vide ne doit pas tout mettre à la corbeille.
			if ( array() === $remote_articles && array() !== $known ) {
				$folder = '' === trim( $this->folder, '/' ) ? '/' : trim( $this->folder, '/' );
				$report->fail(
					new Problem(
						'empty_folder',
						sprintf(
							'No .md file found in the repository folder "%s", although %d post(s) come from it: nothing was changed (check the folder and the branch).',
							$folder,
							count( $known )
						),
						array(
							'folder' => $folder,
							'count'  => count( $known ),
						)
					)
				);

				return $report;
			}

			$writes = array_filter( $actions, fn( SyncAction $a ): bool => SyncActionType::Trash !== $a->type );
			$report->set_unchanged( count( $remote_articles ) - count( $writes ) );

			// Toutes les lectures se font avant la moindre mise à la corbeille.
			foreach ( $writes as $action ) {
				$this->write( $action, $report );
			}

			foreach ( $actions as $action ) {
				if ( SyncActionType::Trash === $action->type ) {
					$this->trash( $action, $report );
				}
			}
		} catch ( SourceException $e ) {
			$report->fail( $e->problem );
		}

		return $report;
	}

	/**
	 * Crée ou met à jour un article.
	 *
	 * @param SyncAction $action Action.
	 * @param SyncReport $report Rapport à compléter.
	 * @throws SourceException Si le fichier ne peut pas être lu.
	 */
	private function write( SyncAction $action, SyncReport $report ): void {
		$sha      = (string) $action->sha;
		$contents = $this->source->read_file( $action->path, $sha );

		try {
			$article = $this->parser->parse( $action->path, $contents );

			if ( SyncActionType::Create === $action->type ) {
				$warnings = $this->store->create( $article, $sha );
				$report->add_created( $action->path );
			} else {
				$warnings = $this->store->update( (int) $action->post_id, $article, $sha );
				$report->add_updated( $action->path );
			}

			foreach ( $warnings as $warning ) {
				$report->add_warning( $warning );
			}
		} catch ( InvalidArticle $e ) {
			$report->add_error( $action->path, $e->problem );
		} catch ( \RuntimeException $e ) {
			$report->add_error( $action->path, $this->store_problem( $action->path, $e ) );
		}
	}

	/**
	 * Met un article à la corbeille.
	 *
	 * @param SyncAction $action Action.
	 * @param SyncReport $report Rapport à compléter.
	 */
	private function trash( SyncAction $action, SyncReport $report ): void {
		try {
			$this->store->trash( (int) $action->post_id );
			$report->add_trashed( $action->path );
		} catch ( \RuntimeException $e ) {
			$report->add_error( $action->path, $this->store_problem( $action->path, $e ) );
		}
	}

	/**
	 * Problème pour une erreur du stockage.
	 *
	 * @param string            $path Chemin du fichier.
	 * @param \RuntimeException $e    Erreur du stockage.
	 * @return Problem
	 */
	private function store_problem( string $path, \RuntimeException $e ): Problem {
		return new Problem(
			'store_failed',
			sprintf( '%s: %s', $path, $e->getMessage() ),
			array(
				'path'   => $path,
				'detail' => $e->getMessage(),
			)
		);
	}
}
