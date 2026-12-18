<?php
/**
 * Tests de ArticleParser.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\Core;

use MarkdownGitPublisher\Core\Article;
use MarkdownGitPublisher\Core\ArticleParser;
use MarkdownGitPublisher\Core\InvalidArticle;
use MarkdownGitPublisher\Core\MarkdownConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Lecture du front matter et du corps (tests 1 à 7 du plan 0001).
 */
final class ArticleParserTest extends TestCase {

	/**
	 * Lecteur testé.
	 *
	 * @var ArticleParser
	 */
	private ArticleParser $parser;

	/**
	 * Fuseau par défaut avant le test.
	 *
	 * @var string
	 */
	private string $previous_timezone;

	/**
	 * Prépare le lecteur. Un fuseau autre que UTC fait apparaître tout
	 * décalage horaire involontaire.
	 */
	protected function setUp(): void {
		$this->parser            = new ArticleParser( new MarkdownConverter() );
		$this->previous_timezone = date_default_timezone_get();
		date_default_timezone_set( 'Europe/Paris' ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set
	}

	/**
	 * Remet le fuseau d'origine.
	 */
	protected function tearDown(): void {
		date_default_timezone_set( $this->previous_timezone ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set
	}

	/**
	 * Test 1 : fichier complet, tous les champs lus.
	 */
	public function test_reads_every_field_of_a_complete_file(): void {
		$article = $this->parse_fixture( 'articles/complet.md', 'complet.md' );

		$this->assertSame( 'articles/complet.md', $article->source_path );
		$this->assertSame( 'Bienvenue sur le site', $article->title );
		$this->assertSame( Article::STATUS_PUBLISH, $article->status );
		$this->assertSame( '2026-12-18 09:00:00', $article->date );
		$this->assertSame( 'bienvenue', $article->slug );
		$this->assertSame( array( 'Actualités', 'Projet' ), $article->categories );
		$this->assertSame( array( 'markdown', 'git' ), $article->tags );
		$this->assertSame( 'Premier article publié depuis Git.', $article->excerpt );
		$this->assertSame( 'template-pleine-largeur.php', $article->template );
		$this->assertSame( 'jdupont', $article->author );
		$this->assertSame( "<h1>Bonjour</h1>\n<p>Le contenu en <strong>Markdown</strong>.</p>\n", $article->content );
	}

	/**
	 * Test 2 : sans front matter, titre = nom du fichier et brouillon.
	 */
	public function test_file_without_front_matter_uses_defaults(): void {
		$article = $this->parse_fixture( 'articles/sans-front-matter.md', 'sans-front-matter.md' );

		$this->assertSame( 'sans-front-matter', $article->title );
		$this->assertSame( Article::STATUS_DRAFT, $article->status );
		$this->assertNull( $article->date );
		$this->assertNull( $article->slug );
		$this->assertSame( array(), $article->categories );
		$this->assertSame( array(), $article->tags );
		$this->assertNull( $article->excerpt );
		$this->assertNull( $article->template );
		$this->assertNull( $article->author );
		$this->assertSame( "<p>Un article sans en-tête.</p>\n", $article->content );
	}

	/**
	 * Un front matter vide est accepté ; un champ vide vaut « absent ».
	 */
	public function test_empty_front_matter_and_empty_values_mean_absent(): void {
		$article = $this->parser->parse( 'a.md', "---\n---\nTexte" );
		$this->assertSame( 'a', $article->title );

		$article = $this->parser->parse( 'a.md', "---\ntitle:\nstatus: ''\ntags: []\n---\nTexte" );
		$this->assertSame( 'a', $article->title );
		$this->assertSame( Article::STATUS_DRAFT, $article->status );
		$this->assertSame( array(), $article->tags );
	}

	/**
	 * Fins de ligne Windows et BOM UTF-8 acceptés.
	 */
	public function test_accepts_windows_line_endings_and_bom(): void {
		$article = $this->parser->parse( 'a.md', "\xEF\xBB\xBF---\r\ntitle: Titre\r\n---\r\nTexte\r\n" );

		$this->assertSame( 'Titre', $article->title );
		$this->assertSame( "<p>Texte</p>\n", $article->content );
	}

	/**
	 * Test 3 : un texte seul devient une liste d'un élément.
	 */
	public function test_single_category_becomes_a_list(): void {
		$article = $this->parser->parse( 'a.md', "---\ncategories: Actualités\ntags: 2026\n---\n" );

		$this->assertSame( array( 'Actualités' ), $article->categories );
		$this->assertSame( array( '2026' ), $article->tags );
	}

	/**
	 * Le statut est insensible à la casse.
	 */
	public function test_status_is_case_insensitive(): void {
		$article = $this->parser->parse( 'a.md', "---\nstatus: Publish\n---\n" );

		$this->assertSame( Article::STATUS_PUBLISH, $article->status );
	}

	/**
	 * Test 4 : statut inconnu refusé, avec le fichier et le champ.
	 */
	public function test_unknown_status_is_rejected_with_field_name(): void {
		try {
			$this->parser->parse( 'articles/a.md', "---\nstatus: publie\n---\n" );
			$this->fail( 'InvalidArticle attendue.' );
		} catch ( InvalidArticle $e ) {
			$this->assertSame( 'articles/a.md', $e->source_path );
			$this->assertSame( 'status', $e->field );
			$this->assertSame( 'articles/a.md: status "publie" is unknown (expected draft or publish).', $e->getMessage() );
			$this->assertSame( 'status_unknown', $e->problem->code );
			$this->assertSame(
				array(
					'path'  => 'articles/a.md',
					'field' => 'status',
					'value' => 'publie',
				),
				$e->problem->params
			);
		}
	}

	/**
	 * Test 5 : YAML mal formé refusé.
	 */
	public function test_malformed_yaml_is_rejected(): void {
		$this->expectException( InvalidArticle::class );
		$this->expectExceptionMessage( 'articles/a.md: front matter cannot be read' );

		$this->parser->parse( 'articles/a.md', "---\ntitle: [non fermé\n---\n" );
	}

	/**
	 * Front matter sans ligne de fermeture refusé.
	 */
	public function test_unclosed_front_matter_is_rejected(): void {
		$this->expectException( InvalidArticle::class );
		$this->expectExceptionMessage( 'front matter is not closed' );

		$this->parser->parse( 'a.md', "---\ntitle: Titre\n\nTexte" );
	}

	/**
	 * Test 6 : front matter qui n'est pas un tableau associatif refusé.
	 *
	 * @param string $yaml Contenu du front matter.
	 */
	#[DataProvider( 'not_a_mapping' )]
	public function test_front_matter_that_is_not_a_mapping_is_rejected( string $yaml ): void {
		$this->expectException( InvalidArticle::class );
		$this->expectExceptionMessage( 'front matter must be a list' );

		$this->parser->parse( 'a.md', "---\n{$yaml}\n---\nTexte" );
	}

	/**
	 * Front matter qui ne sont pas des tableaux associatifs.
	 *
	 * @return array<string, array{string}>
	 */
	public static function not_a_mapping(): array {
		return array(
			'texte'  => array( 'texte' ),
			'nombre' => array( '42' ),
			'liste'  => array( "- un\n- deux" ),
		);
	}

	/**
	 * Une valeur qui n'est pas un texte est refusée.
	 */
	public function test_non_text_values_are_rejected(): void {
		try {
			$this->parser->parse( 'a.md', "---\ntitle:\n  - un\n  - deux\n---\n" );
			$this->fail( 'InvalidArticle attendue.' );
		} catch ( InvalidArticle $e ) {
			$this->assertSame( 'title', $e->field );
			$this->assertSame( 'not_text', $e->problem->code );
		}

		try {
			$this->parser->parse( 'a.md', "---\ntags: [ok, true]\n---\n" );
			$this->fail( 'InvalidArticle attendue.' );
		} catch ( InvalidArticle $e ) {
			$this->assertSame( 'tags', $e->field );
			$this->assertSame( 'not_text_list', $e->problem->code );
		}
	}

	/**
	 * Test 7 : les trois formes de date donnent l'heure écrite, sans décalage.
	 *
	 * @param string $written  Date écrite dans le fichier.
	 * @param string $expected Date attendue.
	 */
	#[DataProvider( 'valid_dates' )]
	public function test_valid_dates_keep_the_written_local_time( string $written, string $expected ): void {
		$article = $this->parser->parse( 'a.md', "---\ndate: {$written}\n---\n" );

		$this->assertSame( $expected, $article->date );
	}

	/**
	 * Dates valides.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function valid_dates(): array {
		return array(
			'jour seul'          => array( '2026-12-18', '2026-12-18 00:00:00' ),
			'heure et minutes'   => array( '2026-12-18 09:00', '2026-12-18 09:00:00' ),
			'avec secondes'      => array( '2026-12-18 09:00:00', '2026-12-18 09:00:00' ),
			'entre guillemets'   => array( "'2026-12-18 09:00'", '2026-12-18 09:00:00' ),
			'jour entre guillem' => array( "'2026-12-18'", '2026-12-18 00:00:00' ),
		);
	}

	/**
	 * Test 7 : dates impossibles ou dans un autre format refusées.
	 *
	 * @param string $written Date écrite dans le fichier.
	 */
	#[DataProvider( 'invalid_dates' )]
	public function test_invalid_dates_are_rejected( string $written ): void {
		$this->expectException( InvalidArticle::class );

		$this->parser->parse( 'a.md', "---\ndate: {$written}\n---\n" );
	}

	/**
	 * Dates invalides.
	 *
	 * @return array<string, array{string}>
	 */
	public static function invalid_dates(): array {
		return array(
			'mois 13'         => array( '2026-13-45' ),
			'31 février'      => array( "'2026-02-31'" ),
			'25 heures'       => array( '2026-12-18 25:00' ),
			'format français' => array( '18/12/2026' ),
			'texte'           => array( 'demain' ),
			'nombre'          => array( '20261218' ),
		);
	}

	/**
	 * Lit un fichier de tests/fixtures.
	 *
	 * @param string $source_path Chemin simulé dans le dépôt.
	 * @param string $fixture     Nom du fichier de test.
	 * @return Article
	 */
	private function parse_fixture( string $source_path, string $fixture ): Article {
		$contents = file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/' . $fixture ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		return $this->parser->parse( $source_path, (string) $contents );
	}
}
