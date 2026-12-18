<?php
/**
 * Réglages du plugin.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

/**
 * Lit et valide l'option mdgitpub_settings. Le jeton est à part (TokenVault).
 */
final class Settings {

	public const OPTION = 'mdgitpub_settings';

	/**
	 * Crée les réglages.
	 *
	 * @param TokenVault $vault Coffre du jeton.
	 */
	public function __construct( private readonly TokenVault $vault ) {
	}

	/**
	 * Valeurs par défaut.
	 *
	 * @return array{repository: string, branch: string, folder: string, default_author: int, webhook_secret: string}
	 */
	public static function defaults(): array {
		return array(
			'repository'     => '',
			'branch'         => 'main',
			'folder'         => 'articles',
			'default_author' => 0,
			'webhook_secret' => '',
		);
	}

	/**
	 * Réglages actuels, complétés par les valeurs par défaut.
	 *
	 * @return array{repository: string, branch: string, folder: string, default_author: int, webhook_secret: string}
	 */
	public function get(): array {
		$stored   = get_option( self::OPTION, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = self::defaults();

		return array(
			'repository'     => is_string( $stored['repository'] ?? null ) ? $stored['repository'] : $defaults['repository'],
			'branch'         => is_string( $stored['branch'] ?? null ) && '' !== $stored['branch'] ? $stored['branch'] : $defaults['branch'],
			'folder'         => is_string( $stored['folder'] ?? null ) ? $stored['folder'] : $defaults['folder'],
			'default_author' => isset( $stored['default_author'] ) ? (int) $stored['default_author'] : $defaults['default_author'],
			'webhook_secret' => is_string( $stored['webhook_secret'] ?? null ) ? $stored['webhook_secret'] : $defaults['webhook_secret'],
		);
	}

	/**
	 * Indique si le dépôt est renseigné.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return '' !== $this->get()['repository'];
	}

	/**
	 * Propriétaire et nom du dépôt.
	 *
	 * @return array{0: string, 1: string}
	 */
	public function repository_parts(): array {
		$parts = explode( '/', $this->get()['repository'], 2 );

		return array( $parts[0], $parts[1] ?? '' );
	}

	/**
	 * Valide les réglages envoyés par le formulaire (rappel de register_setting).
	 *
	 * Le jeton éventuel est chiffré et enregistré à part ; il n'est jamais
	 * gardé dans ces réglages.
	 *
	 * @param mixed $input Valeurs envoyées.
	 * @return array{repository: string, branch: string, folder: string, default_author: int, webhook_secret: string}
	 */
	public function sanitize( mixed $input ): array {
		$current = $this->get();
		$input   = is_array( $input ) ? $input : array();
		$clean   = $current;

		if ( isset( $input['repository'] ) ) {
			$repository = self::normalize_repository( (string) $input['repository'] );
			if ( null === $repository ) {
				$this->error( 'repository', __( 'The repository must be written as owner/name, for example octocat/my-blog.', 'markdown-git-publisher' ) );
			} else {
				$clean['repository'] = $repository;
			}
		}

		if ( isset( $input['branch'] ) ) {
			$branch = trim( sanitize_text_field( wp_unslash( (string) $input['branch'] ) ) );
			if ( '' === $branch ) {
				$clean['branch'] = 'main';
			} elseif ( ! preg_match( '#\A[A-Za-z0-9._/-]+\z#', $branch ) || str_contains( $branch, '..' ) ) {
				$this->error( 'branch', __( 'The branch name is not valid.', 'markdown-git-publisher' ) );
			} else {
				$clean['branch'] = $branch;
			}
		}

		if ( isset( $input['folder'] ) ) {
			$folder = trim( sanitize_text_field( wp_unslash( (string) $input['folder'] ) ), " \t/" );
			if ( '' !== $folder && ( ! preg_match( '#\A[^\\\\:*?"<>|]+\z#', $folder ) || in_array( '..', explode( '/', $folder ), true ) ) ) {
				$this->error( 'folder', __( 'The folder name is not valid.', 'markdown-git-publisher' ) );
			} else {
				$clean['folder'] = $folder;
			}
		}

		if ( isset( $input['default_author'] ) ) {
			$author = absint( $input['default_author'] );
			if ( $author > 0 && ! get_userdata( $author ) ) {
				$this->error( 'default_author', __( 'The default author does not exist.', 'markdown-git-publisher' ) );
			} else {
				$clean['default_author'] = $author;
			}
		}

		if ( isset( $input['webhook_secret'] ) ) {
			$secret = trim( sanitize_text_field( wp_unslash( (string) $input['webhook_secret'] ) ) );
			if ( '' !== $secret && strlen( $secret ) < 20 ) {
				$this->error( 'webhook_secret', __( 'The webhook secret must be at least 20 characters long.', 'markdown-git-publisher' ) );
			} else {
				$clean['webhook_secret'] = $secret;
			}
		}

		if ( '' === $clean['webhook_secret'] ) {
			$clean['webhook_secret'] = wp_generate_password( 40, false );
		}

		$this->sanitize_token( $input );

		return $clean;
	}

	/**
	 * Accepte « owner/name » ou l'adresse GitHub du dépôt.
	 *
	 * @param string $value Valeur saisie.
	 * @return string|null Forme « owner/name », chaîne vide si rien n'est saisi, null si invalide.
	 */
	public static function normalize_repository( string $value ): ?string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}

		$value = (string) preg_replace( '#\A(?:https?://)?(?:www\.)?github\.com/#i', '', $value );
		$value = (string) preg_replace( '#(?:\.git)?/*\z#', '', $value );

		return preg_match( '#\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})/[A-Za-z0-9._-]{1,100}\z#', $value ) ? $value : null;
	}

	/**
	 * Enregistre ou efface le jeton selon le formulaire.
	 *
	 * @param array<string, mixed> $input Valeurs envoyées.
	 */
	private function sanitize_token( array $input ): void {
		if ( $this->vault->uses_constant() ) {
			return;
		}

		if ( ! empty( $input['token_delete'] ) ) {
			$this->vault->delete();
			return;
		}

		$token = isset( $input['token'] ) ? trim( (string) $input['token'] ) : '';
		if ( '' === $token ) {
			return;
		}

		if ( ! preg_match( '#\A[A-Za-z0-9_]{20,255}\z#', $token ) ) {
			$this->error( 'token', __( 'The token does not look like a GitHub token. It was not saved.', 'markdown-git-publisher' ) );
			return;
		}

		$this->vault->save( $token );
	}

	/**
	 * Ajoute une erreur affichée en haut de la page de réglages.
	 *
	 * @param string $field   Champ concerné.
	 * @param string $message Message traduit.
	 */
	private function error( string $field, string $message ): void {
		add_settings_error( self::OPTION, 'mdgitpub_' . $field, $message );
	}
}
