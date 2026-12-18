<?php
/**
 * Rapport d'une synchronisation.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

/**
 * Ce qui a été fait, et ce qui a échoué.
 */
final class SyncReport {

	/**
	 * Chemins des articles créés.
	 *
	 * @var string[]
	 */
	private array $created = array();

	/**
	 * Chemins des articles mis à jour.
	 *
	 * @var string[]
	 */
	private array $updated = array();

	/**
	 * Chemins des articles mis à la corbeille.
	 *
	 * @var string[]
	 */
	private array $trashed = array();

	/**
	 * Nombre de fichiers inchangés.
	 *
	 * @var int
	 */
	private int $unchanged = 0;

	/**
	 * Erreurs par fichier : chemin => problème. Le fichier n'a pas été importé.
	 *
	 * @var array<string, Problem>
	 */
	private array $errors = array();

	/**
	 * Avertissements : le fichier a été importé, avec une réserve.
	 *
	 * @var Problem[]
	 */
	private array $warnings = array();

	/**
	 * Problème qui a arrêté la synchronisation, ou null.
	 *
	 * @var Problem|null
	 */
	private ?Problem $fatal_error = null;

	/**
	 * Note une création.
	 *
	 * @param string $path Chemin du fichier.
	 */
	public function add_created( string $path ): void {
		$this->created[] = $path;
	}

	/**
	 * Note une mise à jour.
	 *
	 * @param string $path Chemin du fichier.
	 */
	public function add_updated( string $path ): void {
		$this->updated[] = $path;
	}

	/**
	 * Note une mise à la corbeille.
	 *
	 * @param string $path Chemin du fichier.
	 */
	public function add_trashed( string $path ): void {
		$this->trashed[] = $path;
	}

	/**
	 * Fixe le nombre de fichiers inchangés.
	 *
	 * @param int $count Nombre de fichiers.
	 */
	public function set_unchanged( int $count ): void {
		$this->unchanged = $count;
	}

	/**
	 * Note une erreur sur un fichier.
	 *
	 * @param string  $path    Chemin du fichier.
	 * @param Problem $problem Problème.
	 */
	public function add_error( string $path, Problem $problem ): void {
		$this->errors[ $path ] = $problem;
	}

	/**
	 * Note un avertissement.
	 *
	 * @param Problem $problem Problème.
	 */
	public function add_warning( Problem $problem ): void {
		$this->warnings[] = $problem;
	}

	/**
	 * Note le problème qui a arrêté la synchronisation.
	 *
	 * @param Problem $problem Problème.
	 */
	public function fail( Problem $problem ): void {
		$this->fatal_error = $problem;
	}

	/**
	 * Chemins des articles créés.
	 *
	 * @return string[]
	 */
	public function created(): array {
		return $this->created;
	}

	/**
	 * Chemins des articles mis à jour.
	 *
	 * @return string[]
	 */
	public function updated(): array {
		return $this->updated;
	}

	/**
	 * Chemins des articles mis à la corbeille.
	 *
	 * @return string[]
	 */
	public function trashed(): array {
		return $this->trashed;
	}

	/**
	 * Nombre de fichiers inchangés.
	 *
	 * @return int
	 */
	public function unchanged(): int {
		return $this->unchanged;
	}

	/**
	 * Erreurs par fichier.
	 *
	 * @return array<string, Problem>
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Avertissements.
	 *
	 * @return Problem[]
	 */
	public function warnings(): array {
		return $this->warnings;
	}

	/**
	 * Problème qui a arrêté la synchronisation, ou null.
	 *
	 * @return Problem|null
	 */
	public function fatal_error(): ?Problem {
		return $this->fatal_error;
	}

	/**
	 * Indique si la synchronisation est allée jusqu'au bout.
	 *
	 * @return bool
	 */
	public function is_complete(): bool {
		return null === $this->fatal_error;
	}

	/**
	 * Valeurs du rapport, pour l'enregistrer.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'created'     => $this->created,
			'updated'     => $this->updated,
			'trashed'     => $this->trashed,
			'unchanged'   => $this->unchanged,
			'errors'      => array_map( static fn( Problem $p ): array => $p->to_array(), $this->errors ),
			'warnings'    => array_map( static fn( Problem $p ): array => $p->to_array(), $this->warnings ),
			'fatal_error' => $this->fatal_error?->to_array(),
		);
	}

	/**
	 * Recrée un rapport enregistré par to_array(). Tolère des données abîmées.
	 *
	 * @param mixed $data Données enregistrées.
	 * @return self
	 */
	public static function from_array( mixed $data ): self {
		$report = new self();
		if ( ! is_array( $data ) ) {
			return $report;
		}

		foreach ( array( 'created', 'updated', 'trashed' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				$report->$key = array_values( array_map( 'strval', array_filter( $data[ $key ], 'is_string' ) ) );
			}
		}

		$report->unchanged = isset( $data['unchanged'] ) && is_int( $data['unchanged'] ) ? $data['unchanged'] : 0;

		if ( isset( $data['errors'] ) && is_array( $data['errors'] ) ) {
			foreach ( $data['errors'] as $path => $problem ) {
				$report->errors[ (string) $path ] = Problem::from_array( $problem );
			}
		}

		if ( isset( $data['warnings'] ) && is_array( $data['warnings'] ) ) {
			foreach ( $data['warnings'] as $problem ) {
				$report->warnings[] = Problem::from_array( $problem );
			}
		}

		if ( isset( $data['fatal_error'] ) ) {
			$report->fatal_error = Problem::from_array( $data['fatal_error'] );
		}

		return $report;
	}
}
