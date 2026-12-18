<?php
/**
 * Tests de Synchronizer.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\Core;

use MarkdownGitPublisher\Core\ArticleParser;
use MarkdownGitPublisher\Core\MarkdownConverter;
use MarkdownGitPublisher\Core\Problem;
use MarkdownGitPublisher\Core\SyncPlanner;
use MarkdownGitPublisher\Core\Synchronizer;
use MarkdownGitPublisher\Tests\Unit\Doubles\InMemorySource;
use MarkdownGitPublisher\Tests\Unit\Doubles\InMemoryStore;
use PHPUnit\Framework\TestCase;

/**
 * Synchronisation avec des doubles (test 10 du plan 0001).
 */
final class SynchronizerTest extends TestCase {

	/**
	 * Crée, met à jour, met à la corbeille et compte les inchangés.
	 */
	public function test_full_synchronization(): void {
		$source = new InMemorySource(
			array(
				'articles/nouveau.md'  => "---\ntitle: Nouveau\n---\nTexte",
				'articles/modifie.md'  => "---\ntitle: Modifié v2\n---\nTexte",
				'articles/inchange.md' => 'Inchangé',
				'README.md'            => 'Hors du dossier',
			)
		);
		$store  = new InMemoryStore();
		$store->seed( 'articles/modifie.md', 'ancien-sha' );
		$store->seed( 'articles/inchange.md', InMemorySource::sha( 'Inchangé' ) );
		$deleted_id = $store->seed( 'articles/supprime.md', 'sha' );

		$report = $this->synchronizer( $source, $store )->synchronize();

		$this->assertTrue( $report->is_complete() );
		$this->assertSame( array( 'articles/nouveau.md' ), $report->created() );
		$this->assertSame( array( 'articles/modifie.md' ), $report->updated() );
		$this->assertSame( array( 'articles/supprime.md' ), $report->trashed() );
		$this->assertSame( 1, $report->unchanged() );
		$this->assertSame( array(), $report->errors() );

		$this->assertTrue( $store->posts[ $deleted_id ]['trashed'] );
		$this->assertSame( 'Modifié v2', $store->posts[1]['article']->title );
		$this->assertSame( InMemorySource::sha( "---\ntitle: Modifié v2\n---\nTexte" ), $store->posts[1]['sha'] );

		// Une deuxième synchronisation ne fait plus rien.
		$second = $this->synchronizer( $source, $store )->synchronize();
		$this->assertSame( array(), $second->created() );
		$this->assertSame( array(), $second->updated() );
		$this->assertSame( array(), $second->trashed() );
		$this->assertSame( 3, $second->unchanged() );
	}

	/**
	 * Un fichier invalide n'empêche pas les autres.
	 */
	public function test_invalid_file_does_not_stop_the_others(): void {
		$source = new InMemorySource(
			array(
				'articles/a.md'        => 'A',
				'articles/invalide.md' => "---\nstatus: publie\n---\n",
				'articles/z.md'        => 'Z',
			)
		);
		$store  = new InMemoryStore();

		$report = $this->synchronizer( $source, $store )->synchronize();

		$this->assertTrue( $report->is_complete() );
		$this->assertSame( array( 'articles/a.md', 'articles/z.md' ), $report->created() );
		$this->assertSame( array( 'articles/invalide.md' ), array_keys( $report->errors() ) );
		$this->assertSame( 'status_unknown', $report->errors()['articles/invalide.md']->code );
	}

	/**
	 * Une erreur du stockage sur un fichier n'empêche pas les autres.
	 */
	public function test_store_error_does_not_stop_the_others(): void {
		$source               = new InMemorySource(
			array(
				'articles/a.md' => 'A',
				'articles/b.md' => 'B',
			)
		);
		$store                = new InMemoryStore();
		$store->failing_paths = array( 'articles/a.md' );

		$report = $this->synchronizer( $source, $store )->synchronize();

		$this->assertSame( array( 'articles/b.md' ), $report->created() );
		$this->assertSame( array( 'articles/a.md' ), array_keys( $report->errors() ) );
		$error = $report->errors()['articles/a.md'];
		$this->assertSame( 'store_failed', $error->code );
		$this->assertSame( 'articles/a.md: cannot save', $error->message );
	}

	/**
	 * Le dépôt illisible : rien n'est fait, rien n'est mis à la corbeille.
	 */
	public function test_source_error_on_listing_trashes_nothing(): void {
		$source             = new InMemorySource();
		$source->list_error = 'jeton refusé';
		$store              = new InMemoryStore();
		$id                 = $store->seed( 'articles/a.md', 'sha' );

		$report = $this->synchronizer( $source, $store )->synchronize();

		$this->assertFalse( $report->is_complete() );
		$this->assertSame( 'jeton refusé', $report->fatal_error()?->message );
		$this->assertSame( array(), $report->trashed() );
		$this->assertFalse( $store->posts[ $id ]['trashed'] );
	}

	/**
	 * Une erreur de la source pendant les lectures arrête tout avant la corbeille.
	 */
	public function test_source_error_while_reading_trashes_nothing(): void {
		$source              = new InMemorySource(
			array(
				'articles/a.md' => 'A',
				'articles/b.md' => 'B',
			)
		);
		$source->read_errors = array( 'articles/b.md' => 'limite d\'API atteinte' );
		$store               = new InMemoryStore();
		$id                  = $store->seed( 'articles/supprime.md', 'sha' );

		$report = $this->synchronizer( $source, $store )->synchronize();

		$this->assertSame( 'limite d\'API atteinte', $report->fatal_error()?->message );
		$this->assertSame( array( 'articles/a.md' ), $report->created() );
		$this->assertSame( array(), $report->trashed() );
		$this->assertFalse( $store->posts[ $id ]['trashed'] );
	}

	/**
	 * Protection : un dossier vide alors que des articles en proviennent ne
	 * vide pas le site.
	 */
	public function test_empty_folder_with_known_articles_trashes_nothing(): void {
		$source = new InMemorySource( array( 'autre-dossier/a.md' => 'A' ) );
		$store  = new InMemoryStore();
		$id     = $store->seed( 'articles/a.md', 'sha' );

		$report = $this->synchronizer( $source, $store )->synchronize();

		$this->assertFalse( $report->is_complete() );
		$this->assertSame( 'empty_folder', $report->fatal_error()?->code );
		$this->assertSame(
			array(
				'folder' => 'articles',
				'count'  => 1,
			),
			$report->fatal_error()?->params
		);
		$this->assertSame( array(), $report->trashed() );
		$this->assertFalse( $store->posts[ $id ]['trashed'] );
	}

	/**
	 * Dernier fichier supprimé du dépôt alors qu'il en reste d'autres : il
	 * part bien à la corbeille.
	 */
	public function test_last_deletion_still_works_when_other_files_remain(): void {
		$source = new InMemorySource( array( 'articles/reste.md' => 'R' ) );
		$store  = new InMemoryStore();
		$store->seed( 'articles/reste.md', InMemorySource::sha( 'R' ) );
		$store->seed( 'articles/supprime.md', 'sha' );

		$report = $this->synchronizer( $source, $store )->synchronize();

		$this->assertTrue( $report->is_complete() );
		$this->assertSame( array( 'articles/supprime.md' ), $report->trashed() );
	}

	/**
	 * Premier import d'un dépôt vide : rien à faire, pas d'erreur.
	 */
	public function test_empty_repository_without_known_articles_is_fine(): void {
		$report = $this->synchronizer( new InMemorySource(), new InMemoryStore() )->synchronize();

		$this->assertTrue( $report->is_complete() );
	}

	/**
	 * Les avertissements du stockage vont dans le rapport.
	 */
	public function test_store_warnings_go_to_the_report(): void {
		$warning         = new Problem( 'author_unknown', 'articles/a.md: unknown author.' );
		$store           = new InMemoryStore();
		$store->warnings = array( $warning );

		$report = $this->synchronizer( new InMemorySource( array( 'articles/a.md' => 'A' ) ), $store )->synchronize();

		$this->assertSame( array( 'articles/a.md' ), $report->created() );
		$this->assertSame( array( $warning ), $report->warnings() );
	}

	/**
	 * Construit le synchroniseur sur le dossier `articles`.
	 *
	 * @param InMemorySource $source Dépôt.
	 * @param InMemoryStore  $store  Stockage.
	 * @return Synchronizer
	 */
	private function synchronizer( InMemorySource $source, InMemoryStore $store ): Synchronizer {
		return new Synchronizer( $source, $store, new ArticleParser( new MarkdownConverter() ), new SyncPlanner(), 'articles' );
	}
}
