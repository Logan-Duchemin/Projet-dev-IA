<?php
/**
 * Tests de GitHubSource.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\Source;

use MarkdownGitPublisher\Source\GitHubSource;
use MarkdownGitPublisher\Source\HttpResponse;
use MarkdownGitPublisher\Source\SourceException;
use MarkdownGitPublisher\Tests\Unit\Doubles\FakeHttpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Source GitHub avec de fausses réponses (test 12 du plan 0001).
 */
final class GitHubSourceTest extends TestCase {

	private const TOKEN = 'github_pat_SECRET_A_NE_JAMAIS_AFFICHER';
	private const SHA_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
	private const SHA_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

	/**
	 * Requête de liste : adresse, branche encodée et en-têtes.
	 */
	public function test_list_request_uses_documented_endpoint_and_headers(): void {
		$http = new FakeHttpClient( array( new HttpResponse( 200, '{"tree":[],"truncated":false}' ) ) );

		$this->source( $http, 'release/1.0', self::TOKEN )->list_files();

		$this->assertSame(
			'https://api.github.com/repos/octo/blog/git/trees/release%2F1.0?recursive=1',
			$http->requests[0]['url']
		);
		$this->assertSame(
			array(
				'Accept'               => 'application/vnd.github+json',
				'User-Agent'           => 'markdown-git-publisher',
				'X-GitHub-Api-Version' => '2026-03-10',
				'Authorization'        => 'Bearer ' . self::TOKEN,
			),
			$http->requests[0]['headers']
		);
	}

	/**
	 * Sans jeton, pas d'en-tête Authorization.
	 */
	public function test_no_authorization_header_without_token(): void {
		$http = new FakeHttpClient( array( new HttpResponse( 200, '{"tree":[],"truncated":false}' ) ) );

		$this->source( $http, 'main', null )->list_files();

		$this->assertArrayNotHasKey( 'Authorization', $http->requests[0]['headers'] );
	}

	/**
	 * Seuls les fichiers (blob) sont gardés ; dossiers et sous-modules ignorés.
	 */
	public function test_list_keeps_only_blobs(): void {
		$tree = array(
			'sha'       => 'racine',
			'truncated' => false,
			'tree'      => array(
				array(
					'path' => 'articles',
					'type' => 'tree',
					'sha'  => self::SHA_B,
				),
				array(
					'path' => 'articles/a.md',
					'type' => 'blob',
					'sha'  => self::SHA_A,
				),
				array(
					'path' => 'image.png',
					'type' => 'blob',
					'sha'  => self::SHA_B,
				),
				array(
					'path' => 'module',
					'type' => 'commit',
					'sha'  => self::SHA_B,
				),
			),
		);
		$http = new FakeHttpClient( array( new HttpResponse( 200, (string) json_encode( $tree ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

		$files = $this->source( $http )->list_files();

		$this->assertSame(
			array(
				'articles/a.md' => self::SHA_A,
				'image.png'     => self::SHA_B,
			),
			$files
		);
	}

	/**
	 * Liste tronquée : erreur, car des fichiers manqueraient.
	 */
	public function test_truncated_tree_is_an_error(): void {
		$http = new FakeHttpClient( array( new HttpResponse( 200, '{"tree":[],"truncated":true}' ) ) );

		$this->expectException( SourceException::class );
		$this->expectExceptionMessage( 'truncated' );

		$this->source( $http )->list_files();
	}

	/**
	 * Réponse illisible : erreur.
	 */
	public function test_unexpected_body_is_an_error(): void {
		$http = new FakeHttpClient( array( new HttpResponse( 200, '<html>' ) ) );

		$this->expectException( SourceException::class );
		$this->expectExceptionMessage( 'Unexpected response' );

		$this->source( $http )->list_files();
	}

	/**
	 * Lecture d'un fichier : contenu brut demandé.
	 */
	public function test_read_file_asks_raw_content(): void {
		$http = new FakeHttpClient( array( new HttpResponse( 200, "---\ntitle: A\n---\nTexte" ) ) );

		$contents = $this->source( $http )->read_file( 'articles/a.md', self::SHA_A );

		$this->assertSame( "---\ntitle: A\n---\nTexte", $contents );
		$this->assertSame( 'https://api.github.com/repos/octo/blog/git/blobs/' . self::SHA_A, $http->requests[0]['url'] );
		$this->assertSame( 'application/vnd.github.raw+json', $http->requests[0]['headers']['Accept'] );
	}

	/**
	 * Un SHA mal formé n'est jamais envoyé à GitHub.
	 */
	public function test_read_file_rejects_malformed_sha(): void {
		$http = new FakeHttpClient( array() );

		try {
			$this->source( $http )->read_file( 'a.md', '../../autre' );
			$this->fail( 'SourceException attendue.' );
		} catch ( SourceException $e ) {
			$this->assertSame( array(), $http->requests );
		}
	}

	/**
	 * Codes d'erreur : message utile, jamais le jeton.
	 *
	 * @param HttpResponse $response Réponse de GitHub.
	 * @param string       $code     Code attendu.
	 * @param string       $expected Extrait attendu du message.
	 */
	#[DataProvider( 'error_responses' )]
	public function test_error_codes_give_useful_messages_without_token( HttpResponse $response, string $code, string $expected ): void {
		$http = new FakeHttpClient( array( $response ) );

		try {
			$this->source( $http, 'main', self::TOKEN )->list_files();
			$this->fail( 'SourceException attendue.' );
		} catch ( SourceException $e ) {
			$this->assertSame( $code, $e->problem->code );
			$this->assertStringContainsString( $expected, $e->getMessage() );
			$this->assertStringNotContainsString( self::TOKEN, (string) json_encode( $e->problem->to_array() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			$this->assertStringNotContainsString( self::TOKEN, $e->getMessage() );
			$this->assertStringNotContainsString( 'SECRET', $e->getMessage() );
		}
	}

	/**
	 * Réponses en erreur.
	 *
	 * @return array<string, array{HttpResponse, string, string}>
	 */
	public static function error_responses(): array {
		return array(
			'401'                  => array( new HttpResponse( 401, '{"message":"Bad credentials"}' ), 'token_rejected', 'GitHub rejected the token' ),
			'403 droits'           => array( new HttpResponse( 403, '{}', array( 'X-RateLimit-Remaining' => '4999' ) ), 'access_denied', 'GitHub denied access' ),
			'403 limite'           => array(
				new HttpResponse(
					403,
					'{}',
					array(
						'X-RateLimit-Remaining' => '0',
						'X-RateLimit-Reset'     => '1797588000',
					)
				),
				'rate_limited',
				'GitHub API rate limit reached, retry after',
			),
			'404'                  => array( new HttpResponse( 404, '{}' ), 'not_found', 'Repository octo/blog or branch "main" not found, or the token has no access' ),
			'409'                  => array( new HttpResponse( 409, '{}' ), 'empty_repository', 'is empty' ),
			'429 avec retry-after' => array( new HttpResponse( 429, '{}', array( 'Retry-After' => '60' ) ), 'rate_limited', 'retry in 60 second(s)' ),
			'500'                  => array( new HttpResponse( 500, '' ), 'http_error', 'HTTP status 500' ),
		);
	}

	/**
	 * Sans jeton : le message d'un 404 parle des dépôts privés.
	 */
	public function test_not_found_without_token_mentions_private_repositories(): void {
		$http = new FakeHttpClient( array( new HttpResponse( 404, '{}' ) ) );

		$this->expectExceptionMessage( 'a private repository requires an access token' );

		$this->source( $http, 'main', null )->list_files();
	}

	/**
	 * Construit la source sur octo/blog.
	 *
	 * @param FakeHttpClient $http   Client.
	 * @param string         $branch Branche.
	 * @param string|null    $token  Jeton.
	 * @return GitHubSource
	 */
	private function source( FakeHttpClient $http, string $branch = 'main', ?string $token = self::TOKEN ): GitHubSource {
		return new GitHubSource( $http, 'octo', 'blog', $branch, $token );
	}
}
