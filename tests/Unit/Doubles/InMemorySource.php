<?php
/**
 * Faux dépôt en mémoire.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\Doubles;

use MarkdownGitPublisher\Source\RepositorySource;
use MarkdownGitPublisher\Source\SourceException;

/**
 * Dépôt dont les fichiers sont donnés par le test. Le SHA est simulé.
 */
final class InMemorySource implements RepositorySource {

	/**
	 * Erreur à lever sur list_files(), ou null.
	 *
	 * @var string|null
	 */
	public ?string $list_error = null;

	/**
	 * Chemins dont la lecture échoue : chemin => message.
	 *
	 * @var array<string, string>
	 */
	public array $read_errors = array();

	/**
	 * Crée le dépôt.
	 *
	 * @param array<string, string> $files Chemin => contenu.
	 */
	public function __construct( private array $files = array() ) {
	}

	/**
	 * SHA simulé d'un contenu.
	 *
	 * @param string $contents Contenu.
	 * @return string
	 */
	public static function sha( string $contents ): string {
		return sha1( $contents );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws SourceException Si le test l'a demandé.
	 */
	public function list_files(): array {
		if ( null !== $this->list_error ) {
			throw new SourceException( 'test_error', $this->list_error );
		}

		return array_map( array( self::class, 'sha' ), $this->files );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $path Chemin.
	 * @param string $sha  SHA.
	 * @throws SourceException Si le test l'a demandé.
	 */
	public function read_file( string $path, string $sha ): string {
		if ( isset( $this->read_errors[ $path ] ) ) {
			throw new SourceException( 'test_error', $this->read_errors[ $path ] );
		}

		return $this->files[ $path ];
	}
}
