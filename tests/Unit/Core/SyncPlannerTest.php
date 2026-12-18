<?php
/**
 * Tests de SyncPlanner.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\Core;

use MarkdownGitPublisher\Core\SyncAction;
use MarkdownGitPublisher\Core\SyncActionType;
use MarkdownGitPublisher\Core\SyncPlanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Plan de synchronisation (test 9 du plan 0001).
 */
final class SyncPlannerTest extends TestCase {

	/**
	 * Les quatre cas du tableau, en une fois.
	 */
	public function test_plans_the_four_cases(): void {
		$remote = array(
			'articles/nouveau.md'  => 'sha-n',
			'articles/modifie.md'  => 'sha-m2',
			'articles/inchange.md' => 'sha-i',
		);
		$known  = array(
			'articles/modifie.md'  => array(
				'id'  => 10,
				'sha' => 'sha-m1',
			),
			'articles/inchange.md' => array(
				'id'  => 11,
				'sha' => 'sha-i',
			),
			'articles/supprime.md' => array(
				'id'  => 12,
				'sha' => 'sha-s',
			),
		);

		$actions = ( new SyncPlanner() )->plan( $remote, $known, 'articles' );

		$this->assertSame(
			array(
				array( 'update', 'articles/modifie.md', 'sha-m2', 10 ),
				array( 'create', 'articles/nouveau.md', 'sha-n', null ),
				array( 'trash', 'articles/supprime.md', null, 12 ),
			),
			$this->summarize( $actions )
		);
	}

	/**
	 * Fichiers hors du dossier ou non `.md` ignorés.
	 */
	public function test_ignores_files_outside_folder_or_not_markdown(): void {
		$remote = array(
			'articles/a.md'         => 's1',
			'articles/sous/b.MD'    => 's2',
			'articles/image.png'    => 's3',
			'articles.md'           => 's4',
			'articles-old/c.md'     => 's5',
			'README.md'             => 's6',
			'autre/articles/d.md'   => 's7',
			'articles/notes.md.txt' => 's8',
		);

		$actions = ( new SyncPlanner() )->plan( $remote, array(), '/articles/' );

		$this->assertSame(
			array(
				array( 'create', 'articles/a.md', 's1', null ),
				array( 'create', 'articles/sous/b.MD', 's2', null ),
			),
			$this->summarize( $actions )
		);
	}

	/**
	 * Dossier vide : tout le dépôt.
	 *
	 * @param string $folder Dossier configuré.
	 */
	#[DataProvider( 'root_folders' )]
	public function test_empty_folder_means_whole_repository( string $folder ): void {
		$actions = ( new SyncPlanner() )->plan(
			array(
				'README.md'     => 's1',
				'docs/guide.md' => 's2',
				'index.php'     => 's3',
			),
			array(),
			$folder
		);

		$this->assertCount( 2, $actions );
	}

	/**
	 * Façons d'écrire la racine.
	 *
	 * @return array<string, array{string}>
	 */
	public static function root_folders(): array {
		return array(
			'vide'  => array( '' ),
			'barre' => array( '/' ),
		);
	}

	/**
	 * Un article connu dont le fichier est sorti du dossier va à la corbeille.
	 */
	public function test_known_article_outside_folder_is_trashed(): void {
		$actions = ( new SyncPlanner() )->plan(
			array( 'brouillons/a.md' => 's1' ),
			array(
				'articles/a.md' => array(
					'id'  => 5,
					'sha' => 's1',
				),
			),
			'articles'
		);

		$this->assertSame( array( array( 'trash', 'articles/a.md', null, 5 ) ), $this->summarize( $actions ) );
	}

	/**
	 * Rien à faire si tout est à jour.
	 */
	public function test_nothing_to_do_when_up_to_date(): void {
		$actions = ( new SyncPlanner() )->plan(
			array( 'a.md' => 's1' ),
			array(
				'a.md' => array(
					'id'  => 1,
					'sha' => 's1',
				),
			),
			''
		);

		$this->assertSame( array(), $actions );
	}

	/**
	 * Résume les actions pour une comparaison lisible.
	 *
	 * @param SyncAction[] $actions Actions.
	 * @return array<int, array{string, string, string|null, int|null}>
	 */
	private function summarize( array $actions ): array {
		return array_map(
			static fn( SyncAction $a ): array => array( $a->type->value, $a->path, $a->sha, $a->post_id ),
			$actions
		);
	}
}
